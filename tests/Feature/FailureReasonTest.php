<?php

use App\Actions\ServerPhp\InstallPhpVersion;
use App\Actions\Worker\CreateWorker;
use App\Enums\CredentialType;
use App\Enums\ServiceStatus;
use App\Enums\ServiceType;
use App\Enums\SshKeyStatus;
use App\Enums\WorkerStatus;
use App\Http\Resources\WorkerResource;
use App\Jobs\CreateWorkerJob;
use App\Jobs\InstallPhpVersionJob;
use App\Jobs\SyncSshKeyJob;
use App\Models\Server;
use App\Models\Service;
use App\Models\SshKey;
use App\Models\Worker;
use App\Services\Ssh\SshService;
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

it('keeps why a PHP version could not be installed', function () {
    $service = Service::factory()->create(['type' => ServiceType::Php, 'version' => '8.4', 'status' => ServiceStatus::Pending]);
    $this->mock(InstallPhpVersion::class)->shouldReceive('execute')->andThrow(new RuntimeException('E: Unable to locate package php8.4-fpm'));

    expect(fn () => (new InstallPhpVersionJob($service))->handle(app(InstallPhpVersion::class)))->toThrow(RuntimeException::class);

    expect($service->fresh())
        ->status->toBe(ServiceStatus::Failed)
        ->type_data->toMatchArray(['install_error' => 'E: Unable to locate package php8.4-fpm']);
});

it('keeps why an SSH key could not be added to a server', function () {
    $server = Server::factory()->create();
    $sshKey = SshKey::factory()->create();
    $sshKey->servers()->attach($server->id, ['system_user' => config('server.user'), 'status' => SshKeyStatus::Pending]);
    $this->mock(SshService::class)->shouldReceive('connect')->andThrow(new RuntimeException('Connection refused'));

    expect(fn () => (new SyncSshKeyJob($sshKey, $server))->handle(app(SshService::class)))->toThrow(RuntimeException::class);

    expect($sshKey->servers()->first()->pivot)
        ->status->toBe(SshKeyStatus::Failed)
        ->error_message->toBe('Connection refused');
});
