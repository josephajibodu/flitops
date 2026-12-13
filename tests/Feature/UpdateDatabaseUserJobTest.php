<?php

use App\Enums\DatabaseStatus;
use App\Events\ServerDatabasesUpdated;
use App\Jobs\UpdateDatabaseUserJob;
use App\Models\DatabaseUser;
use Illuminate\Support\Facades\Event;

it('marks the database user failed when an update fails for good', function () {
    Event::fake([ServerDatabasesUpdated::class]);
    $databaseUser = DatabaseUser::factory()->create(['status' => DatabaseStatus::Ready]);

    (new UpdateDatabaseUserJob($databaseUser))->failed(new RuntimeException('Connection timed out'));

    expect($databaseUser->fresh()->status)->toBe(DatabaseStatus::Failed);
    Event::assertDispatched(ServerDatabasesUpdated::class);
});
