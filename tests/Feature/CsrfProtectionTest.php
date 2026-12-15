<?php

use App\Models\User;

/**
 * Laravel skips the CSRF check while the environment is "testing", so these tests switch the
 * environment to "local" to make the check run for real.
 */
beforeEach(function () {
    $this->app['env'] = 'local';
});

test('a form post without a CSRF token is rejected', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertStatus(419);

    $this->assertGuest();
});

test('a signed in user cannot post without a CSRF token', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/logout')->assertStatus(419);

    $this->assertAuthenticatedAs($user);
});

test('a form post with a valid CSRF token is accepted', function () {
    $user = User::factory()->create();

    $this->withSession(['_token' => 'valid-token'])
        ->post('/login', ['_token' => 'valid-token', 'email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

test('Chapa can call the webhook and the callback without a CSRF token', function () {
    $this->postJson('/chapa/webhook', ['webhook_type' => 'payout'])->assertOk();
    $this->postJson('/chapa/callback', [])->assertOk();
});

test('only the Chapa server calls are exempt, other public forms still need a CSRF token', function () {
    $this->post('/register', [])->assertStatus(419);
    $this->post('/forgot-password', ['email' => 'guest@example.com'])->assertStatus(419);
});
