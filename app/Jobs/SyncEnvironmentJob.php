<?php

namespace App\Jobs;

use App\Actions\Database\KeepsSecretsOffCommandLine;
use App\Actions\Worker\ControlWorker;
use App\Concerns\EscapesShell;
use App\Enums\WorkerControlAction;
use App\Enums\WorkerStatus;
use App\Models\Site;
use App\Notifications\SiteEnvironmentSyncFailed;
use App\Services\Ssh\SshConnection;
use App\Services\Ssh\SshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncEnvironmentJob implements ShouldQueue
{
    use Dispatchable, EscapesShell, InteractsWithQueue, KeepsSecretsOffCommandLine, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public Site $site,
        public bool $clearConfigCache = false,
        public bool $restartQueue = false,
    ) {}

    public function handle(SshService $sshService): void
    {
        $site = $this->site;
        $server = $site->server;

        Log::info("Syncing environment variables for site {$site->domain}");

        try {
            $envPath = "{$site->sharedPath()}/.env";

            // Use stored raw content when available; fall back to rebuilding from key-value pairs
            // for sites that predate the env_content column.
            if ($site->env_content !== null) {
                $envContent = $site->env_content;
            } else {
                $variables = $site->environmentVariables()->get();

                if ($variables->isEmpty()) {
                    Log::info("No environment variables to sync for site {$site->domain}");

                    return;
                }

                $envContent = $variables->map(fn ($var) => "{$var->key}={$var->value}")->implode("\n");
            }

            $connection = $sshService->connect($server);

            if ($site->isIsolated()) {
                $this->writeIsolatedEnvFile($connection, $site, $envContent, $envPath);
            } else {
                // Write .env file using upload to avoid shell escaping issues.
                $connection->upload($envContent, $envPath);

                // Set proper permissions
                $serverUser = config('server.user');
                $connection->exec("chmod 600 {$envPath}");
                $connection->exec("chown {$serverUser}:{$serverUser} {$envPath}");
            }

            $phpVersion = $site->php_version ?? '8.4';
            $phpBinary = "php{$phpVersion}";

            // .env is symlinked into whichever release `current` points at, so
            // artisan needs to run from there (the site root itself holds no
            // application code — see releases/current/shared under Site::rootPath()).
            $currentPath = $site->currentPath();

            if ($this->clearConfigCache) {
                $connection->exec($site->commandAsSystemUser("cd {$currentPath} && {$phpBinary} artisan config:cache"));
            }

            // The same restarts a deploy runs, since daemons only read .env
            // when they boot: `queue:restart` alone leaves Horizon's master
            // and Reverb on the old values.
            $restartScript = $site->project_type->postActivationScript();

            if ($this->restartQueue && $restartScript !== '') {
                $connection->exec($site->commandAsSystemUser("set -e\ncd {$currentPath}\nPHP={$phpBinary}\n{$restartScript}"));
            }

            $connection->disconnect();

            if ($this->restartQueue && $site->usesOctane()) {
                $servingWorker = $site->servingWorker;

                if ($servingWorker !== null && in_array($servingWorker->status, [WorkerStatus::Active, WorkerStatus::Crashed], true)) {
                    app(ControlWorker::class)->execute($servingWorker, WorkerControlAction::Restart);
                }
            }

            $site->update(['env_sync_error' => null]);

            Log::info("Environment variables synced for site {$site->domain}");

        } catch (Throwable $e) {
            Log::error("Failed to sync environment for site {$site->domain}: {$e->getMessage()}");

            throw $e;
        }
    }

    /**
     * The new variables were already saved and reported as done, so a sync
     * that fails for good has to say so: the reason shows on the site's
     * Environment page and the server's owner is emailed it, since the
     * server's .env still holds the old values.
     */
    public function failed(Throwable $exception): void
    {
        $server = $this->site->server;
        $reason = $server->redactSecrets($exception->getMessage());

        $this->site->update(['env_sync_error' => $reason]);

        ($server->team?->owner ?? $server->user)?->notify(new SiteEnvironmentSyncFailed($this->site, $reason));
    }

    /**
     * The server user can't write into an isolated site's home, so the file
     * is uploaded to a private directory and piped to the site's user, who
     * writes it into place readable only by itself.
     */
    private function writeIsolatedEnvFile(SshConnection $connection, Site $site, string $envContent, string $envPath): void
    {
        $this->withPrivateDirectory($connection, function (string $directory) use ($connection, $site, $envContent, $envPath): void {
            $staged = "{$directory}/.env";
            $temporary = $this->escapeForShell("{$envPath}.flitops-tmp");

            $connection->upload($envContent, $staged);
            $connection->exec('cat '.$this->escapeForShell($staged).' | '.$site->commandAsSystemUser(
                "umask 077 && cat > {$temporary} && mv -f {$temporary} ".$this->escapeForShell($envPath)
            ));
        });
    }
}
