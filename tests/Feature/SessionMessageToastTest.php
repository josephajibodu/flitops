<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Route::middleware('web')->group(function () {
        Route::get('/_toasts/page', fn () => Inertia::render('error-page', ['status' => 200, 'message' => '']));
        Route::post('/_toasts/error', fn () => back()->with('error', 'The server is not ready yet.'));
        Route::post('/_toasts/success', fn () => back()->with('success', 'Backup started.'));
        Route::post('/_toasts/both', fn () => back()->with('success', 'Saved.')->with('error', 'But the sync failed.'));
    });
});

it('shows a controller\'s error or success message as a toast on the next page', function (string $route, array $toast) {
    $this->from('/_toasts/page')->followingRedirects()->post($route)
        ->assertInertia(fn (AssertableInertia $page) => $page->hasFlash('toast', $toast));
})->with([
    'error' => ['/_toasts/error', ['type' => 'error', 'message' => 'The server is not ready yet.']],
    'success' => ['/_toasts/success', ['type' => 'success', 'message' => 'Backup started.']],
    'error wins over success' => ['/_toasts/both', ['type' => 'error', 'message' => 'But the sync failed.']],
]);

it('shows the toast only once', function () {
    $this->from('/_toasts/page')->followingRedirects()->post('/_toasts/error');

    $this->get('/_toasts/page')
        ->assertInertia(fn (AssertableInertia $page) => $page->missingFlash('toast'));
});
