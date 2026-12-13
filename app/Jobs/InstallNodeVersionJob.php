<?php

namespace App\Jobs;

use App\Actions\ServerRuntime\InstallNodeVersion;
use App\Enums\NodeVersion;
use App\Enums\ServiceStatus;
use App\Events\ServerRuntimeUpdated;
use App\Jobs\Concerns\DescribesJobFailure;
use App\Models\Server;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class InstallNodeVersionJob implements ShouldQueue
{
    use DescribesJobFailure, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 900;

    public function __construct(
        public Server $server,
        public NodeVersion $version,
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(InstallNodeVersion $action): void
    {
        $this->server->update(['node_status' => ServiceStatus::Installing]);
        broadcast(new ServerRuntimeUpdated($this->server));

        try {
            $action->execute($this->server, $this->version);
            $this->server->update([
                'node_version' => $this->version,
                'node_status' => ServiceStatus::Active,
                'meta' => [...($this->server->meta ?? []), 'node_install_error' => null],
            ]);
        } catch (\Throwable $e) {
            Log::error('InstallNodeVersionJob failed', [
                'server_id' => $this->server->id,
                'version' => $this->version->value,
                'message' => $e->getMessage(),
            ]);
            $this->server->update([
                'node_status' => ServiceStatus::Failed,
                'meta' => [...($this->server->meta ?? []), 'node_install_error' => $this->server->redactSecrets($e->getMessage())],
            ]);
            throw $e;
        } finally {
            broadcast(new ServerRuntimeUpdated($this->server));
        }
    }

    /**
     * After the last try, including one the queue stopped for taking too
     * long, which never reaches the catch above. Without this it would stay
     * busy for good.
     */
    public function failed(\Throwable $exception): void
    {
        $this->server->update([
            'node_status' => ServiceStatus::Failed,
            'meta' => [...($this->server->meta ?? []), 'node_install_error' => $this->server->redactSecrets($this->failureReason($exception))],
        ]);
        broadcast(new ServerRuntimeUpdated($this->server));
    }
}
