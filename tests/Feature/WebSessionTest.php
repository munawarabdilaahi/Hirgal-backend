<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\Security\TwoFactorAuthenticationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WebSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_inertia_login_page(): void
    {
        $this->withoutVite();

        $this->get(route('dashboard'))->assertRedirectToRoute('login');
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->component('Login', false));
    }

    public function test_login_persists_across_dashboard_requests_and_logout_ends_the_session(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();

        $login = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirectToRoute('dashboard');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $sessionCookie = $login->getCookie(config('session.cookie'));

        Auth::forgetGuards();
        $this->withCookie($sessionCookie->getName(), $sessionCookie->getValue())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard', false)
                ->where('user.id', $user->id)
                ->where('user.email', $user->email)
                ->missing('user.password'));

        $this->post(route('logout'))->assertRedirectToRoute('login');
        Auth::forgetGuards();
        $this->get(route('dashboard'))->assertRedirectToRoute('login');
    }

    public function test_invalid_credentials_return_a_browser_validation_error(): void
    {
        $user = User::factory()->create();

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertRedirectToRoute('login')->assertSessionHasErrors(['email' => 'Invalid credentials.']);

        $this->assertGuest('web');
    }

    public function test_two_factor_challenge_redirects_to_dedicated_challenge_page(): void
    {
        $this->withoutVite();
        $user = User::factory()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirectToRoute('two-factor.challenge');

        $this->assertGuest('web');
        $this->assertNotNull(session('login.2fa'));

        $this->get(route('two-factor.challenge'))->assertInertia(fn (Assert $page) => $page->component('TwoFactorChallenge', false));
    }

    public function test_two_factor_code_completes_a_browser_session_login(): void
    {
        $this->withoutVite();
        $secret = 'JBSWY3DPEHPK3PXP';
        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirectToRoute('two-factor.challenge');

        $this->assertGuest('web');

        $code = app(TwoFactorAuthenticationService::class)->currentCode($secret);
        $challengeToken = session('login.2fa.challenge_token');

        $response = $this->from(route('two-factor.challenge'))
            ->withHeaders(['X-Inertia' => 'true'])
            ->post(route('two-factor.verify'), [
                'challenge_token' => $challengeToken,
                'code' => $code,
            ]);

        $response->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNull(session('login.2fa'));
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_two_factor_recovery_code_completes_a_browser_session_login(): void
    {
        $this->withoutVite();
        $twoFactor = app(TwoFactorAuthenticationService::class);
        $secret = 'JBSWY3DPEHPK3PXP';
        $recoveryCodes = ['ABCD-1234', 'EFGH-5678'];

        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $twoFactor->hashRecoveryCodes($recoveryCodes),
        ]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirectToRoute('two-factor.challenge');

        $this->assertGuest('web');
        $challengeToken = session('login.2fa.challenge_token');

        $response = $this->from(route('two-factor.challenge'))
            ->withHeaders(['X-Inertia' => 'true'])
            ->post(route('two-factor.verify'), [
                'challenge_token' => $challengeToken,
                'recovery_code' => 'ABCD-1234',
            ]);

        $response->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNull(session('login.2fa'));
        $this->assertCount(1, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_invalid_two_factor_code_redirects_back_with_validation_errors(): void
    {
        $this->withoutVite();
        $secret = 'JBSWY3DPEHPK3PXP';
        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirectToRoute('two-factor.challenge');

        $challengeToken = session('login.2fa.challenge_token');

        $response = $this->from(route('two-factor.challenge'))
            ->withHeaders(['X-Inertia' => 'true'])
            ->post(route('two-factor.verify'), [
                'challenge_token' => $challengeToken,
                'code' => '000000',
            ]);

        $response->assertRedirectToRoute('two-factor.challenge')
            ->assertSessionHasErrors(['code' => 'The authentication code is invalid or has expired.']);
        $this->assertGuest('web');
    }

    public function test_invalid_recovery_code_redirects_back_with_validation_errors(): void
    {
        $this->withoutVite();
        $secret = 'JBSWY3DPEHPK3PXP';
        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => app(TwoFactorAuthenticationService::class)->hashRecoveryCodes(['ABCD-1234']),
        ]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirectToRoute('two-factor.challenge');

        $challengeToken = session('login.2fa.challenge_token');

        $response = $this->from(route('two-factor.challenge'))
            ->withHeaders(['X-Inertia' => 'true'])
            ->post(route('two-factor.verify'), [
                'challenge_token' => $challengeToken,
                'recovery_code' => 'WRONG-CODE',
            ]);

        $response->assertRedirectToRoute('two-factor.challenge')
            ->assertSessionHasErrors(['recovery_code' => 'The authentication code is invalid or has expired.']);
        $this->assertGuest('web');
    }

    public function test_missing_challenge_token_redirects_to_login_with_message(): void
    {
        $this->post(route('two-factor.verify'), [
            'code' => '123456',
        ])->assertRedirectToRoute('login')->assertSessionHas('sessionMessage');
    }

    public function test_two_factor_challenge_without_pending_session_redirects_to_login(): void
    {
        $this->get(route('two-factor.challenge'))->assertRedirectToRoute('login');
    }

    public function test_two_factor_challenge_cancel_clears_session_and_redirects_to_login(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirectToRoute('two-factor.challenge');

        $this->assertNotNull(session('login.2fa'));

        $this->post(route('two-factor.cancel'))->assertRedirectToRoute('login');
        $this->assertNull(session('login.2fa'));
    }

    public function test_a_disabled_account_cannot_start_a_session(): void
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Suspended]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirectToRoute('login')->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_an_account_disabled_after_login_loses_dashboard_access(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $user->update(['account_status' => AccountStatus::Suspended]);

        $this->get(route('dashboard'))->assertRedirectToRoute('login')->assertSessionHas('sessionMessage');

        $this->assertGuest('web');
    }
}
