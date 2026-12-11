<?php

namespace App\Services\Webhook;

use App\Contracts\Webhook\DeploymentWebhookHandler;
use Illuminate\Http\Request;

class GithubDeploymentWebhookHandler implements DeploymentWebhookHandler
{
    /**
     * GitHub also sends other events, such as the ping when a webhook is created.
     */
    public function isPush(Request $request): bool
    {
        return $request->header('X-GitHub-Event') === 'push';
    }

    /**
     * GitHub sends an HMAC-SHA256 signature of the raw body in X-Hub-Signature-256.
     */
    public function verifySignature(Request $request, string $secret): bool
    {
        $header = $request->header('X-Hub-Signature-256');

        if (! $header) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $header);
    }

    /**
     * GitHub push payloads include a `ref` field in the format `refs/heads/{branch}`.
     */
    public function parseBranch(Request $request): ?string
    {
        return $this->parseRef($request->json('ref'));
    }

    /**
     * GitHub push payloads describe the branch's new tip in `head_commit`.
     */
    public function parseCommit(Request $request): ?array
    {
        $hash = $request->json('head_commit.id');

        if (! is_string($hash) || $hash === '') {
            return null;
        }

        return [
            'hash' => $hash,
            'message' => (string) $request->json('head_commit.message', ''),
            'author' => $request->json('head_commit.author.name'),
        ];
    }

    private function parseRef(mixed $ref): ?string
    {
        if (! is_string($ref)) {
            return null;
        }

        return str_starts_with($ref, 'refs/heads/')
            ? substr($ref, strlen('refs/heads/'))
            : $ref;
    }
}
