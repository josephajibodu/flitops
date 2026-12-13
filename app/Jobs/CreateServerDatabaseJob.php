<?php

namespace App\Jobs;

use App\Actions\Database\CreateServerDatabase;
use App\Enums\DatabaseStatus;
use App\Events\ServerDatabasesUpdated;
use App\Jobs\Concerns\DescribesJobFailure;
use App\Models\ServerDatabase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CreateServerDatabaseJob implements ShouldQueue
{
    use DescribesJobFailure, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public ServerDatabase $serverDatabase
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(CreateServerDatabase $action): void
    {
        try {
            $action->execute($this->serverDatabase);
            $this->serverDatabase->update(['status' => DatabaseStatus::Ready]);
        } catch (\Throwable $e) {
            Log::error('CreateServerDatabaseJob failed', [
                'server_database_id' => $this->serverDatabase->id,
                'message' => $e->getMessage(),
            ]);
            $this->serverDatabase->recordFailure($e);
            throw $e;
        } finally {
            event(new ServerDatabasesUpdated($this->serverDatabase->server));
        }
    }

    /**
     * After the last try, including one the queue stopped for taking too
     * long, which never reaches the catch above. Without this it would stay
     * busy for good.
     */
    public function failed(\Throwable $exception): void
    {
        $this->serverDatabase->recordFailure($this->failureReason($exception));
        event(new ServerDatabasesUpdated($this->serverDatabase->server));
    }
}
