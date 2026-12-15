<?php

use App\Models\User;

test('login is limited per IP address even when every email is different', function () {
    foreach (range(1, 20) as $number) {
        $this->post('/login', ['email' => "guest{$number}@example.com", 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
    }

    $this->post('/login', ['email' => 'another@example.com', 'password' => 'wrong-password'])
        ->assertStatus(429);
});

test('login is limited per email even when the attempts come from different IP addresses', function () {
    foreach (range(1, 30) as $number) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$number}"])
            ->post('/login', ['email' => 'victim@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
        ->post('/login', ['email' => 'victim@example.com', 'password' => 'wrong-password'])
        ->assertStatus(429);
});

test('a normal sign in is not blocked by the limits', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

test('registration is limited per IP address', function () {
    foreach (range(1, 10) as $ignored) {
        $this->post('/register', [])->assertSessionHasErrors();
    }

    $this->post('/register', [])->assertStatus(429);
});

test('password reset requests are limited per IP address', function () {
    foreach (range(1, 5) as $ignored) {
        $this->post('/forgot-password', ['email' => 'nobody@example.com']);
    }

    $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertStatus(429);
});

test('password reset requests are limited per email even from different IP addresses', function () {
    foreach (range(1, 10) as $number) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$number}"])
            ->post('/forgot-password', ['email' => 'victim@example.com']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
        ->post('/forgot-password', ['email' => 'victim@example.com'])
        ->assertStatus(429);
});

test('guessing the current password on the confirm screen is limited', function () {
    $user = User::factory()->create();

    foreach (range(1, 6) as $ignored) {
        $this->actingAs($user)
            ->post('/confirm-password', ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');
    }

    $this->actingAs($user)
        ->post('/confirm-password', ['password' => 'wrong-password'])
        ->assertStatus(429);
});

test('guessing the password when deleting the account is limited', function () {
    $user = User::factory()->create();

    foreach (range(1, 6) as $ignored) {
        $this->actingAs($user)
            ->delete('/profile', ['password' => 'wrong-password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');
    }

    $this->actingAs($user)
        ->delete('/profile', ['password' => 'wrong-password'])
        ->assertStatus(429);
});

test('the Chapa webhook is limited per IP address', function () {
    foreach (range(1, 120) as $ignored) {
        $this->postJson('/chapa/webhook', ['webhook_type' => 'payout'])->assertOk();
    }

    $this->postJson('/chapa/webhook', ['webhook_type' => 'payout'])->assertStatus(429);
});

test('the public Chapa return page is limited per IP address', function () {
    foreach (range(1, 30) as $ignored) {
        $this->get('/chapa/return/unknown-reference')->assertNotFound();
    }

    $this->get('/chapa/return/unknown-reference')->assertStatus(429);
});
