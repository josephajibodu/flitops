<?php

use App\Events\ServerSitesUpdated;
use App\Jobs\MoveSitePhpPoolJob;
use App\Models\Server;
use App\Models\Site;
use App\Models\Team;
use App\Models\User;
use App\Notifications\SitePhpVersionChangeFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->server = Server::factory()->forTeam(Team::factory()->forUser($this->owner)->create())->create();
    $this->site = Site::factory()->forServer($this->server)->isolated('example_com')->create([
        'domain' => 'example.com',
        'php_version' => '8.4',
    ]);
});

it('puts the old php version back and emails the owner when a move fails for good', function () {
    Event::fake([ServerSitesUpdated::class]);
    Notification::fake();

    (new MoveSitePhpPoolJob($this->site, '8.3'))->failed(new RuntimeException('Connection timed out'));

    expect($this->site->fresh()->php_version)->toBe('8.3');
    Event::assertDispatched(ServerSitesUpdated::class, fn (ServerSitesUpdated $event) => $event->site?->is($this->site));
    Notification::assertSentTo($this->owner, SitePhpVersionChangeFailed::class, function (SitePhpVersionChangeFailed $notification) {
        return $notification->attemptedPhpVersion === '8.4'
            && $notification->restoredPhpVersion === '8.3'
            && $notification->errorMessage === 'Connection timed out'
            && $notification->toMail($this->owner)->subject === 'PHP version not changed: example.com';
    });
});

it('keeps a newer php version chosen after the failed move was queued', function () {
    Notification::fake();
    $job = new MoveSitePhpPoolJob($this->site, '8.3');
    $this->site->update(['php_version' => '8.5']);

    $job->failed(new RuntimeException('Connection timed out'));

    expect($this->site->fresh()->php_version)->toBe('8.5');
    Notification::assertSentTo($this->owner, SitePhpVersionChangeFailed::class, fn (SitePhpVersionChangeFailed $notification) => $notification->restoredPhpVersion === null);
});
