<?php

namespace App\Jobs;

use App\Actions\Sites\RunSiteCommand;
use App\Enums\SiteCommandRunStatus;
use App\Events\SiteCommandRunStatusChanged;
use App\Exceptions\SshCommandException;
use App\Jobs\Concerns\DescribesJobFailure;
use App\Models\SiteCommandRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RunSiteCommandJob implements ShouldQueue
{
    use DescribesJobFailure, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 330;

    public function __construct(
        public SiteCommandRun $run
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(RunSiteCommand $action): void
    {
        try {
            $action->execute($this->run);
        } catch (\Throwable $e) {
            Log::error('RunSiteCommandJob failed', [
                'site_command_run_id' => $this->run->id,
                'message' => $e->getMessage(),
            ]);
            $this->run->update([
                'status' => SiteCommandRunStatus::Failed,
                'output' => ($this->run->output ?? '')."\n\nError: ".$e->getMessage(),
                'exit_code' => $e instanceof SshCommandException ? $e->exitCode : 1,
                'finished_at' => now(),
            ]);
            SiteCommandRunStatusChanged::dispatch($this->run->fresh('site'));
            throw $e;
        }
    }

    /**
     * After the last try, including one the queue stopped for taking too
     * long, which never reaches the catch above. Without this it would stay
     * busy for good.
     */
    public function failed(\Throwable $exception): void
    {
        $run = $this->run->fresh();

        if ($run === null || $run->status === SiteCommandRunStatus::Failed) {
            return;
        }

        $run->update([
            'status' => SiteCommandRunStatus::Failed,
            'output' => ($run->output ?? '')."\n\nError: ".$this->failureReason($exception),
            'exit_code' => 1,
            'finished_at' => now(),
        ]);
        SiteCommandRunStatusChanged::dispatch($run->fresh('site'));
    }
}
