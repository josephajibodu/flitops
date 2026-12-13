<?php

use App\Enums\CronJobStatus;
use App\Enums\DatabaseStatus;
use App\Enums\WorkerStatus;
use App\Events\ServerDatabasesUpdated;
use App\Events\ServerProcessesUpdated;
use App\Jobs\DestroyCronJobJob;
use App\Jobs\DestroyDatabaseUserJob;
use App\Jobs\DestroyServerDatabaseJob;
use App\Jobs\DestroyWorkerJob;
use App\Models\CronJob;
use App\Models\DatabaseUser;
use App\Models\ServerDatabase;
use App\Models\Worker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

it('shows a delete that gave up as failed, not deleting for good', function (Closure $makeJob, BackedEnum $failed, string $event) {
    Event::fake([ServerProcessesUpdated::class, ServerDatabasesUpdated::class]);
    [$job, $model] = $makeJob();

    $job->failed(new RuntimeException('Connection timed out'));

    expect($model->fresh()->status)->toBe($failed)
        ->and($model->fresh()->error_message)->toBe('Connection timed out');
    Event::assertDispatched($event);
})->with([
    'worker' => [function () {
        $worker = Worker::factory()->create(['status' => WorkerStatus::Deleting]);

        return [new DestroyWorkerJob($worker), $worker];
    }, WorkerStatus::Failed, ServerProcessesUpdated::class],
    'cron job' => [function () {
        $cronJob = CronJob::factory()->create(['status' => CronJobStatus::Deleting]);

        return [new DestroyCronJobJob($cronJob), $cronJob];
    }, CronJobStatus::Failed, ServerProcessesUpdated::class],
    'database' => [function () {
        $database = ServerDatabase::factory()->create(['status' => DatabaseStatus::Deleting]);

        return [new DestroyServerDatabaseJob($database), $database];
    }, DatabaseStatus::Failed, ServerDatabasesUpdated::class],
    'database user' => [function () {
        $user = DatabaseUser::factory()->create(['status' => DatabaseStatus::Deleting]);

        return [new DestroyDatabaseUserJob($user), $user];
    }, DatabaseStatus::Failed, ServerDatabasesUpdated::class],
]);
