<?php

use App\Models\User;

// production runs behind a tls proxy. an http intended url gets blocked as mixed content,
// so the first login click looked like it did nothing.
test('login sends the user back to an https url behind a tls proxy', function () {
    $user = User::factory()->create();

    $this->withHeader('X-Forwarded-Proto', 'https');

    $this->get('/dashboard')->assertRedirect();

    $location = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->headers->get('Location');

    expect($location)->toStartWith('https://')->toEndWith('/dashboard');
    $this->assertAuthenticatedAs($user);
});
