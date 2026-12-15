<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Security\TwoFactorAuthenticationService;
use App\Services\Security\TwoFactorChallengeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TotpVerificationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_secret_and_verify_valid_totp_with_controlled_timestamp(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        $service = app(TwoFactorAuthenticationService::class);

        $secret = $service->generateSecret();
        $this->assertSame(32, strlen($secret));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]+$/', $secret);

        $code = $service->currentCode($secret);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $currentStep = intdiv(now()->getTimestamp(), 30);
        $matchedStep = $service->verifyCode($secret, $code);

        $this->assertSame($currentStep, $matchedStep);
        Carbon::setTestNow();
    }

    public function test_invalid_code_is_rejected(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        $service = app(TwoFactorAuthenticationService::class);
        $secret = $service->generateSecret();

        $matchedStep = $service->verifyCode($secret, '000000');
        $this->assertNull($matchedStep);

        $matchedStepAlpha = $service->verifyCode($secret, 'INVALID');
        $this->assertNull($matchedStepAlpha);

        Carbon::setTestNow();
    }

    public function test_previously_consumed_code_is_rejected_by_replay_protection(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        $service = app(TwoFactorAuthenticationService::class);
        $secret = $service->generateSecret();
        $currentStep = intdiv(now()->getTimestamp(), 30);

        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_step' => $currentStep,
        ]);

        $code = $service->currentCode($secret);
        $verified = $service->confirmCode($user, $secret, $code);

        $this->assertFalse($verified, 'Replay protection must reject an already consumed time step.');
        Carbon::setTestNow();
    }

    public function test_new_time_step_code_is_accepted_after_time_advances(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        $service = app(TwoFactorAuthenticationService::class);
        $secret = $service->generateSecret();
        $initialStep = intdiv(now()->getTimestamp(), 30);

        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_step' => $initialStep,
        ]);

        // Advance time by 30 seconds into the next step
        Carbon::setTestNow(now()->addSeconds(30));
        $nextStep = intdiv(now()->getTimestamp(), 30);
        $this->assertGreaterThan($initialStep, $nextStep);

        $newCode = $service->currentCode($secret);
        $verified = $service->confirmCode($user, $secret, $newCode);

        $this->assertTrue($verified, 'New time-step code must be accepted.');
        $this->assertSame($nextStep, $user->fresh()->two_factor_last_used_step);
        Carbon::setTestNow();
    }

    public function test_qr_provisioning_configuration_matches_backend_verification(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        $service = app(TwoFactorAuthenticationService::class);
        $secret = $service->generateSecret();

        $user = User::factory()->create(['email' => 'provisioning@example.test']);
        $uri = $service->provisioningUri($user, $secret);

        $parsed = parse_url($uri);
        $this->assertSame('otpauth', $parsed['scheme']);
        $this->assertSame('totp', $parsed['host']);
        $this->assertStringContainsString(rawurlencode($user->email), $parsed['path']);

        parse_str($parsed['query'], $query);
        $this->assertSame($secret, $query['secret']);
        $this->assertSame(config('app.name', 'Hirgal'), $query['issuer']);
        $this->assertSame('SHA1', $query['algorithm']);
        $this->assertSame('6', (string) $query['digits']);
        $this->assertSame('30', (string) $query['period']);

        // Verify that a code generated from the parsed configuration verifies against the backend
        $code = $service->currentCode($query['secret']);
        $matchedStep = $service->verifyCode($secret, $code);
        $this->assertNotNull($matchedStep);

        Carbon::setTestNow();
    }

    public function test_secret_encryption_and_decryption_with_real_user_model_and_database(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        $service = app(TwoFactorAuthenticationService::class);
        $secret = $service->generateSecret();

        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        // Verify the raw database storage is encrypted and does not reveal the secret
        $rawSecret = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame($secret, $rawSecret);
        $this->assertStringStartsWith('eyJ', $rawSecret);

        // Verify Eloquent attribute casting decrypts to the exact plaintext Base32 secret
        $freshUser = User::find($user->id);
        $this->assertSame($secret, $freshUser->two_factor_secret);

        $code = $service->currentCode($freshUser->two_factor_secret);
        $this->assertTrue($service->confirmCode($freshUser, $freshUser->two_factor_secret, $code));

        Carbon::setTestNow();
    }

    public function test_full_two_factor_challenge_service_lifecycle(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        $service = app(TwoFactorAuthenticationService::class);
        $challengeService = app(TwoFactorChallengeService::class);

        $secret = $service->generateSecret();
        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $challenge = $challengeService->createChallenge($user);
        $this->assertNotEmpty($challenge['challenge_token']);

        $code = $service->currentCode($secret);
        $result = $challengeService->verifyChallenge($challenge['challenge_token'], $code);

        $this->assertSame($user->id, $result['user']->id);
        $this->assertNotEmpty($result['token']);

        // Second verification with the same consumed challenge token must be rejected
        $this->expectException(ValidationException::class);
        $challengeService->verifyChallenge($challenge['challenge_token'], $code);

        Carbon::setTestNow();
    }

    public function test_safe_diagnostic_logging_evaluates_without_exposing_sensitive_data(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');
        Log::spy();

        $service = app(TwoFactorAuthenticationService::class);
        $secret = $service->generateSecret();
        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $invalidCode = '999888';
        $service->confirmCode($user, $secret, $invalidCode);

        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Two-factor TOTP verification rejected', \Mockery::on(function (array $context) use ($user, $secret, $invalidCode) {
                // Must contain safe operational diagnostic keys
                $hasRequiredKeys = isset(
                    $context['user_id'],
                    $context['has_secret'],
                    $context['secret_length'],
                    $context['server_utc_timestamp'],
                    $context['calculated_current_step'],
                    $context['verification_result'],
                    $context['rejection_reason']
                );

                $matchesUser = ($context['user_id'] === $user->id);
                $isRejected = ($context['verification_result'] === false);

                // STRICT: Must NEVER log raw secret or raw authentication code
                $contextJson = json_encode($context);
                $doesNotLeakSecret = ! str_contains($contextJson, $secret);
                $doesNotLeakCode = ! str_contains($contextJson, $invalidCode);

                return $hasRequiredKeys && $matchesUser && $isRejected && $doesNotLeakSecret && $doesNotLeakCode;
            }));

        Carbon::setTestNow();
    }
}
