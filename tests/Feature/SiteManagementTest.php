<?php

use App\Enums\ProjectType;
use App\Enums\RepositoryProvider;
use App\Enums\ServerStatus;
use App\Enums\ServiceStatus;
use App\Enums\ServiceType;
use App\Enums\SiteStatus;
use App\Enums\UptimeStatus;
use App\Events\ServerSitesUpdated;
use App\Jobs\CreateSiteJob;
use App\Jobs\DeleteSiteJob;
use App\Jobs\DeploySiteJob;
use App\Jobs\SyncEnvironmentJob;
use App\Models\ActivityLog;
use App\Models\Backup;
use App\Models\BackupSchedule;
use App\Models\CronJob;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\ServerConnection;
use App\Models\ServerDatabase;
use App\Models\Service;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Models\SiteIncident;
use App\Models\SshKey;
use App\Models\StorageProvider;
use App\Models\Team;
use App\Models\User;
use App\Models\Worker;
use App\Services\Cloudflare\CloudflareDnsService;
use App\Services\Ssh\SshConnection;
use App\Services\Ssh\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->forUser($this->user)->create();
    $this->user->switchTeam($this->team);
    $this->server = Server::factory()->forTeam($this->team)->create([
        'status' => ServerStatus::Active,
    ]);
});

