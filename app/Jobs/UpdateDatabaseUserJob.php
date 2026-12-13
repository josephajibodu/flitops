<?php

namespace App\Jobs;

use App\Actions\Database\UpdateDatabaseUser;
use App\Enums\DatabaseStatus;
use App\Events\ServerDatabasesUpdated;
use App\Models\DatabaseUser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class UpdateDatabaseUserJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public DatabaseUser $databaseUser
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(UpdateDatabaseUser $action): void
    {
        try {
            $action->execute($this->databaseUser);
            $this->databaseUser->update(['status' => DatabaseStatus::Ready]);
        } catch (\Throwable $e) {
            Log::error('UpdateDatabaseUserJob failed', [
                'database_user_id' => $this->databaseUser->id,
                'message' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            event(new ServerDatabasesUpdated($this->databaseUser->server));
        }
    }

    /**
     * The new password, databases and permission were already saved, so an
     * update that fails for good (an error or a timeout) is marked failed
     * rather than left looking applied.
     */
    public function failed(\Throwable $exception): void
    {
        if (! $this->databaseUser->exists) {
            return;
        }

        $this->databaseUser->update(['status' => DatabaseStatus::Failed]);
        event(new ServerDatabasesUpdated($this->databaseUser->server));
    }
}
