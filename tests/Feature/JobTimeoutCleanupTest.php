<?php

use App\Enums\CronJobStatus;
use App\Enums\DatabaseStatus;
use App\Enums\NodeVersion;
use App\Enums\SecurityCheckStatus;
use App\Enums\ServiceStatus;
use App\Enums\SiteCommandRunStatus;
use App\Enums\SiteStatus;
use App\Enums\SshKeyStatus;
use App\Enums\WorkerStatus;
use App\Events\ServerDatabasesUpdated;
use App\Events\ServerProcessesUpdated;
use App\Jobs\CheckServerSecurityJob;
use App\Jobs\CreateCronJobJob;
use App\Jobs\CreateDatabaseUserJob;
use App\Jobs\CreateServerDatabaseJob;
use App\Jobs\CreateWorkerJob;
use App\Jobs\DeleteSiteJob;
use App\Jobs\EnableCronJobJob;
use App\Jobs\InstallNodeVersionJob;
use App\Jobs\RunSiteCommandJob;
use App\Jobs\SyncSshKeyJob;
use App\Models\CronJob;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\ServerDatabase;
use App\Models\ServerSecurityCheck;
use App\Models\Site;
use App\Models\SiteCommandRun;
use App\Models\SshKey;
use App\Models\Worker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function timedOut(): TimeoutExceededException
{
    return new TimeoutExceededException('App\Jobs\SomeJob has timed out.');
}

it('shows an item whose job ran out of time as failed, saying so plainly', function (Closure $makeJob, BackedEnum $failed, string $reason, string $event) {
    Event::fake([ServerProcessesUpdated::class, ServerDatabasesUpdated::class]);
    [$job, $model] = $makeJob();

    $job->failed(timedOut());

    expect($model->fresh())
        ->status->toBe($failed)
        ->error_message->toBe($reason);
    Event::assertDispatched($event);
})->with([
    'new worker' => [function () {
        $worker = Worker::factory()->create(['status' => WorkerStatus::Pending]);

        return [new CreateWorkerJob($worker), $worker];
    }, WorkerStatus::Failed, 'This took longer than 2 minutes, so it was stopped. Try again.', ServerProcessesUpdated::class],
    'new cron job' => [function () {
        $cronJob = CronJob::factory()->create(['status' => CronJobStatus::Pending]);

        return [new CreateCronJobJob($cronJob), $cronJob];
    }, CronJobStatus::Failed, 'This took longer than 2 minutes, so it was stopped. Try again.', ServerProcessesUpdated::class],
    'cron job being enabled' => [function () {
        $cronJob = CronJob::factory()->create(['status' => CronJobStatus::Pending]);

        return [new EnableCronJobJob($cronJob), $cronJob];
    }, CronJobStatus::Failed, 'This took longer than 60 seconds, so it was stopped. Try again.', ServerProcessesUpdated::class],
    'new database' => [function () {
        $database = ServerDatabase::factory()->create(['status' => DatabaseStatus::Pending]);

        return [new CreateServerDatabaseJob($database), $database];
    }, DatabaseStatus::Failed, 'This took longer than 2 minutes, so it was stopped. Try again.', ServerDatabasesUpdated::class],
    'new database user' => [function () {
        $user = DatabaseUser::factory()->create(['status' => DatabaseStatus::Pending]);

        return [new CreateDatabaseUserJob($user), $user];
    }, DatabaseStatus::Failed, 'This took longer than 2 minutes, so it was stopped. Try again.', ServerDatabasesUpdated::class],
]);

it('keeps the queue\'s own reason when a job fails for another reason', function () {
    Event::fake([ServerProcessesUpdated::class]);
    $worker = Worker::factory()->create(['status' => WorkerStatus::Pending]);

    (new CreateWorkerJob($worker))->failed(new RuntimeException('Connection refused'));

    expect($worker->fresh()->error_message)->toBe('Connection refused');
});

it('shows a node switch that ran out of time as failed', function () {
    $server = Server::factory()->create(['node_status' => ServiceStatus::Installing]);

    (new InstallNodeVersionJob($server, NodeVersion::Node22))->failed(timedOut());

    expect($server->fresh())
        ->node_status->toBe(ServiceStatus::Failed)
        ->and($server->fresh()->meta['node_install_error'])->toBe('This took longer than 15 minutes, so it was stopped. Try again.');
});

it('shows an ssh key copy that ran out of time as failed', function () {
    $server = Server::factory()->create();
    $sshKey = SshKey::factory()->create();
    $sshKey->servers()->attach($server->id, ['system_user' => config('server.user'), 'status' => SshKeyStatus::Syncing]);

    (new SyncSshKeyJob($sshKey, $server))->failed(timedOut());

    expect($sshKey->servers()->first()->pivot)
        ->status->toBe(SshKeyStatus::Failed)
        ->error_message->toBe('This took longer than 60 seconds, so it was stopped. Try again.');
});

it('ends a command run that ran out of time, keeping what it printed', function () {
    $run = SiteCommandRun::factory()->running()->create(['output' => 'Migrating...']);

    (new RunSiteCommandJob($run))->failed(timedOut());

    expect($run->fresh())
        ->status->toBe(SiteCommandRunStatus::Failed)
        ->output->toBe("Migrating...\n\nError: This took longer than 5 minutes, so it was stopped. Try again.")
        ->finished_at->not->toBeNull();
});

it('leaves a command run that already failed as it is', function () {
    $run = SiteCommandRun::factory()->failed()->create(['output' => 'Error: exit code 1']);

    (new RunSiteCommandJob($run))->failed(new RuntimeException('exit code 1'));

    expect($run->fresh()->output)->toBe('Error: exit code 1');
});

it('shows a security check that ran out of time as not checked', function () {
    $check = ServerSecurityCheck::factory()->status(SecurityCheckStatus::Checking)->create();

    (new CheckServerSecurityJob($check))->failed(timedOut());

    expect($check->fresh())
        ->status->toBe(SecurityCheckStatus::CheckFailed)
        ->detail->toBe("We couldn't check this server: This took longer than 2 minutes, so it was stopped. Try again.");
});

it('shows a site whose delete gave up as failed, so it can be deleted again', function () {
    $site = Site::factory()->create(['status' => SiteStatus::Deleting]);

    (new DeleteSiteJob($site))->failed(timedOut());

    expect($site->fresh()->status)->toBe(SiteStatus::Failed);
});
