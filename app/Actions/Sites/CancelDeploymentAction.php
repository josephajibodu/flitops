<?php

namespace App\Actions\Sites;

use App\Enums\DeploymentStatus;
use App\Exceptions\DeploymentBlockedException;
use App\Models\Deployment;

class CancelDeploymentAction
{
    /**
     * Cancel a pending deployment.
     *
     * @throws DeploymentBlockedException if the deployment is already running or not cancellable.
     */
    public function execute(Deployment $deployment): void
    {
        if ($deployment->status === DeploymentStatus::Running) {
            throw new DeploymentBlockedException('A deployment that is already running cannot be cancelled.');
        }

        if ($deployment->status !== DeploymentStatus::Pending) {
            throw new DeploymentBlockedException('Only pending deployments can be cancelled.');
        }

        $deployment->update(['status' => DeploymentStatus::Cancelled]);
    }
}
