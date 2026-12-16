<?php

namespace App\Services\WebServer;

use App\Models\Site;
use App\Services\Ssh\SshConnection;
use App\Services\Ssh\SshService;

/**
 * Reads the errors a site's web server logged for it, over SSH.
 */
class SiteErrorLogReader
{
    public function __construct(
        private SshService $sshService,
    ) {}

    /**
     * The last lines of the site's error log, oldest first. Empty when
     * nothing has been logged yet. Throws when the server can't be reached.
     *
     * @param  SshConnection|null  $connection  When null, a connection is opened and closed. When provided, it is not closed.
     * @return array<int, string>
     */
    public function recentLines(Site $site, int $lines, ?SshConnection $connection = null): array
    {
        $shouldDisconnect = $connection === null;
        $connection ??= $this->sshService->connect($site->server);

        try {
            return $site->server->webServer()->recentErrorLogLines($connection, $site, $lines);
        } finally {
            if ($shouldDisconnect) {
                $connection->disconnect();
            }
        }
    }
}
