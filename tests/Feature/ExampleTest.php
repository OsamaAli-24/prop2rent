<?php

use App\Models\User;

it('shows the homepage and account links to guests', function () {
    $this->get('/')
        ->assertOk()
        ->assertSeeText('Prop2Rent')
        ->assertSeeText('A simpler billing cycle')
        ->assertSeeText('Back to top')
        ->assertSee('href="#top"', false)
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('href="'.route('register').'"', false);
});

it('links signed-in users to their dashboard from the homepage', function () {
    $this->actingAs(User::factory()->make())
        ->get('/')
        ->assertOk()
        ->assertSee('href="'.route('dashboard').'"', false)
        ->assertDontSee('href="'.route('register').'"', false);
});