describe('site creation', function () {
    it('can view the site creation form', function () {
        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/create");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/create')
                ->has('server.data')
                ->has('frameworks')
                ->has('repositoryProviders')
                ->has('phpVersions')
            );
    });

    it('refreshes the databases to pick from when the server broadcasts a database change', function () {
        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/create");

        expect(liveProps($response))->toBe([
            'databases' => ["private:server.{$this->server->id} server.databases.updated"],
        ]);
    });

    it('can create a site with minimal data', function () {
        Queue::fake();

        $response = $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites", [
                'server_id' => $this->server->id,
                'domain' => 'example.com',
                'directory' => '/public',
                'project_type' => 'laravel',
                'php_version' => '8.3',
                'branch' => 'main',
                'repository_provider' => 'github',
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('sites', [
            'server_id' => $this->server->id,
            'domain' => 'example.com',
            'directory' => '/public',
            'project_type' => 'laravel',
            'php_version' => '8.3',
            'status' => 'pending',
        ]);

        Queue::assertPushed(CreateSiteJob::class);
    });

    it('can create a site with repository', function () {
        Queue::fake();

        $response = $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites", [
                'server_id' => $this->server->id,
                'domain' => 'myapp.com',
                'directory' => '/public',
                'repository' => 'username/repo',
                'repository_provider' => 'github',
                'branch' => 'main',
                'project_type' => 'laravel',
                'php_version' => '8.4',
                'auto_deploy' => true,
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('sites', [
            'server_id' => $this->server->id,
            'domain' => 'myapp.com',
            'repository' => 'username/repo',
            'repository_provider' => 'github',
            'branch' => 'main',
            'auto_deploy' => true,
        ]);
    });

    it('does not trigger deployment when a site is created', function () {
        Queue::fake();

        $response = $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites", [
                'server_id' => $this->server->id,
                'domain' => 'manual-deploy.com',
                'directory' => '/public',
                'project_type' => 'laravel',
                'php_version' => '8.3',
                'branch' => 'main',
                'repository_provider' => 'github',
            ]);

        $response->assertRedirect();

        $site = Site::where('domain', 'manual-deploy.com')->firstOrFail();

        $this->assertDatabaseHas('sites', [
            'id' => $site->id,
            'status' => 'pending',
        ]);
        expect($site->deployments()->count())->toBe(0);

        Queue::assertPushed(CreateSiteJob::class);
        Queue::assertNotPushed(DeploySiteJob::class);
    });

    it('creates a default deploy script for laravel projects', function () {
        Queue::fake();

        $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites", [
                'server_id' => $this->server->id,
                'domain' => 'laravel.com',
                'directory' => '/public',
                'project_type' => 'laravel',
                'php_version' => '8.3',
                'branch' => 'main',
                'repository_provider' => 'github',
            ]);

        $site = Site::where('domain', 'laravel.com')->first();

        expect($site)->not->toBeNull();
        expect($site->deployScript)->not->toBeNull();
        expect($site->deployScript->script)->toContain('artisan migrate');
    });

    it('validates domain format', function () {
        $response = $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites", [
                'server_id' => $this->server->id,
                'domain' => 'invalid domain!',
                'directory' => '/public',
                'project_type' => 'laravel',
                'php_version' => '8.3',
                'branch' => 'main',
                'repository_provider' => 'github',
            ]);

        $response->assertSessionHasErrors('domain');
    });

    it('can create a site with site_name instead of domain', function () {
        Queue::fake();

        $mock = Mockery::mock(CloudflareDnsService::class);
        $mock->shouldReceive('createARecord')
            ->once()
            ->with('react-blog.flitops.xyz', '146.190.253.93')
            ->andReturn('cf-record-123');
        $this->app->instance(CloudflareDnsService::class, $mock);

        $this->server->update(['ip_address' => '146.190.253.93']);

        $response = $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites", [
                'server_id' => $this->server->id,
                'site_name' => 'react-blog',
                'directory' => '/public',
                'project_type' => 'laravel',
                'php_version' => '8.3',
                'branch' => 'main',
                'repository_provider' => 'github',
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('sites', [
            'server_id' => $this->server->id,
            'site_name' => 'react-blog',
            'domain' => 'react-blog.flitops.xyz',
            'root_path' => 'react-blog.flitops.xyz',
            'directory' => '/public',
            'project_type' => 'laravel',
            'php_version' => '8.3',
            'status' => 'pending',
        ]);

        $site = Site::query()->where('domain', 'react-blog.flitops.xyz')->firstOrFail();
        $this->assertDatabaseHas('site_domains', [
            'site_id' => $site->id,
            'hostname' => 'react-blog.flitops.xyz',
            'cloudflare_dns_record_id' => 'cf-record-123',
        ]);

        Queue::assertPushed(CreateSiteJob::class);
    });

    it('validates site_name format', function () {
        $response = $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites", [
                'server_id' => $this->server->id,
                'site_name' => 'invalid site name!',
                'directory' => '/public',
                'project_type' => 'laravel',
                'php_version' => '8.3',
                'branch' => 'main',
                'repository_provider' => 'github',
            ]);

        $response->assertSessionHasErrors('site_name');
    });

    it('requires either domain or site_name', function () {
        $response = $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites", [
                'server_id' => $this->server->id,
                'directory' => '/public',
                'project_type' => 'laravel',
                'php_version' => '8.3',
                'branch' => 'main',
                'repository_provider' => 'github',
            ]);

        $response->assertSessionHasErrors(['domain', 'site_name']);
    });

    it('validates repository format', function () {
        $response = $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites", [
                'server_id' => $this->server->id,
                'domain' => 'example.com',
                'directory' => '/public',
                'repository' => 'invalid-repo-format',
                'repository_provider' => 'github',
                'project_type' => 'laravel',
                'php_version' => '8.3',
                'branch' => 'main',
            ]);

        $response->assertSessionHasErrors('repository');
    });

    it('prevents creating sites on other users servers', function () {
        $otherUser = User::factory()->create();
        $otherTeam = Team::factory()->forUser($otherUser)->create();
        $otherServer = Server::factory()->forTeam($otherTeam)->create();

        $response = $this->actingAs($this->user)
            ->post("/{$otherTeam->slug}/servers/{$otherServer->id}/sites", [
                'server_id' => $otherServer->id,
                'domain' => 'example.com',
                'directory' => '/public',
                'project_type' => 'laravel',
                'php_version' => '8.3',
                'branch' => 'main',
                'repository_provider' => 'github',
            ]);

        $response->assertForbidden();
    });
});

describe('sites index (under server)', function () {
    it('can view the sites index for a server', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('servers/sites/index')
                ->has('server.data')
                ->has('sites.data')
                ->where('sites.data.0.domain', $site->domain)
            );
    });

    it('refreshes the sites list when the server broadcasts a site change', function () {
        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites");

        expect(liveProps($response))->toBe([
            'sites' => ["private:server.{$this->server->id} server.sites.updated"],
        ]);
    });

    it('cannot view sites index for other users server', function () {
        $otherUser = User::factory()->create();
        $otherTeam = Team::factory()->forUser($otherUser)->create();
        $otherServer = Server::factory()->forTeam($otherTeam)->create();

        $response = $this->actingAs($this->user)
            ->get("/{$otherTeam->slug}/servers/{$otherServer->id}/sites");

        $response->assertForbidden();
    });
});

