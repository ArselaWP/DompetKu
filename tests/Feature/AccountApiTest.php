<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => 'sari@dompetku.test', 'password' => 'password123']);
        $this->user->wallet()->create(['balance' => 0]);
        $this->token = $this->user->createToken('auth_token')->plainTextToken;
    }

    // Memakai token sungguhan agar pencabutan token ikut teruji.
    private function api(string $method, string $uri, array $data = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token ?? $this->token)->json($method, $uri, $data);
    }

    public function test_profile_can_be_viewed_and_updated(): void
    {
        $this->api('GET', '/api/profile')
            ->assertOk()
            ->assertJsonPath('data.email', 'sari@dompetku.test')
            ->assertJsonPath('data.has_pin', false)
            ->assertJsonPath('data.wallet.balance', 0)
            ->assertJsonMissingPath('data.pin')
            ->assertJsonMissingPath('data.password');

        $this->api('PUT', '/api/profile', ['name' => 'Sari W', 'email' => 'sari@dompetku.test'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Sari W');
    }

    public function test_changing_email_requires_password_and_must_be_unique(): void
    {
        User::factory()->create(['email' => 'ambil@dompetku.test']);
        $body = ['name' => 'Sari', 'email' => 'baru@dompetku.test'];

        $this->api('PUT', '/api/profile', $body)->assertJsonValidationErrors('current_password');
        $this->api('PUT', '/api/profile', $body + ['current_password' => 'salah'])->assertJsonValidationErrors('current_password');
        $this->api('PUT', '/api/profile', ['email' => 'ambil@dompetku.test', 'current_password' => 'password123'] + $body)
            ->assertJsonValidationErrors('email');

        $this->api('PUT', '/api/profile', $body + ['current_password' => 'password123'])
            ->assertOk()
            ->assertJsonPath('data.email', 'baru@dompetku.test');
    }

    public function test_change_password_logs_out_other_devices_only(): void
    {
        $other = $this->user->createToken('auth_token')->plainTextToken;

        $this->api('PUT', '/api/profile/password', [
            'current_password' => 'salah', 'password' => 'passwordbaru', 'password_confirmation' => 'passwordbaru',
        ])->assertJsonValidationErrors('current_password');

        $this->api('PUT', '/api/profile/password', [
            'current_password' => 'password123', 'password' => 'passwordbaru', 'password_confirmation' => 'beda',
        ])->assertJsonValidationErrors('password');

        $this->api('PUT', '/api/profile/password', [
            'current_password' => 'password123', 'password' => 'passwordbaru', 'password_confirmation' => 'passwordbaru',
        ])->assertOk();

        $this->assertTrue(Hash::check('passwordbaru', $this->user->fresh()->password));
        $this->api('GET', '/api/profile')->assertOk();
        $this->api('GET', '/api/profile', token: $other)->assertUnauthorized();
    }

    public function test_pin_can_be_created_and_replaced_with_account_password(): void
    {
        $this->api('PUT', '/api/profile/pin', ['current_password' => 'password123', 'pin' => '12345', 'pin_confirmation' => '12345'])
            ->assertJsonValidationErrors('pin');
        $this->api('PUT', '/api/profile/pin', ['current_password' => 'salah', 'pin' => '123456', 'pin_confirmation' => '123456'])
            ->assertJsonValidationErrors('current_password');

        $this->api('PUT', '/api/profile/pin', ['current_password' => 'password123', 'pin' => '123456', 'pin_confirmation' => '123456'])
            ->assertOk()
            ->assertJsonPath('message', 'PIN transaksi berhasil dibuat');

        $this->user->refresh();
        $this->assertTrue($this->user->has_pin);
        $this->assertNotSame('123456', $this->user->pin);

        $this->user->forceFill(['pin_failed_attempts' => 3, 'pin_locked_until' => now()->addMinutes(10)])->save();
        $this->api('PUT', '/api/profile/pin', ['current_password' => 'password123', 'pin' => '654321', 'pin_confirmation' => '654321'])
            ->assertOk()
            ->assertJsonPath('message', 'PIN transaksi berhasil diganti');

        $this->user->refresh();
        $this->assertTrue(Hash::check('654321', $this->user->pin));
        $this->assertNull($this->user->pin_locked_until);
    }

    public function test_forgot_and_reset_password(): void
    {
        Notification::fake();

        $this->postJson('/api/forgot-password', ['email' => 'tidakada@dompetku.test'])->assertOk();
        Notification::assertNothingSent();

        $this->postJson('/api/forgot-password', ['email' => 'sari@dompetku.test'])
            ->assertOk()
            ->assertJsonPath('message', 'Jika email terdaftar, link untuk mengatur ulang password sudah dikirim.');

        $token = null;
        Notification::assertSentTo($this->user, ResetPasswordNotification::class, function ($notification) use (&$token) {
            $token = $notification->token;
            $mail = $notification->toMail($this->user);

            return str_contains($mail->actionUrl, 'reset_token='.$token);
        });

        $this->postJson('/api/reset-password', [
            'token' => 'palsu', 'email' => 'sari@dompetku.test', 'password' => 'passwordbaru', 'password_confirmation' => 'passwordbaru',
        ])->assertUnprocessable();

        $this->postJson('/api/reset-password', [
            'token' => $token, 'email' => 'sari@dompetku.test', 'password' => 'passwordbaru', 'password_confirmation' => 'passwordbaru',
        ])->assertOk();

        $this->assertTrue(Hash::check('passwordbaru', $this->user->fresh()->password));
        $this->api('GET', '/api/profile')->assertUnauthorized();

        // Token reset hanya bisa dipakai sekali.
        $this->postJson('/api/reset-password', [
            'token' => $token, 'email' => 'sari@dompetku.test', 'password' => 'lagilagi1', 'password_confirmation' => 'lagilagi1',
        ])->assertUnprocessable();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $this->user->forceFill(['is_active' => false])->save();

        $this->postJson('/api/login', ['email' => 'sari@dompetku.test', 'password' => 'password123'])->assertForbidden();
    }
}
