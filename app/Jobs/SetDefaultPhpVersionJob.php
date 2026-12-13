<?php

namespace App\Jobs;

use App\Enums\ServiceType;
use App\Events\ServerPhpUpdated;
use App\Models\Service;
use App\Notifications\ServerDefaultPhpChangeFailed;
use App\Services\Ssh\SshService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SetDefaultPhpVersionJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 30;

    /**
     * @param  string|null  $previousDefaultVersion  The server's default PHP version before this change, put back if it fails.
     */
    public function __construct(
        public Service $phpService,
        public ?string $previousDefaultVersion = null,
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(SshService $sshService): void
    {
        $server = $this->phpService->server;
        $version = $this->phpService->version;

        try {
            $connection = $sshService->connect($server);
            try {
                $connection->sudo("update-alternatives --set php /usr/bin/php{$version}", 10);
            } finally {
                $connection->disconnect();
            }
        } catch (Throwable $e) {
            Log::error('SetDefaultPhpVersionJob failed', [
                'service_id' => $this->phpService->id,
                'message' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            broadcast(new ServerPhpUpdated($server));
        }
    }

    /**
     * The new default was already saved and shown as done. When the server
     * never switched, the previous default is put back (unless another
     * default has been picked since) and the server's owner is emailed why.
     */
    public function failed(Throwable $exception): void
    {
        $server = $this->phpService->server;
        $restoredVersion = null;

        if ($this->phpService->is_default && $this->previousDefaultVersion !== $this->phpService->version) {
            $server->installedServices()
                ->where('type', ServiceType::Php)
                ->update(['is_default' => false]);

            if ($this->previousDefaultVersion !== null) {
                $server->installedServices()
                    ->where('type', ServiceType::Php)
                    ->where('version', $this->previousDefaultVersion)
                    ->update(['is_default' => true]);
            }

            $server->update(['php_version' => $this->previousDefaultVersion]);
            broadcast(new ServerPhpUpdated($server));
            $restoredVersion = $this->previousDefaultVersion;
        }

        ($server->team?->owner ?? $server->user)?->notify(new ServerDefaultPhpChangeFailed(
            $server,
            $this->phpService->version,
            $restoredVersion,
            $server->redactSecrets($exception->getMessage()),
        ));
    }
}
