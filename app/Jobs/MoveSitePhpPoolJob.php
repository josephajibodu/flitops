<?php

namespace App\Jobs;

use App\Enums\PhpVersion;
use App\Events\ServerSitesUpdated;
use App\Models\Site;
use App\Notifications\SitePhpVersionChangeFailed;
use App\Services\SiteProvisioning\SiteIsolationService;
use App\Services\Ssh\SshService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Moves an isolated site to a new PHP version: its own PHP-FPM pool is
 * created for the new version first, nginx is pointed at it, and only then
 * is the old version's pool removed, so the site keeps serving throughout.
 */
class MoveSitePhpPoolJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /** The version the site was moved to when this job was queued. */
    public string $phpVersion;

    public function __construct(
        public Site $site,
        public ?string $previousPhpVersion,
    ) {
        $this->phpVersion = $site->php_version;
    }

    public function handle(SshService $sshService, SiteIsolationService $isolation): void
    {
        $site = $this->site;
        $newVersion = $site->php_version ?? PhpVersion::siteFallback()->value;

        $connection = $sshService->connect($site->server);

        try {
            $isolation->writePool($connection, $site, $newVersion);
            $site->server->webServer()->syncSite($site, $connection);

            if ($this->previousPhpVersion !== null && $this->previousPhpVersion !== $newVersion) {
                $isolation->removePool($connection, $site->system_user, $this->previousPhpVersion);
            }
        } finally {
            $connection->disconnect();
        }
    }

    /**
     * The new version was already saved and shown as done. A move that fails
     * for good leaves the site on its old pool, so the old version is put
     * back (unless the site has been changed again since) and the server's
     * owner is emailed the reason.
     */
    public function failed(Throwable $exception): void
    {
        $site = $this->site;
        $server = $site->server;

        $restoredPhpVersion = null;

        if ($this->previousPhpVersion !== null && $site->php_version === $this->phpVersion) {
            $site->update(['php_version' => $this->previousPhpVersion]);
            broadcast(new ServerSitesUpdated($server, $site));
            $restoredPhpVersion = $this->previousPhpVersion;
        }

        ($server->team?->owner ?? $server->user)?->notify(new SitePhpVersionChangeFailed(
            $site,
            $this->phpVersion,
            $restoredPhpVersion,
            $server->redactSecrets($exception->getMessage()),
        ));
    }
}
