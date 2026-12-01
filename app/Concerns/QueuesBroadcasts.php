<?php

namespace App\Concerns;

/**
 * Routes a queued broadcast event onto the dedicated `broadcasts` queue, so a
 * Reverb outage only fails the broadcast job — never the provisioning, deploy
 * or delete flow that fired the event — and UI updates never wait behind
 * long-running jobs on the other queues.
 */
trait QueuesBroadcasts
{
    /**
     * Seconds the queued broadcast may run. The `broadcasts` queue shares
     * workers whose own timeout fits ssh jobs (660s), so this keeps a hung
     * Reverb call from holding one of them for that long.
     */
    public int $timeout = 30;

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }
}
