<?php

namespace App\Jobs;

use App\Events\ServerConnectionTested;
use App\Jobs\Concerns\DescribesJobFailure;
use App\Models\Server;
use App\Services\Ssh\SshService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class TestServerConnectionJob implements ShouldQueue
{
    use DescribesJobFailure, Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public Server $server,
    ) {}

    public function handle(SshService $sshService): void
    {
        try {
            $connection = $sshService->connectAsRoot($this->server);
            $connection->disconnect();

            event(new ServerConnectionTested(
                server: $this->server,
                successful: true,
                message: 'Connected successfully.',
            ));
        } catch (\Throwable $e) {
            event(new ServerConnectionTested(
                server: $this->server,
                successful: false,
                message: $e->getMessage(),
            ));
        }
    }

    /**
     * After the last try, including one the queue stopped for taking too
     * long, which never reaches the catch above. Without this it would stay
     * busy for good.
     */
    public function failed(\Throwable $exception): void
    {
        event(new ServerConnectionTested(
            server: $this->server,
            successful: false,
            message: $this->failureReason($exception),
        ));
    }
}
