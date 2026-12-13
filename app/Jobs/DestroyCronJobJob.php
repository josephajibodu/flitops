<?php

namespace App\Jobs;

use App\Actions\CronJob\DestroyCronJob;
use App\Enums\CronJobStatus;
use App\Events\ServerProcessesUpdated;
use App\Models\CronJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DestroyCronJobJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public CronJob $cronJob
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(DestroyCronJob $action): void
    {
        // Capture before delete so the event still fires correctly afterwards.
        $serverId = $this->cronJob->server_id;

        try {
            $action->execute($this->cronJob);
            $this->cronJob->delete();
        } catch (\Throwable $e) {
            Log::error('DestroyCronJobJob failed', [
                'cron_job_id' => $this->cronJob->id,
                'message' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            event(new ServerProcessesUpdated($serverId));
        }
    }

    /**
     * Once the last try fails, or the job times out, show it as failed
     * instead of "Deleting" for good, so the user can delete it again.
     */
    public function failed(\Throwable $exception): void
    {
        if (! $this->cronJob->exists) {
            return;
        }

        $this->cronJob->update(['status' => CronJobStatus::Failed]);
        event(new ServerProcessesUpdated($this->cronJob->server_id));
    }
}
