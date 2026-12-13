<?php

namespace App\Jobs;

use App\Actions\ServerPhp\InstallPhpVersion;
use App\Enums\ServiceStatus;
use App\Events\ServerPhpUpdated;
use App\Jobs\Concerns\DescribesJobFailure;
use App\Models\Service;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class InstallPhpVersionJob implements ShouldQueue
{
    use DescribesJobFailure, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 900;

    public function __construct(
        public Service $service
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(InstallPhpVersion $action): void
    {
        $server = $this->service->server;
        $version = $this->service->version;

        if ($version === null || $version === '') {
            Log::error('InstallPhpVersionJob: service has no version', ['service_id' => $this->service->id]);
            $this->service->update([
                'status' => ServiceStatus::Failed,
                'type_data' => [...($this->service->type_data ?? []), 'install_error' => 'No PHP version was chosen to install.'],
            ]);
            broadcast(new ServerPhpUpdated($server));

            return;
        }

        $this->service->update(['status' => ServiceStatus::Installing]);
        broadcast(new ServerPhpUpdated($server));

        try {
            $action->execute($server, $version);
            $this->service->update([
                'installed_version' => $version,
                'unit' => "php{$version}-fpm",
                'status' => ServiceStatus::Active,
                'type_data' => [...($this->service->type_data ?? []), 'install_error' => null],
            ]);
        } catch (\Throwable $e) {
            Log::error('InstallPhpVersionJob failed', [
                'service_id' => $this->service->id,
                'message' => $e->getMessage(),
            ]);
            $this->service->update([
                'status' => ServiceStatus::Failed,
                'type_data' => [...($this->service->type_data ?? []), 'install_error' => $server->redactSecrets($e->getMessage())],
            ]);
            throw $e;
        } finally {
            broadcast(new ServerPhpUpdated($server));
        }
    }

    /**
     * After the last try, including one the queue stopped for taking too
     * long, which never reaches the catch above. Without this it would stay
     * busy for good.
     */
    public function failed(\Throwable $exception): void
    {
        $server = $this->service->server;

        $this->service->update([
            'status' => ServiceStatus::Failed,
            'type_data' => [...($this->service->type_data ?? []), 'install_error' => $server->redactSecrets($this->failureReason($exception))],
        ]);
        broadcast(new ServerPhpUpdated($server));
    }
}