describe('site viewing', function () {
    it('can view a site', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/show')
                ->has('server.data')
                ->has('site.data')
                ->where('site.data.domain', $site->domain)
                ->where('site.data.uptime_status', null)
                ->where('site.data.open_incident', null)
            );
    });

    it('shows the site uptime status and the open incident when it is down', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
            'uptime_status' => UptimeStatus::Down,
            'uptime_checked_at' => now(),
        ]);
        SiteIncident::factory()->forSite($site)->resolved()->create(['reason' => 'HTTP 500 response']);
        SiteIncident::factory()->forSite($site)->create(['reason' => 'HTTP 502 response']);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('site.data.uptime_status', 'down')
                ->where('site.data.uptime_status_label', 'Down')
                ->where('site.data.uptime_status_color', 'red')
                ->where('site.data.uptime_checked_at', fn (string $checkedAt) => $checkedAt !== '')
                ->where('site.data.open_incident.reason', 'HTTP 502 response')
                ->has('site.data.open_incident.started_at')
            );
    });

    it('lists only the workers and cron jobs that belong to the site', function () {
        $site = Site::factory()->forServer($this->server)->create();
        $otherSite = Site::factory()->forServer($this->server)->create();
        $siteWorker = Worker::factory()->create(['server_id' => $this->server->id, 'site_id' => $site->id]);
        Worker::factory()->create(['server_id' => $this->server->id, 'site_id' => $otherSite->id]);
        Worker::factory()->create(['server_id' => $this->server->id, 'site_id' => null]);
        $siteCronJob = CronJob::factory()->create(['server_id' => $this->server->id, 'site_id' => $site->id]);
        CronJob::factory()->create(['server_id' => $this->server->id, 'site_id' => $otherSite->id]);
        CronJob::factory()->create(['server_id' => $this->server->id, 'site_id' => null]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/show')
                ->has('workers.data', 1)
                ->where('workers.data.0.id', $siteWorker->id)
                ->has('cronJobs.data', 1)
                ->where('cronJobs.data.0.id', $siteCronJob->id)
            );
    });

    it('refreshes the site when it provisions or deploys, its workers and cron jobs on server process changes, and its domains and backups when they change', function () {
        $site = Site::factory()->create(['server_id' => $this->server->id]);
        $processesListener = "private:server.{$this->server->id} server.processes.updated";
        $backupListener = "private:server.{$this->server->id} backup.status.changed";

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        expect(liveProps($response))->toBe([
            'site' => [
                "private:site.{$site->id} deployment.status.changed",
                "private:site.{$site->id} server.sites.updated",
            ],
            'workers' => [$processesListener],
            'cronJobs' => [$processesListener],
            'domains' => ["private:site.{$site->id} site.domains.updated"],
            'backupSchedule' => [$backupListener],
            'latestBackup' => [$backupListener],
        ]);
    });

    it('sends the site map its domains, the backup schedule of its database and that database\'s latest backup', function () {
        $storage = StorageProvider::factory()->create(['name' => 'Offsite bucket']);
        $database = ServerDatabase::factory()->create(['server_id' => $this->server->id]);
        $site = Site::factory()->forServer($this->server)->create(['server_database_id' => $database->id]);
        $otherSite = Site::factory()->forServer($this->server)->create();
        $domain = SiteDomain::factory()->create(['site_id' => $site->id, 'hostname' => 'shop.example.com']);
        SiteDomain::factory()->create(['site_id' => $otherSite->id]);
        BackupSchedule::factory()->enabled()->create([
            'server_database_id' => $database->id,
            'storage_provider_id' => $storage->id,
            'frequency' => 'hourly',
        ]);
        Backup::factory()->failed()->create(['server_database_id' => $database->id, 'created_at' => now()->subDay()]);
        $latestBackup = Backup::factory()->completed()->create(['server_database_id' => $database->id]);
        Backup::factory()->completed()->create(['created_at' => now()->addMinute()]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/show')
                ->where('usesSqlite', false)
                ->where('domains.data', fn ($domains) => collect($domains)->pluck('id')->sort()->values()->all()
                    === $site->domains()->orderBy('id')->pluck('id')->all())
                ->where('domains.data', fn ($domains) => collect($domains)->pluck('id')->contains($domain->id))
                ->where('backupSchedule.data.frequency', 'hourly')
                ->where('backupSchedule.data.enabled', true)
                ->where('backupStorageName', 'Offsite bucket')
                ->where('latestBackup.data.id', $latestBackup->id)
            );
    });

    it('sends the site map the backups of a site that keeps its data in SQLite', function () {
        $site = Site::factory()->forServer($this->server)->create(['server_database_id' => null]);
        BackupSchedule::factory()->forSite($site)->create(['frequency' => 'weekly']);
        $latestBackup = Backup::factory()->forSite($site)->completed()->create();

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('usesSqlite', true)
                ->where('backupSchedule.data.frequency', 'weekly')
                ->where('latestBackup.data.id', $latestBackup->id)
            );
    });

    it('sends the site map the Redis service installed on the site\'s server', function () {
        Service::factory()->create([
            'server_id' => $this->server->id,
            'type' => ServiceType::Redis,
            'status' => ServiceStatus::Active,
            'installed_version' => '7.2',
        ]);
        $site = Site::factory()->forServer($this->server)->create();

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('redis.status', 'active')
                ->where('redis.status_label', 'Active')
                ->where('redis.version', '7.2')
            );
    });

    it('sends the site map no Redis when the site\'s server has none', function () {
        Service::factory()->create(['server_id' => $this->server->id, 'type' => ServiceType::Nginx]);
        $site = Site::factory()->forServer($this->server)->create();

        $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('redis', null));
    });

    it('sends the site map how many environment variables the site has and who last changed them, without any keys or values', function () {
        $site = Site::factory()->forServer($this->server)->create();
        $site->environmentVariables()->createMany([
            ['key' => 'APP_KEY', 'value' => 'base64:secret'],
            ['key' => 'DB_PASSWORD', 'value' => 'hunter2'],
        ]);
        ActivityLog::factory()->forSite($site)->create(['user_id' => $this->user->id, 'created_at' => now()->subDay()]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('environmentSummary.variables', 2)
                ->where('environmentSummary.updated_by', $this->user->name)
                ->has('environmentSummary.updated_at')
                ->etc()
            );
        expect($response->getContent())->not->toContain('hunter2');
    });

    it('tells the site map the database on another server is reached over the private network', function () {
        $databaseServer = Server::factory()->forTeam($this->team)->database()->create(['private_ip_address' => '10.0.0.5']);
        $database = ServerDatabase::factory()->create(['server_id' => $databaseServer->id]);
        ServerConnection::factory()->create([
            'server_id' => $databaseServer->id,
            'client_server_id' => $this->server->id,
            'host_address' => '10.0.0.5',
        ]);
        $site = Site::factory()->forServer($this->server)->create(['server_database_id' => $database->id]);

        $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('databaseLink.network', 'private')
                ->where('databaseLink.status', 'active')
            );
    });

    it('tells the site map when the database on another server is reached over the public internet', function () {
        $databaseServer = Server::factory()->forTeam($this->team)->database()->create([
            'ip_address' => '203.0.113.20',
            'private_ip_address' => '10.0.0.5',
        ]);
        $database = ServerDatabase::factory()->create(['server_id' => $databaseServer->id]);
        ServerConnection::factory()->create([
            'server_id' => $databaseServer->id,
            'client_server_id' => $this->server->id,
            'host_address' => '203.0.113.20',
        ]);
        $site = Site::factory()->forServer($this->server)->create(['server_database_id' => $database->id]);

        $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('databaseLink.network', 'public'));
    });

    it('tells the site map when the database on another server has no connection set up', function () {
        $databaseServer = Server::factory()->forTeam($this->team)->database()->create();
        $database = ServerDatabase::factory()->create(['server_id' => $databaseServer->id]);
        $site = Site::factory()->forServer($this->server)->create(['server_database_id' => $database->id]);

        $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('databaseLink.network', null)
                ->where('databaseLink.status', 'missing')
            );
    });

    it('sends the site map no database link when the database is on the site\'s own server', function () {
        $database = ServerDatabase::factory()->create(['server_id' => $this->server->id]);
        $site = Site::factory()->forServer($this->server)->create(['server_database_id' => $database->id]);

        $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('databaseLink', null));
    });

    it('sends the site map the build command of a site that is built before it is served', function () {
        $site = Site::factory()->forServer($this->server)->create([
            'project_type' => ProjectType::StaticHtml,
            'build_command' => 'npm run build',
            'single_page_app' => true,
        ]);

        $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('site.data.project_type', 'html')
                ->where('site.data.build_command', 'npm run build')
                ->where('site.data.single_page_app', true)
            );
    });

    it('sends the site map no backups when nothing is scheduled', function () {
        $site = Site::factory()->forServer($this->server)->create(['server_database_id' => null]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('backupSchedule', null)
                ->where('backupStorageName', null)
                ->where('latestBackup', null)
            );
    });

    it('shows the connection details of the database the site uses, taken from the server the database lives on', function () {
        $databaseServer = Server::factory()->forTeam($this->team)->database()->create([
            'ip_address' => '203.0.113.10',
            'ssh_port' => 2222,
            'database_type' => 'postgresql',
        ]);
        $database = ServerDatabase::factory()->create(['server_id' => $databaseServer->id, 'name' => 'shop']);
        $userWithAccess = DatabaseUser::factory()->create([
            'server_id' => $databaseServer->id,
            'username' => 'shop_app',
            'databases' => ['shop', 'reports'],
        ]);
        DatabaseUser::factory()->create(['server_id' => $databaseServer->id, 'databases' => ['reports']]);
        $databaseServer->sshKeys()->attach(SshKey::factory()->create(['user_id' => $this->user->id]));
        $site = Site::factory()->forServer($this->server)->create(['server_database_id' => $database->id]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/show')
                ->where('databaseConnection.server.id', $databaseServer->id)
                ->where('databaseConnection.server.ip_address', '203.0.113.10')
                ->where('databaseConnection.server.ssh_port', 2222)
                ->where('databaseConnection.server.database_type', 'postgresql')
                ->where('databaseConnection.database.name', 'shop')
                ->has('databaseConnection.databaseUsers', 1)
                ->where('databaseConnection.databaseUsers.0.id', $userWithAccess->id)
                ->missing('databaseConnection.databaseUsers.0.password')
                ->where('databaseConnection.sshUser', config('server.user'))
                ->where('databaseConnection.hasSshKey', true)
            );
    });

    it('sends no database connection details when the site has no server database', function () {
        $site = Site::factory()->forServer($this->server)->create(['server_database_id' => null]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/show')
                ->where('databaseConnection', null)
            );
    });

    it('cannot view other users sites', function () {
        $otherUser = User::factory()->create();
        $otherTeam = Team::factory()->forUser($otherUser)->create();
        $otherServer = Server::factory()->forTeam($otherTeam)->create();
        $site = Site::factory()->create([
            'server_id' => $otherServer->id,
        ]);

        $response = $this->actingAs($this->user)
            ->get("/{$otherTeam->slug}/servers/{$otherServer->id}/sites/{$site->id}");

        $response->assertForbidden();
    });
});

