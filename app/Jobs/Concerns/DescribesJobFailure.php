<?php

namespace App\Jobs\Concerns;

use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Words for why a job failed, fit to show the user. A job that ran out of
 * time is stopped by the queue without reaching its own catch block, and
 * the queue's message for that ("App\Jobs\X has timed out.") means nothing
 * to the user, so it is said plainly instead.
 */
trait DescribesJobFailure
{
    private function failureReason(Throwable $exception): string
    {
        if (! $exception instanceof TimeoutExceededException) {
            return $exception->getMessage();
        }

        $seconds = (int) ($this->timeout ?? 0);

        return match (true) {
            $seconds >= 120 => 'This took longer than '.intdiv($seconds, 60).' minutes, so it was stopped. Try again.',
            $seconds > 0 => "This took longer than {$seconds} seconds, so it was stopped. Try again.",
            default => 'This took too long, so it was stopped. Try again.',
        };
    }
}
