<?php

namespace App\Actions\Sites;

use App\Enums\DeploymentStatus;
use App\Enums\SiteStatus;
use App\Events\DeploymentStatusChanged;
use App\Exceptions\DeploymentBlockedException;
use App\Jobs\DeploySiteJob;
use App\Models\Deployment;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\QueryException;

class TriggerDeploymentAction
{
    private const IN_PROGRESS_MESSAGE = 'A deployment is already in progress for this site.';

    /**
     * Trigger a new deployment for the given site. A webhook passes the
     * commit it was told about, so the deployment shows it straight away.
     *
     * @param  array{hash: string, message: string, author: ?string}|null  $commit
     *
     * @throws DeploymentBlockedException when a deployment is already in progress.
     */
    public function execute(Site $site, string $triggeredBy = 'manual', ?User $user = null, ?array $commit = null): Deployment
    {
        if ($site->status === SiteStatus::Isolating) {
            throw new DeploymentBlockedException('This site is being moved to its own user. Deploy again once that finishes.');
        }

        $inProgress = $site->deployments()
            ->whereIn('status', [DeploymentStatus::Pending, DeploymentStatus::Running])
            ->exists();

        if ($inProgress) {
            throw new DeploymentBlockedException(self::IN_PROGRESS_MESSAGE);
        }

        try {
            $deployment = $site->deployments()->create([
                'user_id' => $user?->id,
                'status' => DeploymentStatus::Pending,
                'triggered_by' => $triggeredBy,
                ...($commit ? Deployment::commitAttributes($commit) : []),
            ]);
        } catch (QueryException $e) {
            // A concurrent request won the race between the check above and this
            // INSERT; the deployments_active_unique index rejected the duplicate.
            if ($this->isUniqueViolation($e)) {
                throw new DeploymentBlockedException(self::IN_PROGRESS_MESSAGE);
            }

            throw $e;
        }

        // This deployment builds the branch's latest commit, so a push that
        // was waiting for a turn is included.
        $site->update(['deployment_started_at' => now(), 'push_waiting_at' => null]);

        // A deployment that never reaches the queue would stay pending and
        // block every later deploy with "already in progress".
        try {
            DeploySiteJob::dispatch($deployment)->onQueue('deploy');
        } catch (\Throwable $e) {
            if ($deployment->fresh()?->status === DeploymentStatus::Pending) {
                $deployment->delete();
            }

            throw $e;
        }

        return $deployment;
    }

    /**
     * Remember a push that came in while a deployment was running, so it
     * deploys once that one ends. Several pushes in that time lead to one
     * deploy, of the newest commit. Returns false when nothing is running,
     * meaning the push was blocked for another reason.
     */
    public function deployAfterCurrent(Site $site): bool
    {
        $running = $this->activeDeployment($site);

        if ($running === null) {
            return false;
        }

        $site->update(['push_waiting_at' => now()]);
        broadcast(new DeploymentStatusChanged($running, 'push_waiting'));

        // The running deployment may have ended between the check and the
        // update, too early to see the push waiting, so check once more.
        if ($this->activeDeployment($site) === null) {
            try {
                $this->startWaitingPush($site);
            } catch (DeploymentBlockedException) {
                // Another deployment just started, and it builds the latest commit.
            }
        }

        return true;
    }

    /**
     * Start the deploy for a push that came in during the last deployment,
     * if there was one and deploy-on-push is still on. Only one caller can
     * take the waiting push, so it deploys once.
     *
     * @throws DeploymentBlockedException
     */
    public function startWaitingPush(Site $site): ?Deployment
    {
        $taken = Site::query()
            ->whereKey($site->id)
            ->whereNotNull('push_waiting_at')
            ->update(['push_waiting_at' => null]) === 1;

        $site->refresh();

        if (! $taken || ! $site->auto_deploy) {
            return null;
        }

        return $this->execute($site, 'webhook');
    }

    private function activeDeployment(Site $site): ?Deployment
    {
        return $site->deployments()
            ->whereIn('status', [DeploymentStatus::Pending, DeploymentStatus::Running])
            ->first();
    }

    /**
     * Whether the query failure is a unique-constraint violation.
     * 23505 = PostgreSQL unique_violation; 23000 = SQLite integrity constraint.
     */
    private function isUniqueViolation(QueryException $e): bool
    {
        return in_array((string) $e->getCode(), ['23505', '23000'], true);
    }
}
