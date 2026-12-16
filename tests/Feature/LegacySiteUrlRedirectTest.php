<?php

use App\Models\Server;
use App\Models\Site;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->forUser($this->user)->create();
    $this->server = Server::factory()->forTeam($this->team)->create();
    $this->site = Site::factory()->forServer($this->server)->create();
});

it('sends an old /sites/ app page link to its /apps/ address', function () {
    $this->actingAs($this->user)
        ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$this->site->id}/domains?tab=ssl")
        ->assertStatus(301)
        ->assertRedirect(route('servers.sites.domains.index', [$this->team, $this->server, $this->site]).'?tab=ssl');
});

it('sends the old apps list link to its /apps address', function () {
    $this->actingAs($this->user)
        ->get("/{$this->team->slug}/servers/{$this->server->id}/sites")
        ->assertStatus(301)
        ->assertRedirect(route('servers.sites.index', [$this->team, $this->server]));
});

it('sends the old team /sites link to the servers page', function () {
    $this->actingAs($this->user)
        ->get("/{$this->team->slug}/sites")
        ->assertStatus(301)
        ->assertRedirect(route('servers.index', $this->team));
});

it('does not redirect someone outside the team', function () {
    $this->actingAs(User::factory()->create())
        ->get("/{$this->team->slug}/servers/{$this->server->id}/sites/{$this->site->id}")
        ->assertForbidden();
});
