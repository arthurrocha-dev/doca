<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityBaselineTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_to_the_panel(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }

    public function test_responses_carry_security_headers(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');

        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('https://localhost/admin/login')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_user_without_two_factor_must_set_it_up_before_using_the_panel(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertRedirect(route('filament.admin.auth.multi-factor-authentication.set-up-required'));
    }

    public function test_two_factor_set_up_page_is_available_to_a_new_user(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('filament.admin.auth.multi-factor-authentication.set-up-required'))
            ->assertOk();
    }

    public function test_user_with_two_factor_reaches_the_dashboard_and_profile(): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)->get('/admin')->assertOk();
        $this->actingAs($user)->get('/admin/profile')->assertOk();
    }

    public function test_two_factor_secrets_are_encrypted_at_rest_and_never_serialized(): void
    {
        $user = $this->userWithTwoFactor();
        $secret = $user->getAppAuthenticationSecret();

        $stored = DB::table('users')->where('id', $user->id)->first();

        $this->assertNotSame($secret, $stored->app_authentication_secret);
        $this->assertStringNotContainsString('recovery-code-1', $stored->app_authentication_recovery_codes);
        $this->assertSame($secret, $user->fresh()->getAppAuthenticationSecret());

        $serialized = json_encode($user->fresh()->toArray());
        $this->assertStringNotContainsString('app_authentication', $serialized);
        $this->assertStringNotContainsString('password', $serialized);
    }

    private function userWithTwoFactor(): User
    {
        $user = User::factory()->create();
        $user->saveAppAuthenticationSecret(AppAuthentication::make()->generateSecret());
        $user->saveAppAuthenticationRecoveryCodes(['recovery-code-1', 'recovery-code-2']);

        return $user;
    }
}
