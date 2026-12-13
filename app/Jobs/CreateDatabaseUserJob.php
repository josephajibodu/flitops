<?php

namespace App\Jobs;

use App\Actions\Database\CreateDatabaseUser;
use App\Enums\DatabaseStatus;
use App\Events\ServerDatabasesUpdated;
use App\Jobs\Concerns\DescribesJobFailure;
use App\Models\DatabaseUser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CreateDatabaseUserJob implements ShouldQueue
{
    use DescribesJobFailure, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public DatabaseUser $databaseUser
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(CreateDatabaseUser $action): void
    {
        try {
            $action->execute($this->databaseUser);
            $this->databaseUser->update(['status' => DatabaseStatus::Ready]);
        } catch (\Throwable $e) {
            Log::error('CreateDatabaseUserJob failed', [
                'database_user_id' => $this->databaseUser->id,
                'message' => $e->getMessage(),
            ]);
            $this->databaseUser->recordFailure($e);
            throw $e;
        } finally {
            event(new ServerDatabasesUpdated($this->databaseUser->server));
        }
    }

    /**
     * After the last try, including one the queue stopped for taking too
     * long, which never reaches the catch above. Without this it would stay
     * busy for good.
     */
    public function failed(\Throwable $exception): void
    {
        $this->databaseUser->recordFailure($this->failureReason($exception));
        event(new ServerDatabasesUpdated($this->databaseUser->server));
    }
}