describe('site deletion', function () {
    it('can delete a site', function () {
        Queue::fake();
        Event::fake([ServerSitesUpdated::class]);

        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->delete("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}");

        $response->assertRedirect("/{$this->team->slug}/servers/{$this->server->id}/sites");

        expect($site->fresh()->status)->toBe(SiteStatus::Deleting);
        Queue::assertPushed(DeleteSiteJob::class);
        Event::assertDispatched(ServerSitesUpdated::class);
    });

    it('cannot delete other users sites', function () {
        $otherUser = User::factory()->create();
        $otherTeam = Team::factory()->forUser($otherUser)->create();
        $otherServer = Server::factory()->forTeam($otherTeam)->create();
        $site = Site::factory()->create([
            'server_id' => $otherServer->id,
        ]);

        $response = $this->actingAs($this->user)
            ->delete("/{$otherTeam->slug}/servers/{$otherServer->id}/sites/{$site->id}");

        $response->assertForbidden();
    });
});

describe('site sub-pages', function () {
    it('can view site deployments index', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}/deployments");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/deployments/index')
                ->has('server.data')
                ->has('site.data')
                ->has('deployments.data')
            );
    });

    it('can view site environment page', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $sshConnectionMock = Mockery::mock(SshConnection::class);
        $sshConnectionMock->shouldReceive('download')
            ->once()
            ->andReturn("APP_NAME=FlitOps\nAPP_ENV=production");
        $sshConnectionMock->shouldReceive('disconnect')->once();

        $sshServiceMock = Mockery::mock(SshService::class);
        $sshServiceMock->shouldReceive('connect')
            ->once()
            ->withArgs(fn ($server) => $server->is($this->server))
            ->andReturn($sshConnectionMock);
        $this->app->instance(SshService::class, $sshServiceMock);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}/environment");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/environment/show')
                ->has('server.data')
                ->has('site.data')
                ->missing('env_content')
                ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                    ->where('env_content', "APP_NAME=FlitOps\nAPP_ENV=production")
                )
            );
    });

    it('can view site deploy script page', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}/deploy-script");

        $response->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('sites/deploy-script/show')
                ->has('server.data')
                ->has('site.data')
            );
    });
});

