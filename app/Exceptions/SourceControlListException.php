<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\Client\Response;

/**
 * A Git provider couldn't list repositories or branches, with the reason in
 * words fit to show the user. Thrown instead of returning an empty list, so
 * a broken connection isn't mistaken for an account with nothing in it.
 */
class SourceControlListException extends Exception
{
    public static function fromResponse(string $providerLabel, Response $response): self
    {
        return new self(in_array($response->status(), [401, 403], true)
            ? "{$providerLabel} refused FlitOps' access. Reconnect the account under Source control, then try again."
            : "{$providerLabel} answered with an error (HTTP {$response->status()}). Try again in a moment.");
    }

    public static function unreachable(string $providerLabel, \Throwable $previous): self
    {
        return new self("Couldn't reach {$providerLabel}. Try again in a moment.", previous: $previous);
    }
}
