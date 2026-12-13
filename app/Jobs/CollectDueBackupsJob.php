<?php

namespace App\Jobs;

use App\Actions\Backups\RunDatabaseBackup;
use App\Actions\Backups\RunSqliteBackup;
use App\Enums\BackupStatus;
use App\Enums\PlanFeature;
use App\Exceptions\BackupFailedException;
use App\Models\BackupSchedule;
use App\Models\Server;
use App\Notifications\DatabaseBackupFailed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class CollectDueBackupsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    /**
     * Dispatch one RunBackupJob per due, enabled schedule — each backup runs
     * as its own queued job so one slow or unreachable server can't delay
     * the rest, matching CollectAllServerMetricsJob's fan-out pattern. A
     * schedule whose team owner's plan has no backups is skipped, not
     * deleted, so it resumes after an upgrade.
     */
    public function handle(RunDatabaseBackup $databaseBackup, RunSqliteBackup $sqliteBackup): void
    {
        BackupSchedule::query()
            ->where('enabled', true)
            ->where('next_run_at', '<=', now())
            ->with('serverDatabase.server.team.owner', 'site.server.team.owner', 'storageProvider')
            ->each(function (BackupSchedule $schedule) use ($databaseBackup, $sqliteBackup) {
                // Advance next_run_at inside a transaction before dispatching
                // so a slow tick can't dispatch the same schedule twice.
                $dueNow = DB::transaction(function () use ($schedule) {
                    $locked = BackupSchedule::query()
                        ->whereKey($schedule->id)
                        ->where('next_run_at', '<=', now())
                        ->lockForUpdate()
                        ->first();

                    if (! $locked) {
                        return false;
                    }

                    $locked->update(['next_run_at' => $locked->computeNextRunAt()]);

                    return true;
                });

                if (! $dueNow) {
                    return;
                }

                $server = $schedule->site?->server ?? $schedule->serverDatabase->server;
                if (! $server->team?->planIncludes(PlanFeature::DatabaseBackups)) {
                    return;
                }

                if (! $server->isReady()) {
                    $this->recordSkippedRun($schedule, $server);

                    return;
                }

                if ($schedule->site) {
                    $sqliteBackup->trigger($schedule->site, $schedule->storageProvider, 'scheduled');
                } else {
                    $databaseBackup->trigger($schedule->serverDatabase, $schedule->storageProvider, 'scheduled');
                }
            });
    }

    /**
     * A scheduled run that couldn't start because the server was offline or
     * unreachable. It goes in the backups list as failed, and the owner gets
     * the usual email, so a missed backup never passes unnoticed.
     */
    private function recordSkippedRun(BackupSchedule $schedule, Server $server): void
    {
        $backup = ($schedule->site?->backups() ?? $schedule->serverDatabase->backups())->create([
            'storage_provider_id' => $schedule->storage_provider_id,
            'status' => BackupStatus::Pending,
            'triggered_by' => 'scheduled',
        ]);

        $backup->markAsFailed(new BackupFailedException(
            "The server \"{$server->name}\" wasn't online and reachable when this backup was due, so it didn't run. The next one runs on schedule.",
        ));

        ($server->team?->owner ?? $server->user)?->notify(new DatabaseBackupFailed($backup));
    }
}
