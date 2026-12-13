<?php

namespace App\Jobs;

use App\Actions\Worker\CreateWorker;
use App\Events\ServerProcessesUpdated;
use App\Jobs\Concerns\DescribesJobFailure;
use App\Models\Worker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CreateWorkerJob implements ShouldQueue
{
    use DescribesJobFailure, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public Worker $worker
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(CreateWorker $action): void
    {
        try {
            $action->execute($this->worker);
        } catch (\Throwable $e) {
            Log::error('CreateWorkerJob failed', [
                'worker_id' => $this->worker->id,
                'message' => $e->getMessage(),
            ]);
            $this->worker->recordFailure($e);
            throw $e;
        } finally {
            event(new ServerProcessesUpdated($this->worker->server_id));
        }
    }

    /**
     * After the last try, including one the queue stopped for taking too
     * long, which never reaches the catch above. Without this it would stay
     * busy for good.
     */
    public function failed(\Throwable $exception): void
    {
        $this->worker->recordFailure($this->failureReason($exception));
        event(new ServerProcessesUpdated($this->worker->server_id));
    }
}
