<?php

namespace App\Services\WebServer;

use App\Enums\ServiceType;
use App\Exceptions\SshCommandException;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Services\Caddy\CaddyConfigGenerator;
use App\Services\Nginx\NginxConfigService;
use App\Services\Provisioning\CaddyService;
use App\Services\Ssh\SshConnection;
use App\Services\Ssh\SshService;
use RuntimeException;

class CaddyWebServer extends BaseWebServer
{
    /**
     * How far back in Caddy's journal to look for a site's errors. Caddy
     * logs no line per request by default, so the journal is mostly errors
     * and this reaches well back in time.
     */
    private const JOURNAL_LINES_SEARCHED = 20000;

    public function __construct(
        NginxConfigService $siteConfig,
        SshService $sshService,
        private CaddyConfigGenerator $generator,
    ) {
        parent::__construct($siteConfig, $sshService);
    }

    public function serviceType(): ServiceType
    {
        return ServiceType::Caddy;
    }

    public function label(): string
    {
        return 'Caddy';
    }

    public function validate(SshConnection $connection): void
    {
        $webUser = (string) config('server.web_user');
        $dataDirectory = CaddyService::DATA_DIRECTORY;

        // Run as the web user Caddy runs as, so an unreadable certificate or
        // snippet fails here instead of on reload.
        try {
            $connection->exec(
                "sudo -u {$webUser} env XDG_DATA_HOME={$dataDirectory}/.local/share XDG_CONFIG_HOME={$dataDirectory}/.config "
                .'caddy validate --config '.CaddyService::CADDYFILE.' --adapter caddyfile 2>&1',
                60,
            );
        } catch (SshCommandException $exception) {
            throw new RuntimeException('Caddy validation failed: '.$exception->output);
        }
    }

    public function reload(SshConnection $connection): void
    {
        $connection->exec('sudo '.CaddyService::RELOAD_SCRIPT, 60);
    }

    public function siteConfigPaths(string $configFileName): array
    {
        return [CaddyService::SITES_DIRECTORY."/{$configFileName}"];
    }

    public function snippetsBasePath(string $siteUlid, string $hostname): string
    {
        return "/etc/caddy/flitops-conf/{$siteUlid}/{$hostname}";
    }

    /**
     * Caddy logs errors for every site together in its service journal.
     */
    public function errorLogPath(string $siteUlid): ?string
    {
        return null;
    }

    /**
     * Caddy keeps no log per site: it writes every site's errors to its
     * service journal, one JSON entry per line. The entries that name one
     * of the site's hostnames (anywhere in the line, which grep can check
     * cheaply) are fetched, then each is checked properly here.
     */
    public function recentErrorLogLines(SshConnection $connection, Site $site, int $lines): array
    {
        $domains = $site->domains()->get();

        if ($domains->isEmpty()) {
            return [];
        }

        // A bare hostname also matches its www twin and its subdomains.
        $patterns = $domains
            ->map(fn (SiteDomain $domain): string => '-e '.escapeshellarg(strtolower($domain->hostname)))
            ->implode(' ');
        $searchedLines = self::JOURNAL_LINES_SEARCHED;
        $fetchedLines = $lines * 5;

        $output = $connection->exec(
            "sudo journalctl -u caddy -o cat --no-pager -n {$searchedLines} | grep -F {$patterns} | tail -n {$fetchedLines}",
            30,
        );

        $hostnames = $domains
            ->flatMap(fn (SiteDomain $domain): array => [strtolower($domain->hostname), strtolower($domain->wwwHostname())])
            ->all();
        $wildcardHostnames = $domains->where('wildcard_enabled', true)
            ->map(fn (SiteDomain $domain): string => strtolower($domain->hostname))
            ->values()
            ->all();

        $entries = [];

        foreach (explode("\n", $output) as $line) {
            $entry = json_decode($line, true);

            if (is_array($entry) && $this->isSiteError($entry, $hostnames, $wildcardHostnames)) {
                $entries[] = $this->formatLogEntry($entry);
            }
        }

        return array_slice($entries, -$lines);
    }

    /**
     * Whether a journal entry is a warning or error about one of the site's
     * hostnames: a failed request (its `request.host`), or a certificate
     * Caddy couldn't get (its `identifier`).
     *
     * @param  array<string, mixed>  $entry
     * @param  array<int, string>  $hostnames
     * @param  array<int, string>  $wildcardHostnames  Hostnames whose subdomains are part of the site too.
     */
    private function isSiteError(array $entry, array $hostnames, array $wildcardHostnames): bool
    {
        if (! in_array($entry['level'] ?? null, ['warn', 'error'], true)) {
            return false;
        }

        $host = $entry['request']['host'] ?? $entry['identifier'] ?? null;

        if (! is_string($host)) {
            return false;
        }

        $host = strtolower(preg_replace('/:\d+$/', '', $host));

        if (in_array($host, $hostnames, true)) {
            return true;
        }

        foreach ($wildcardHostnames as $wildcardHostname) {
            if (str_ends_with($host, '.'.$wildcardHostname)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One readable line, laid out like Nginx's error log: time, level, the
     * request it was for, then what went wrong. PHP's own messages arrive
     * as an entry called "stderr", with the text in `body`.
     *
     * @param  array<string, mixed>  $entry
     */
    private function formatLogEntry(array $entry): string
    {
        $time = is_numeric($entry['ts'] ?? null)
            ? gmdate('Y/m/d H:i:s', (int) $entry['ts'])
            : '';

        $message = ($entry['msg'] ?? '') === 'stderr' && is_string($entry['body'] ?? null)
            ? trim($entry['body'])
            : (string) ($entry['msg'] ?? '');

        if (is_string($entry['error'] ?? null) && $entry['error'] !== '') {
            $message .= ': '.$entry['error'];
        }

        $request = $entry['request'] ?? null;
        $requestPart = is_array($request)
            ? trim(($request['method'] ?? '').' '.($request['host'] ?? '').($request['uri'] ?? '')).' '
            : '';
        $statusPart = is_int($entry['status'] ?? null) ? "{$entry['status']} " : '';

        return trim("{$time} [{$entry['level']}] {$requestPart}{$statusPart}{$message}");
    }

    public function certificateDirectory(int $siteId, int $domainId): string
    {
        return "/etc/caddy/ssl/domains/{$siteId}/{$domainId}";
    }

    public function certificateGroup(): string
    {
        return (string) config('server.web_user');
    }

    public function obtainsCertificates(): bool
    {
        return true;
    }

    protected function generateDomainConfig(Site $site, SiteDomain $domain): string
    {
        $ssl = $this->siteConfig->shouldUseSsl($domain);

        // Free-domain hostnames are served with the wildcard certificate
        // flitops installs; Caddy obtains certificates for custom domains itself.
        $certificateDirectory = $ssl && $this->isFreeDomain($domain)
            ? $this->certificateDirectory($site->id, $domain->id)
            : null;

        return $this->generator->generate($site, $domain, $ssl, $certificateDirectory);
    }

    private function isFreeDomain(SiteDomain $domain): bool
    {
        $freeDomain = (string) config('server.free_domain');

        return $freeDomain !== '' && str_ends_with($domain->hostname, '.'.$freeDomain);
    }
}
