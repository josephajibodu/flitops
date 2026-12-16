<?php

use App\Enums\ConnectionStatus;
use App\Enums\NginxFileSection;
use App\Enums\ServerStatus;
use App\Models\Server;
use App\Models\Site;
use App\Models\Team;
use App\Models\User;
use App\Services\Ssh\SshConnection;
use App\Services\Ssh\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

/**
 * A fake SSH connection that records every command and answers `tail` with
 * the given log output.
 *
 * @param  array<int, string>  $commands
 */
function errorLogConnection(array &$commands, string $logOutput = ''): SshConnection
{
    $connection = Mockery::mock(SshConnection::class)->makePartial();
    $connection->shouldReceive('exec')->andReturnUsing(function (string $command) use (&$commands, $logOutput) {
        $commands[] = $command;

        return match (true) {
            str_contains($command, 'nginx -t') => 'syntax is ok',
            str_contains($command, 'tail -n') => $logOutput,
            default => '',
        };
    });
    $connection->shouldReceive('disconnect')->andReturnNull();

    return $connection;
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->forUser($this->user)->create();
    $this->server = Server::factory()->forTeam($this->team)->create([
        'status' => ServerStatus::Active,
        'connection_status' => ConnectionStatus::Successful,
    ]);
    $this->site = Site::factory()->forServer($this->server)->create();
});

it('points every domain at the site\'s own error log', function () {
    $commands = [];
    $this->server->webServer()->syncSite($this->site, errorLogConnection($commands));

    expect($this->site->nginxFiles()->where('section', NginxFileSection::Main->value)->value('content'))
        ->toContain("error_log /var/log/nginx/{$this->site->ulid}-error.log;");
});

it('shows the last lines of the site\'s error log', function () {
    $commands = [];
    $sshService = Mockery::mock(SshService::class);
    $sshService->shouldReceive('connect')->once()->andReturn(errorLogConnection($commands, "first error\nupstream sent too big header\n"));
    $this->app->instance(SshService::class, $sshService);

    $this->actingAs($this->user)
        ->get("/{$this->team->slug}/servers/{$this->server->id}/apps/{$this->site->id}/logs")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('sites/logs/index')
            ->where('webServer', 'Nginx')
            ->missing('errorLog')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('errorLog.lines', ['first error', 'upstream sent too big header'])
                ->where('errorLog.failed', false)
            )
        );

    $path = escapeshellarg("/var/log/nginx/{$this->site->ulid}-error.log");

    expect($commands)->toBe(["if sudo test -f {$path}; then sudo tail -n 100 {$path}; fi"]);
});

it('says the error log could not be read when the server is unreachable', function () {
    $sshService = Mockery::mock(SshService::class);
    $sshService->shouldReceive('connect')->andThrow(new RuntimeException('Connection refused'));
    $this->app->instance(SshService::class, $sshService);

    $this->actingAs($this->user)
        ->get("/{$this->team->slug}/servers/{$this->server->id}/apps/{$this->site->id}/logs")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('errorLog.lines', [])
                ->where('errorLog.failed', true)
            )
        );
});

it('shows Caddy\'s errors and PHP messages for the site\'s own domains from the journal', function () {
    $this->server->update(['web_server' => 'caddy']);
    $site = Site::factory()->forServer($this->server)->create(['domain' => 'myapp.com']);

    $journal = implode("\n", [
        '{"level":"error","ts":1797415200.5,"logger":"http.log.error","msg":"dialing backend: dial unix /run/php/php8.4-fpm.sock: connect: no such file or directory","request":{"method":"GET","host":"myapp.com","uri":"/"},"status":502}',
        '{"level":"error","ts":1797415201,"logger":"http.log.error","msg":"not this app","request":{"method":"GET","host":"notmyapp.com","uri":"/"},"status":502}',
        '{"level":"info","ts":1797415202,"logger":"tls.obtain","msg":"certificate obtained successfully","identifier":"myapp.com"}',
        'not json mentioning myapp.com',
        '{"level":"error","ts":1797415203,"logger":"http.reverse_proxy.transport.fastcgi","msg":"stderr","request":{"method":"POST","host":"www.myapp.com:443","uri":"/checkout"},"body":"PHP message: PHP Fatal error:  Uncaught Error in /app/index.php:3\n"}',
        '{"level":"error","ts":1797415204,"logger":"tls.obtain","msg":"could not get certificate from issuer","identifier":"myapp.com","error":"DNS problem: NXDOMAIN"}',
    ]);

    $commands = [];
    $sshService = Mockery::mock(SshService::class);
    $sshService->shouldReceive('connect')->once()->andReturn(errorLogConnection($commands, $journal));
    $this->app->instance(SshService::class, $sshService);

    $this->actingAs($this->user)
        ->get("/{$this->team->slug}/servers/{$this->server->id}/apps/{$site->id}/logs")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('webServer', 'Caddy')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('errorLog.lines', [
                    '2026/12/16 10:00:00 [error] GET myapp.com/ 502 dialing backend: dial unix /run/php/php8.4-fpm.sock: connect: no such file or directory',
                    '2026/12/16 10:00:03 [error] POST www.myapp.com:443/checkout PHP message: PHP Fatal error:  Uncaught Error in /app/index.php:3',
                    '2026/12/16 10:00:04 [error] could not get certificate from issuer: DNS problem: NXDOMAIN',
                ])
                ->where('errorLog.failed', false)
            )
        );

    expect($commands)->toBe(["sudo journalctl -u caddy -o cat --no-pager -n 20000 | grep -F -e 'myapp.com' | tail -n 500"]);
});

it('does not show the logs of a site on another team\'s server', function () {
    $otherServer = Server::factory()->forTeam(Team::factory()->forUser(User::factory()->create())->create())->create();
    $otherSite = Site::factory()->forServer($otherServer)->create();

    $this->actingAs($this->user)
        ->get("/{$this->team->slug}/servers/{$otherServer->id}/apps/{$otherSite->id}/logs")
        ->assertNotFound();
});
