<?php

namespace App\Jobs;

use App\Actions\CronJob\EnableCronJob;
use App\Enums\CronJobStatus;
use App\Events\ServerProcessesUpdated;
use App\Jobs\Concerns\DescribesJobFailure;
use App\Models\CronJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class EnableCronJobJob implements ShouldQueue
{
    use DescribesJobFailure, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(
        public CronJob $cronJob
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(EnableCronJob $action): void
    {
        try {
            $action->execute($this->cronJob);
            $this->cronJob->update(['status' => CronJobStatus::Active]);
        } catch (\Throwable $e) {
            Log::error('EnableCronJobJob failed', [
                'cron_job_id' => $this->cronJob->id,
                'message' => $e->getMessage(),
            ]);
            $this->cronJob->recordFailure($e);
            throw $e;
        } finally {
            event(new ServerProcessesUpdated($this->cronJob->server_id));
        }
    }

    /**
     * After the last try, including one the queue stopped for taking too
     * long, which never reaches the catch above. Without this it would stay
     * busy for good.
     */
    public function failed(\Throwable $exception): void
    {
        $this->cronJob->recordFailure($this->failureReason($exception));
        event(new ServerProcessesUpdated($this->cronJob->server_id));
    }
}
