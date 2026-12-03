<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('password reset requests use the same confirmation for registered and unregistered addresses', function () {
    Notification::fake();
    $user = User::factory()->create();
    $confirmation = 'If an account matches that email, we’ll send a password reset link.';

    $this->post('/forgot-password', ['email' => 'unknown@example.test'])
        ->assertSessionHasNoErrors()->assertSessionHas('status', $confirmation);
    Notification::assertNothingSent();
    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHasNoErrors()->assertSessionHas('status', $confirmation);
    Notification::assertSentTo($user, ResetPassword::class);
});

test('password reset links have a request limit', function () {
    Notification::fake();

    for ($request = 0; $request < 6; $request++) {
        $this->post('/forgot-password', ['email' => 'unknown@example.test'])->assertRedirect();
    }

    $this->post('/forgot-password', ['email' => 'unknown@example.test'])->assertTooManyRequests();
    Notification::assertNothingSent();
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get('/reset-password/'.$notification->token);

        $response->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });
});
