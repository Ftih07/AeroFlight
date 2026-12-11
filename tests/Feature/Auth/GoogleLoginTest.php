<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

function fakeGoogleUser(string $email = 'penumpang@example.test'): void
{
    $googleUser = (new SocialiteUser)->map([
        'id' => 'google-123',
        'name' => 'Penumpang Contoh',
        'email' => $email,
    ])->setToken('fake-token');

    Socialite::shouldReceive('driver->user')->andReturn($googleUser);
}

test('google login redirects to the home page instead of the empty dashboard', function () {
    fakeGoogleUser();

    $response = $this->get('/auth/google/callback');

    $response->assertRedirect('/');
    $this->assertAuthenticated();
    expect(User::where('email', 'penumpang@example.test')->value('role'))->toBe('customer');
});

test('google login returns the user to the page they were on before logging in', function () {
    fakeGoogleUser();

    $response = $this->withSession(['url.intended' => url('/my-bookings')])
        ->get('/auth/google/callback');

    $response->assertRedirect('/my-bookings');
});

test('google login with two factor enabled still goes to the challenge page', function () {
    User::factory()->create([
        'email' => 'penumpang@example.test',
        'two_factor_secret' => encrypt('secret'),
    ]);
    fakeGoogleUser();

    $response = $this->get('/auth/google/callback');

    $response->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});
