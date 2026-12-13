<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;
use Throwable;

/**
 * For a model whose status enum has a Failed case and that has an
 * `error_message` column and a `server` relation: keeps why the last change
 * failed, and forgets it as soon as the status moves on from Failed.
 */
trait RecordsFailureReason
{
    public static function bootRecordsFailureReason(): void
    {
        static::saving(function (self $model): void {
            if ($model->isDirty('status') && $model->status?->value !== 'failed' && ! $model->isDirty('error_message')) {
                $model->error_message = null;
            }
        });
    }

    /**
     * Mark it failed with the reason, server passwords taken out.
     */
    public function recordFailure(Throwable|string $reason): void
    {
        $reason = $reason instanceof Throwable ? $reason->getMessage() : $reason;
        $message = $this->server?->redactSecrets($reason) ?? $reason;

        $this->update([
            'status' => $this->status::Failed,
            'error_message' => Str::limit($message, 2000),
        ]);
    }
}
