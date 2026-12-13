<?php

use App\Actions\Sites\TriggerDeploymentAction;
use App\Enums\DeploymentStatus;
use App\Enums\RepositoryProvider;
use App\Enums\SiteStatus;
use App\Jobs\DeploySiteJob;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\Site;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    $this->user = User::factory()->create();
    $this->team = Team::factory()->forUser($this->user)->create();
    $this->user->switchTeam($this->team);
    $this->server = Server::factory()->forTeam($this->team)->create();
});

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function makeSite(array $attributes = []): Site
{
    return Site::factory()
        ->forServer(test()->server)
        ->create(array_merge([
            'auto_deploy' => true,
            'branch' => 'main',
            'webhook_secret' => 'test-secret-32-chars-long-12345x',
            'repository' => 'acme/app',
            'repository_provider' => RepositoryProvider::Github,
        ], $attributes));
}

function githubPayload(string $branch = 'main'): array
{
    return ['ref' => "refs/heads/{$branch}"];
}

function githubHeaders(string $body, string $secret): array
{
    return [
        'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, $secret),
        'X-GitHub-Event' => 'push',
        'Content-Type' => 'application/json',
    ];
}

function bitbucketPayload(string $branch): array
{
    return ['push' => ['changes' => [['new' => ['type' => 'branch', 'name' => $branch]]]]];
}

function bitbucketHeaders(array $payload, string $secret): array
{
    return [
        'X-Event-Key' => 'repo:push',
        'X-Hub-Signature' => 'sha256='.hash_hmac('sha256', json_encode($payload), $secret),
    ];
}

// ---------------------------------------------------------------------------
// 404 — unknown secret
// ---------------------------------------------------------------------------

it('returns 404 for an unknown secret', function () {
    $this->postJson('/webhook/unknown-secret')->assertNotFound();
});

it('limits how often the webhook can be called to stop secret guessing', function () {
    foreach (range(1, 60) as $attempt) {
        $this->postJson('/webhook/guess-'.$attempt)->assertNotFound();
    }

    $this->postJson('/webhook/guess-61')->assertTooManyRequests();
});

