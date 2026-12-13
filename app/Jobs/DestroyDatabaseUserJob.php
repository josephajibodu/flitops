<?php

namespace App\Jobs;

use App\Actions\Database\DestroyDatabaseUser;
use App\Enums\DatabaseStatus;
use App\Events\ServerDatabasesUpdated;
use App\Models\DatabaseUser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DestroyDatabaseUserJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public DatabaseUser $databaseUser
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(DestroyDatabaseUser $action): void
    {
        $server = $this->databaseUser->server;

        try {
            $action->execute($this->databaseUser);
            $this->databaseUser->delete();
        } catch (\Throwable $e) {
            Log::error('DestroyDatabaseUserJob failed', [
                'database_user_id' => $this->databaseUser->id,
                'message' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            event(new ServerDatabasesUpdated($server));
        }
    }

    /**
     * Once the last try fails, or the job times out, show it as failed
     * instead of "Deleting" for good, so the user can delete it again.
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
