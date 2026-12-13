<?php

namespace App\Jobs;

use App\Actions\ServerConnections\RevokeServerConnection;
use App\Enums\ServerConnectionStatus;
use App\Events\ServerConnectionsUpdated;
use App\Jobs\Concerns\DescribesJobFailure;
use App\Models\ServerConnection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RevokeServerConnectionJob implements ShouldQueue
{
    use DescribesJobFailure, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public ServerConnection $serverConnection,
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(RevokeServerConnection $action): void
    {
        $host = $this->serverConnection->host;

        try {
            $action->execute($this->serverConnection);
        } catch (\Throwable $e) {
            Log::error('RevokeServerConnectionJob failed', [
                'server_connection_id' => $this->serverConnection->id,
                'message' => $e->getMessage(),
            ]);
            $this->serverConnection->update([
                'status' => ServerConnectionStatus::Failed,
                'error_message' => $host->redactSecrets($e->getMessage()),
            ]);
            throw $e;
        } finally {
            event(new ServerConnectionsUpdated($host));
        }
    }

    /**
     * After the last try, including one the queue stopped for taking too
     * long, which never reaches the catch above. Without this it would stay
     * busy for good.
     */
    public function failed(\Throwable $exception): void
    {
        $host = $this->serverConnection->host;

        $this->serverConnection->update([
            'status' => ServerConnectionStatus::Failed,
            'error_message' => $host->redactSecrets($this->failureReason($exception)),
        ]);
        event(new ServerConnectionsUpdated($host));
    }
}
