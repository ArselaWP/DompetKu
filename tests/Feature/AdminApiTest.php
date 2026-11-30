<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->wallet = Wallet::factory()->create(['balance' => 75_000]);
        Sanctum::actingAs($this->admin);
    }

    public function test_regular_user_and_guest_are_refused(): void
    {
        Sanctum::actingAs($this->wallet->user);

        foreach (['/api/admin/summary', '/api/admin/users', '/api/admin/wallets'] as $uri) {
            $this->getJson($uri)->assertForbidden();
        }
        $this->patchJson("/api/admin/wallets/{$this->wallet->id}", ['is_frozen' => true])->assertForbidden();
        $this->assertFalse($this->wallet->fresh()->is_frozen);
    }

    public function test_summary(): void
    {
        $this->getJson('/api/admin/summary')
            ->assertOk()
            ->assertJsonPath('data.users', 2)
            ->assertJsonPath('data.wallets', 1)
            ->assertJsonPath('data.total_balance', 75_000);
    }

    public function test_users_can_be_listed_searched_and_viewed(): void
    {
        $this->wallet->user->update(['name' => 'Budi 100%']);

        $this->getJson('/api/admin/users')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/admin/users?search=budi')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.wallet.id', $this->wallet->id);
        // % dicari sebagai huruf, bukan wildcard.
        $this->getJson('/api/admin/users?search=%25')->assertJsonPath('meta.total', 1);
        $this->getJson("/api/admin/users/{$this->wallet->user_id}")->assertOk()->assertJsonMissingPath('data.password');
        $this->getJson('/api/admin/users/99999')->assertNotFound();
    }

    public function test_deactivating_user_revokes_their_sessions(): void
    {
        $user = $this->wallet->user;
        $token = $user->createToken('auth_token')->plainTextToken;

        $this->patchJson("/api/admin/users/{$user->id}", ['is_active' => '0', 'name' => 'Diubah Admin'])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.name', 'Diubah Admin');

        $this->assertSame(0, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_admin_cannot_lock_themself_out(): void
    {
        $this->patchJson("/api/admin/users/{$this->admin->id}", ['is_active' => false])->assertUnprocessable();
        $this->patchJson("/api/admin/users/{$this->admin->id}", ['is_admin' => 0])->assertUnprocessable();
        $this->assertTrue($this->admin->fresh()->is_admin);
    }

    public function test_wallets_can_be_listed_viewed_and_frozen(): void
    {
        $this->getJson('/api/admin/wallets?search='.urlencode($this->wallet->user->email))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.user.id', $this->wallet->user_id);
        $this->getJson('/api/admin/wallets?search=tidakada')->assertJsonPath('meta.total', 0);

        $this->getJson("/api/admin/wallets/{$this->wallet->id}")
            ->assertOk()
            ->assertJsonPath('data.wallet.balance', 75_000)
            ->assertJsonCount(0, 'data.recent_transactions');

        $this->patchJson("/api/admin/wallets/{$this->wallet->id}", ['is_frozen' => true])
            ->assertOk()
            ->assertJsonPath('data.is_frozen', true);
        $this->patchJson("/api/admin/wallets/{$this->wallet->id}", ['is_frozen' => false])
            ->assertJsonPath('message', 'Wallet diaktifkan kembali');
    }
}
