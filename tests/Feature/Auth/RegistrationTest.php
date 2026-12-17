<?php

use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => '4826',
        'password_confirmation' => '4826',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('expenses.index', absolute: false));
});

test('the PIN must be exactly 4 digits', function (string $pin) {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => $pin,
        'password_confirmation' => $pin,
    ])->assertSessionHasErrors('password');

    $this->assertGuest();
})->with(['123', '12345', 'abcd', 'password']);

test('the PIN confirmation must match', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => '4826',
        'password_confirmation' => '4827',
    ])->assertSessionHasErrors('password');
});
