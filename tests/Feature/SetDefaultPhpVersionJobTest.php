<?php

use App\Enums\ServiceType;
use App\Events\ServerPhpUpdated;
use App\Exceptions\SshCommandException;
use App\Jobs\SetDefaultPhpVersionJob;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Notifications\ServerDefaultPhpChangeFailed;
use App\Services\Ssh\SshConnection;
use App\Services\Ssh\SshService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->server = Server::factory()->forTeam(Team::factory()->forUser($this->owner)->create())->create(['php_version' => '8.4']);
    $this->oldDefault = $this->server->createService(ServiceType::Php, '8.3', false);
    $this->newDefault = $this->server->createService(ServiceType::Php, '8.4', true);
});

it('lets a failed switch on the server fail the job', function () {
    Event::fake([ServerPhpUpdated::class]);
    $connection = Mockery::mock(SshConnection::class);
    $connection->shouldReceive('sudo')
        ->with('update-alternatives --set php /usr/bin/php8.4', 10)
        ->andThrow(new SshCommandException('sudo update-alternatives --set php /usr/bin/php8.4', 2, '', 'update-alternatives: error: alternative /usr/bin/php8.4 for php not registered'));
    $connection->shouldReceive('disconnect');
    $sshService = Mockery::mock(SshService::class);
    $sshService->shouldReceive('connect')->andReturn($connection);

    expect(fn () => (new SetDefaultPhpVersionJob($this->newDefault, '8.3'))->handle($sshService))
        ->toThrow(SshCommandException::class, 'not registered');
});

it('puts the previous default back and emails the owner when the switch fails for good', function () {
    Event::fake([ServerPhpUpdated::class]);
    Notification::fake();

    (new SetDefaultPhpVersionJob($this->newDefault, '8.3'))->failed(new RuntimeException('not registered'));

    expect($this->oldDefault->fresh()->is_default)->toBeTrue()
        ->and($this->newDefault->fresh()->is_default)->toBeFalse()
        ->and($this->server->fresh()->php_version)->toBe('8.3');
    Event::assertDispatched(ServerPhpUpdated::class);
    Notification::assertSentTo($this->owner, ServerDefaultPhpChangeFailed::class, function (ServerDefaultPhpChangeFailed $notification) {
        return $notification->attemptedPhpVersion === '8.4'
            && $notification->restoredPhpVersion === '8.3'
            && $notification->toMail($this->owner)->subject === "Default PHP version not changed: {$this->server->name}";
    });
});

it('keeps a default picked after the failed switch was queued', function () {
    Notification::fake();
    $job = new SetDefaultPhpVersionJob($this->newDefault, '8.3');
    $this->newDefault->update(['is_default' => false]);
    $this->oldDefault->update(['is_default' => true]);
    $this->server->update(['php_version' => '8.3']);
    $job->phpService->refresh();

    $job->failed(new RuntimeException('not registered'));

    expect($this->oldDefault->fresh()->is_default)->toBeTrue()
        ->and($this->server->fresh()->php_version)->toBe('8.3');
    Notification::assertSentTo($this->owner, ServerDefaultPhpChangeFailed::class, fn (ServerDefaultPhpChangeFailed $notification) => $notification->restoredPhpVersion === null);
});