describe('deployment triggering', function () {
    it('can trigger deployment manually from deployments endpoint', function () {
        Queue::fake();

        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->post("/{$this->team->slug}/servers/{$this->server->id}/sites/{$site->id}/deployments");

        $response->assertRedirect();

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->id,
            'user_id' => $this->user->id,
            'status' => 'pending',
            'triggered_by' => 'manual',
        ]);

        Queue::assertPushed(DeploySiteJob::class);
    });
});

describe('environment variables', function () {
    it('can update environment variables from env content', function () {
        Queue::fake();

        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->put("/{$this->team->slug}/servers/{$site->server_id}/sites/{$site->id}/environment", [
                'env_content' => "APP_KEY=base64:test\nDB_HOST=localhost",
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('environment_variables', [
            'site_id' => $site->id,
            'key' => 'APP_KEY',
        ]);
        $this->assertDatabaseHas('environment_variables', [
            'site_id' => $site->id,
            'key' => 'DB_HOST',
        ]);

        Queue::assertPushed(SyncEnvironmentJob::class);
    });

    it('ignores comments and blank lines in env content', function () {
        Queue::fake();

        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->put("/{$this->team->slug}/servers/{$site->server_id}/sites/{$site->id}/environment", [
                'env_content' => "# App settings\n\nAPP_ENV=production\n\n# Database\nDB_HOST=127.0.0.1\n",
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('environment_variables', [
            'site_id' => $site->id,
            'key' => 'APP_ENV',
        ]);
        $this->assertDatabaseHas('environment_variables', [
            'site_id' => $site->id,
            'key' => 'DB_HOST',
        ]);
        $this->assertDatabaseCount('environment_variables', 2);
    });

    it('validates malformed env content lines', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->put("/{$this->team->slug}/servers/{$site->server_id}/sites/{$site->id}/environment", [
                'env_content' => "APP_NAME=FlitOps\nINVALID_LINE",
            ]);

        $response->assertSessionHasErrors('env_content');
    });

    it('validates environment variable key format in env content', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->put("/{$this->team->slug}/servers/{$site->server_id}/sites/{$site->id}/environment", [
                'env_content' => '123INVALID=test',
            ]);

        $response->assertSessionHasErrors('env_content');
    });
});

describe('deploy script', function () {
    it('can update deploy script', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);
        $site->deployScript()->create(['script' => 'echo "test"']);

        $newScript = 'cd $SITE_ROOT && git pull';

        $response = $this->actingAs($this->user)
            ->put("/{$this->team->slug}/servers/{$site->server_id}/sites/{$site->id}/deploy-script", [
                'script' => $newScript,
            ]);

        $response->assertRedirect();

        $site->refresh();
        expect($site->deployScript->script)->toBe($newScript);
    });

    it('validates deploy script is required', function () {
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
        ]);

        $response = $this->actingAs($this->user)
            ->put("/{$this->team->slug}/servers/{$site->server_id}/sites/{$site->id}/deploy-script", [
                'script' => '',
            ]);

        $response->assertSessionHasErrors('script');
    });
});

describe('site model', function () {
    it('generates correct root path', function () {
        $site = Site::factory()->create([
            'domain' => 'test.example.com',
        ]);

        expect($site->rootPath())->toBe('/home/artisan/test.example.com');
    });

    it('generates correct web root with directory', function () {
        $site = Site::factory()->create([
            'domain' => 'test.example.com',
            'directory' => '/public',
        ]);

        // webRoot() resolves through the `current` release symlink.
        expect($site->webRoot())->toBe('/home/artisan/test.example.com/current/public');
    });

    it('generates correct repository URL', function () {
        $site = Site::factory()->create([
            'repository' => 'user/repo',
            'repository_provider' => RepositoryProvider::Github,
        ]);

        expect($site->repositoryUrl())->toBe('https://github.com/user/repo');
    });
});