it('refuses two sites with the same webhook secret', function () {
    makeSite();

    expect(fn () => Site::factory()->forServer($this->server)->create([
        'webhook_secret' => 'test-secret-32-chars-long-12345x',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

// ---------------------------------------------------------------------------
// auto_deploy disabled
// ---------------------------------------------------------------------------

it('skips deployment when auto_deploy is disabled', function () {
    $site = makeSite(['auto_deploy' => false]);

    $body = json_encode(githubPayload());
    $response = $this->postJson('/webhook/'.$site->webhook_secret, githubPayload(), githubHeaders($body, $site->webhook_secret));

    $response->assertOk()->assertJson(['message' => 'Auto-deploy is disabled for this site.']);
    expect(Deployment::count())->toBe(0);
});

// ---------------------------------------------------------------------------
// GitHub — happy path
// ---------------------------------------------------------------------------

it('triggers a deployment for a valid github push to the correct branch', function () {
    $site = makeSite(['repository_provider' => RepositoryProvider::Github]);

    $payload = githubPayload('main');
    $body = json_encode($payload);
    $response = $this->postJson('/webhook/'.$site->webhook_secret, $payload, githubHeaders($body, $site->webhook_secret));

    $response->assertOk()->assertJson(['message' => 'Deployment triggered.']);
    expect(Deployment::where('site_id', $site->id)->count())->toBe(1);
    expect(Deployment::first()->triggered_by)->toBe('webhook');
    Queue::assertPushed(DeploySiteJob::class);
});

// ---------------------------------------------------------------------------
// GitHub — signature validation
// ---------------------------------------------------------------------------

it('rejects a github push with an invalid signature', function () {
    $site = makeSite(['repository_provider' => RepositoryProvider::Github]);

    $payload = githubPayload();
    $this->postJson('/webhook/'.$site->webhook_secret, $payload, [
        'X-Hub-Signature-256' => 'sha256=invalidsignature',
        'Content-Type' => 'application/json',
    ])->assertForbidden();

    expect(Deployment::count())->toBe(0);
});

it('rejects a github push with no signature header', function () {
    $site = makeSite(['repository_provider' => RepositoryProvider::Github]);

    $this->postJson('/webhook/'.$site->webhook_secret, githubPayload())
        ->assertForbidden();

    expect(Deployment::count())->toBe(0);
});

// ---------------------------------------------------------------------------
// GitHub — branch mismatch
// ---------------------------------------------------------------------------

it('skips deployment when pushed branch does not match the site branch', function () {
    $site = makeSite([
        'branch' => 'main',
        'repository_provider' => RepositoryProvider::Github,
    ]);

    $payload = githubPayload('develop');
    $body = json_encode($payload);
    $response = $this->postJson('/webhook/'.$site->webhook_secret, $payload, githubHeaders($body, $site->webhook_secret));

    $response->assertOk()->assertJson(['message' => 'Branch does not match. Deployment skipped.']);
    expect(Deployment::count())->toBe(0);
});

// ---------------------------------------------------------------------------
// GitLab — happy path & signature
// ---------------------------------------------------------------------------

it('triggers a deployment for a valid gitlab push', function () {
    $secret = Str::random(32);
    $site = makeSite([
        'webhook_secret' => $secret,
        'repository_provider' => RepositoryProvider::Gitlab,
    ]);

    $payload = githubPayload('main'); // GitLab uses the same ref format
    $this->postJson('/webhook/'.$secret, $payload, [
        'X-Gitlab-Token' => $secret,
        'X-Gitlab-Event' => 'Push Hook',
        'Content-Type' => 'application/json',
    ])->assertOk()->assertJson(['message' => 'Deployment triggered.']);

    expect(Deployment::count())->toBe(1);
    Queue::assertPushed(DeploySiteJob::class);
});

it('rejects a gitlab push with an invalid token', function () {
    $site = makeSite(['repository_provider' => RepositoryProvider::Gitlab]);

    $this->postJson('/webhook/'.$site->webhook_secret, githubPayload(), [
        'X-Gitlab-Token' => 'wrong-token',
        'Content-Type' => 'application/json',
    ])->assertForbidden();

    expect(Deployment::count())->toBe(0);
});

// ---------------------------------------------------------------------------
// Bitbucket — no signature required
// ---------------------------------------------------------------------------

it('triggers a deployment for a valid bitbucket push', function () {
    $site = makeSite(['repository_provider' => RepositoryProvider::Bitbucket]);

    $payload = bitbucketPayload('main');
    $this->postJson('/webhook/'.$site->webhook_secret, $payload, bitbucketHeaders($payload, $site->webhook_secret))
        ->assertOk()->assertJson(['message' => 'Deployment triggered.']);

    expect(Deployment::count())->toBe(1);
    Queue::assertPushed(DeploySiteJob::class);
});

it('skips deployment for a bitbucket push to a different branch', function () {
    $site = makeSite([
        'branch' => 'main',
        'repository_provider' => RepositoryProvider::Bitbucket,
    ]);

    $payload = bitbucketPayload('feature-x');
    $this->postJson('/webhook/'.$site->webhook_secret, $payload, bitbucketHeaders($payload, $site->webhook_secret))
        ->assertOk()->assertJson(['message' => 'Branch does not match. Deployment skipped.']);

    expect(Deployment::count())->toBe(0);
});

// ---------------------------------------------------------------------------
// Custom / no provider — no signature required
// ---------------------------------------------------------------------------

it('triggers a deployment for a custom provider with no signature check', function () {
    $site = makeSite(['repository_provider' => RepositoryProvider::Custom]);

    $this->postJson('/webhook/'.$site->webhook_secret, [])
        ->assertOk()->assertJson(['message' => 'Deployment triggered.']);

    expect(Deployment::count())->toBe(1);
    Queue::assertPushed(DeploySiteJob::class);
});

// ---------------------------------------------------------------------------
// Concurrent deployments
// ---------------------------------------------------------------------------

it('returns a message when a deployment is already in progress', function () {
    $site = makeSite(['repository_provider' => RepositoryProvider::Github]);

    // Create an in-progress deployment
    $site->deployments()->create([
        'status' => DeploymentStatus::Running,
        'triggered_by' => 'manual',
    ]);

    $payload = githubPayload('main');
    $body = json_encode($payload);
    $response = $this->postJson('/webhook/'.$site->webhook_secret, $payload, githubHeaders($body, $site->webhook_secret));

    $response->assertOk()->assertJson(['message' => 'A deployment is in progress. This push will deploy once it finishes.']);
    expect(Deployment::count())->toBe(1) // No new deployment yet: it starts once the running one ends.
        ->and($site->fresh()->push_waiting_at)->not->toBeNull();
});

it('does not deploy when github pings a newly added webhook', function () {
    $site = makeSite();

    $payload = ['zen' => 'Keep it logically awesome.', 'hook_id' => 1];
    $headers = [...githubHeaders(json_encode($payload), $site->webhook_secret), 'X-GitHub-Event' => 'ping'];

    $this->postJson('/webhook/'.$site->webhook_secret, $payload, $headers)
        ->assertOk()->assertJson(['message' => 'Not a push. Deployment skipped.']);

    expect(Deployment::count())->toBe(0);
});

it('does not deploy for a gitlab event other than a push', function () {
    $site = makeSite(['repository_provider' => RepositoryProvider::Gitlab]);

    $this->postJson('/webhook/'.$site->webhook_secret, githubPayload(), [
        'X-Gitlab-Token' => $site->webhook_secret,
        'X-Gitlab-Event' => 'Tag Push Hook',
    ])->assertOk()->assertJson(['message' => 'Not a push. Deployment skipped.']);

    expect(Deployment::count())->toBe(0);
});

it('rejects a bitbucket push without a valid signature', function (array $headers) {
    $site = makeSite(['repository_provider' => RepositoryProvider::Bitbucket]);

    $this->postJson('/webhook/'.$site->webhook_secret, bitbucketPayload('main'), $headers)
        ->assertForbidden();

    expect(Deployment::count())->toBe(0);
})->with([
    'unsigned' => [['X-Event-Key' => 'repo:push']],
    'wrong secret' => [['X-Event-Key' => 'repo:push', 'X-Hub-Signature' => 'sha256='.hash_hmac('sha256', json_encode(['push' => ['changes' => [['new' => ['type' => 'branch', 'name' => 'main']]]]]), 'wrong')]],
]);

it('does not deploy when a bitbucket push deletes the branch', function () {
    $site = makeSite(['repository_provider' => RepositoryProvider::Bitbucket]);

    $payload = ['push' => ['changes' => [['old' => ['type' => 'branch', 'name' => 'main'], 'new' => null]]]];
    $this->postJson('/webhook/'.$site->webhook_secret, $payload, bitbucketHeaders($payload, $site->webhook_secret))
        ->assertOk()->assertJson(['message' => 'Not a push. Deployment skipped.']);

    expect(Deployment::count())->toBe(0);
});

// ---------------------------------------------------------------------------
// The pushed commit is known before the deploy runs
// ---------------------------------------------------------------------------

it('records the pushed commit on the deployment as soon as the webhook arrives', function (RepositoryProvider $provider, array $payload) {
    $site = makeSite(['repository_provider' => $provider]);
    $signature = 'sha256='.hash_hmac('sha256', json_encode($payload), $site->webhook_secret);

    $headers = match ($provider) {
        RepositoryProvider::Github => ['X-GitHub-Event' => 'push', 'X-Hub-Signature-256' => $signature],
        RepositoryProvider::Gitlab => ['X-Gitlab-Event' => 'Push Hook', 'X-Gitlab-Token' => $site->webhook_secret],
        RepositoryProvider::Bitbucket => ['X-Event-Key' => 'repo:push', 'X-Hub-Signature' => $signature],
    };

    $this->postJson('/webhook/'.$site->webhook_secret, $payload, $headers)
        ->assertOk()->assertJson(['message' => 'Deployment triggered.']);

    expect(Deployment::sole()->only('commit_hash', 'commit_message', 'commit_author'))->toBe([
        'commit_hash' => '9e67887aa1b2c3d4e5f6',
        'commit_message' => 'Merge branch gmail-separate-conversations',
        'commit_author' => 'Jane Developer',
    ]);
})->with([
    'github' => [RepositoryProvider::Github, [
        'ref' => 'refs/heads/main',
        'head_commit' => ['id' => '9e67887aa1b2c3d4e5f6', 'message' => "Merge branch gmail-separate-conversations\n\nLonger description", 'author' => ['name' => 'Jane Developer']],
    ]],
    'gitlab' => [RepositoryProvider::Gitlab, [
        'ref' => 'refs/heads/main',
        'checkout_sha' => '9e67887aa1b2c3d4e5f6',
        'commits' => [
            ['id' => 'older', 'message' => 'Earlier commit', 'author' => ['name' => 'Someone Else']],
            ['id' => '9e67887aa1b2c3d4e5f6', 'message' => "Merge branch gmail-separate-conversations\n", 'author' => ['name' => 'Jane Developer']],
        ],
    ]],
    'bitbucket' => [RepositoryProvider::Bitbucket, [
        'push' => ['changes' => [['new' => ['type' => 'branch', 'name' => 'main', 'target' => [
            'hash' => '9e67887aa1b2c3d4e5f6',
            'message' => "Merge branch gmail-separate-conversations\n",
            'author' => ['raw' => 'Jane Developer <jane@example.com>', 'user' => ['display_name' => 'Jane Developer']],
        ]]]]],
    ]],
]);

it('answers a push with an error, not a skipped message, when the deployment cannot be saved', function () {
    $site = makeSite();
    $this->mock(TriggerDeploymentAction::class)->shouldReceive('execute')->andThrow(new QueryException(
        'pgsql', 'insert into "deployments" ...', [], new PDOException('value too long for type character varying(255)'),
    ));

    $body = json_encode(githubPayload());
    $this->postJson('/webhook/'.$site->webhook_secret, githubPayload(), githubHeaders($body, $site->webhook_secret))
        ->assertServerError();
});

it('does not keep a push waiting when the site is blocked for another reason', function () {
    $site = makeSite(['status' => SiteStatus::Isolating]);

    $body = json_encode(githubPayload());
    $this->postJson('/webhook/'.$site->webhook_secret, githubPayload(), githubHeaders($body, $site->webhook_secret))
        ->assertOk()->assertJson(['message' => 'This site is being moved to its own user. Deploy again once that finishes.']);

    expect($site->fresh()->push_waiting_at)->toBeNull();
});
