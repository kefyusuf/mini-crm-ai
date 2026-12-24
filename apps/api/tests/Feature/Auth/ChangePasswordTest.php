<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // As in the existing auth tests, this simulates a first-party Sanctum SPA.
        $this->withHeader('Origin', (string) config('app.url'));
    }

    public function test_anonymous_request_cannot_change_any_password(): void
    {
        $user = User::factory()->create(['password' => 'original-password-123']);

        $this->patchJson('/api/me/password', [
            'current_password' => 'original-password-123',
            'password' => 'new-password-45678',
            'password_confirmation' => 'new-password-45678',
        ])->assertUnauthorized();

        $this->assertTrue(Hash::check('original-password-123', $user->fresh()->password));
    }

    public function test_incorrect_current_password_is_rejected_without_mutation(): void
    {
        $user = User::factory()->create(['password' => 'original-password-123']);
        $originalHash = $user->password;

        $this->actingAs($user, 'web')->patchJson('/api/me/password', [
            'current_password' => 'not-the-current-password',
            'password' => 'new-password-45678',
            'password_confirmation' => 'new-password-45678',
        ])->assertUnprocessable()->assertJsonValidationErrors(['current_password']);

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_short_unconfirmed_or_reused_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'original-password-123']);
        $this->actingAs($user, 'web');

        $this->patchJson('/api/me/password', [
            'current_password' => 'original-password-123',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $this->patchJson('/api/me/password', [
            'current_password' => 'original-password-123',
            'password' => 'new-password-45678',
            'password_confirmation' => 'mismatch-password-88',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $this->patchJson('/api/me/password', [
            'current_password' => 'original-password-123',
            'password' => 'original-password-123',
            'password_confirmation' => 'original-password-123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $this->assertTrue(Hash::check('original-password-123', $user->fresh()->password));
    }

    public function test_operator_cannot_target_another_account_with_extra_request_fields(): void
    {
        $operator = User::factory()->create(['password' => 'operator-password-123']);
        $other = User::factory()->create(['password' => 'another-password-789']);

        $this->actingAs($operator, 'web')->patchJson('/api/me/password', [
            'current_password' => 'operator-password-123',
            'password' => 'operator-new-password-123',
            'password_confirmation' => 'operator-new-password-123',
            'user_id' => $other->id,
        ])->assertNoContent();

        $this->assertTrue(Hash::check('operator-new-password-123', $operator->fresh()->password));
        $this->assertTrue(Hash::check('another-password-789', $other->fresh()->password));
    }

    public function test_password_change_keeps_current_session_and_new_credentials_work(): void
    {
        $user = User::factory()->create(['password' => 'original-password-123']);

        $this->actingAs($user, 'web')
            ->patchJson('/api/me/password', [
                'current_password' => 'original-password-123',
                'password' => 'new-password-45678',
                'password_confirmation' => 'new-password-45678',
            ])->assertNoContent();

        $this->assertTrue(Hash::check('new-password-45678', $user->fresh()->password));
        $this->assertFalse(Hash::check('original-password-123', $user->fresh()->password));
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $user->id);

        $this->postJson('/logout')->assertNoContent();
        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'original-password-123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'new-password-45678',
        ])->assertOk()->assertJsonMissingPath('data.password');

        $this->assertAuthenticatedAs($user);
    }

    public function test_password_change_enforces_bcrypt_byte_limit_without_truncating_unicode(): void
    {
        config(['hashing.driver' => 'bcrypt']);
        $user = User::factory()->create(['password' => 'original-password-123']);
        $originalHash = $user->password;
        $prefix = str_repeat('é', 35);
        $this->actingAs($user, 'web');

        foreach ([$prefix.'éx', str_repeat('é', 6), str_repeat('a', 12)."\0"] as $invalid) {
            $this->patchJson('/api/me/password', [
                'current_password' => 'original-password-123',
                'password' => $invalid,
                'password_confirmation' => $invalid,
            ])->assertUnprocessable()->assertJsonValidationErrors('password');
        }
        $this->assertSame($originalHash, $user->fresh()->password);

        $this->patchJson('/api/me/password', [
            'current_password' => 'original-password-123',
            'password' => $prefix.'ab',
            'password_confirmation' => $prefix.'ab',
        ])->assertNoContent();

        $hash = $user->fresh()->password;
        $this->assertSame('bcrypt', password_get_info($hash)['algoName']);
        $this->assertTrue(Hash::check($prefix.'ab', $hash));
        $this->assertFalse(Hash::check($prefix.'ac', $hash));
    }
}
