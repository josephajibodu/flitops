<?php

use App\Actions\Worker\CreateWorker;
use App\Enums\CredentialType;
use App\Enums\WorkerStatus;
use App\Http\Resources\WorkerResource;
use App\Jobs\CreateWorkerJob;
use App\Models\Worker;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('keeps why a worker could not be set up, without the server passwords', function () {
    $worker = Worker::factory()->create(['status' => WorkerStatus::Pending]);
    $worker->server->credentials()->create(['type' => CredentialType::SudoPassword, 'value' => 's3cret-sudo']);
    $this->mock(CreateWorker::class)->shouldReceive('execute')
        ->andThrow(new RuntimeException('sudo: incorrect password s3cret-sudo for supervisorctl'));

    expect(fn () => (new CreateWorkerJob($worker))->handle(app(CreateWorker::class)))->toThrow(RuntimeException::class);

    expect($worker->fresh())
        ->status->toBe(WorkerStatus::Failed)
        ->error_message->toBe('sudo: incorrect password [redacted] for supervisorctl');
});

it('forgets the reason once the item is working again', function () {
    $worker = Worker::factory()->create(['status' => WorkerStatus::Failed, 'error_message' => 'Connection timed out']);

    $worker->update(['status' => WorkerStatus::Active]);

    expect($worker->fresh()->error_message)->toBeNull();
});

it('shows the reason to the page', function () {
    $worker = Worker::factory()->create(['status' => WorkerStatus::Failed, 'error_message' => 'Connection timed out']);

    expect((new WorkerResource($worker))->resolve())
        ->toHaveKey('error_message', 'Connection timed out');
});
