<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class WalletApiTest extends TestCase
{
    use RefreshDatabase;

    private Wallet $sender;

    private Wallet $receiver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sender = Wallet::factory()->create(['balance' => 5_000_000]);
        $this->receiver = Wallet::factory()->create(['balance' => 0]);

        foreach ([$this->sender, $this->receiver] as $wallet) {
            $wallet->user->forceFill(['pin' => '123456'])->save();
        }

        Sanctum::actingAs($this->sender->user);
    }

    private function transfer(int $amount, string $key, ?int $to = null, string $pin = '123456')
    {
        return $this->postJson('/api/wallets/transfer', [
            'to_wallet_id' => $to ?? $this->receiver->id,
            'amount' => $amount,
            'pin' => $pin,
        ], ['Idempotency-Key' => $key]);
    }

    public function test_transfer_requires_correct_pin_and_locks_after_five_failures(): void
    {
        $this->transfer(1000, 'a', pin: '000000')->assertUnprocessable()->assertJsonPath('message', 'PIN salah. Sisa 4 percobaan');
        $this->transfer(1000, 'b', pin: '12')->assertJsonValidationErrors('pin');
        $this->assertBalances(5_000_000, 0);

        foreach (range(1, 3) as $i) {
            $this->transfer(1000, "c{$i}", pin: '000000')->assertUnprocessable();
        }
        $this->transfer(1000, 'd', pin: '000000')->assertStatus(423);

        // PIN benar pun ditolak selama terkunci.
        $this->transfer(1000, 'e')->assertStatus(423);
        $this->assertBalances(5_000_000, 0);

        $this->travel(16)->minutes();
        $this->transfer(1000, 'f')->assertOk();
        $this->assertSame(0, $this->sender->user->fresh()->pin_failed_attempts);
    }

    public function test_transfer_without_pin_set_is_refused(): void
    {
        $this->sender->user->forceFill(['pin' => null])->save();

        $this->transfer(1000, 'a')->assertForbidden();
        $this->assertBalances(5_000_000, 0);
    }

    public function test_frozen_wallet_cannot_send_receive_or_top_up(): void
    {
        $this->receiver->forceFill(['is_frozen' => true])->save();
        $this->transfer(1000, 'a')->assertUnprocessable()->assertJsonPath('message', 'Wallet tujuan sedang dibekukan');

        $this->sender->forceFill(['is_frozen' => true])->save();
        $this->transfer(1000, 'b')->assertStatus(423);
        $this->postJson('/api/wallets/topup', ['amount' => 1000])->assertStatus(423);
        $this->assertBalances(5_000_000, 0);
    }

    public function test_transaction_detail_is_visible_only_to_both_parties(): void
    {
        $id = $this->transfer(5000, 'k')->json('data.transaction_id');

        $this->getJson("/api/transactions/{$id}")
            ->assertOk()
            ->assertJsonPath('data.direction', 'out')
            ->assertJsonPath('data.amount', 5000)
            ->assertJsonPath('data.counterparty.wallet_id', $this->receiver->id)
            ->assertJsonPath('data.counterparty.name', $this->receiver->user->name)
            ->assertJsonMissingPath('data.idempotency_key');

        Sanctum::actingAs($this->receiver->user);
        $this->getJson("/api/transactions/{$id}")
            ->assertOk()
            ->assertJsonPath('data.direction', 'in')
            ->assertJsonPath('data.balance_after', 5000)
            ->assertJsonPath('data.counterparty.wallet_id', $this->sender->id);

        Sanctum::actingAs(Wallet::factory()->create()->user);
        $this->getJson("/api/transactions/{$id}")->assertNotFound();
        $this->getJson('/api/transactions/99999')->assertNotFound();
    }

    private function assertBalances(int $sender, int $receiver): void
    {
        $this->assertSame($sender, $this->sender->fresh()->balance);
        $this->assertSame($receiver, $this->receiver->fresh()->balance);
    }

    public function test_register_creates_account_with_empty_wallet(): void
    {
        $body = ['name' => 'Budi', 'email' => 'budi@dompetku.test', 'password' => 'password123'];

        $this->postJson('/api/register', $body)
            ->assertCreated()
            ->assertJsonPath('data.user.wallet.balance', 0)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonStructure(['data' => ['token']]);

        $this->assertSame(1, User::where('email', $body['email'])->first()->wallet()->count());
        $this->postJson('/api/register', $body)->assertUnprocessable();
        $this->app['auth']->shouldUse('web');
        $this->postJson('/api/login', $body)->assertOk();
        $this->postJson('/api/login', ['password' => 'salah'] + $body)->assertUnauthorized();
    }

    public function test_balance_of_another_user_is_hidden(): void
    {
        $this->getJson("/api/wallets/{$this->sender->id}")->assertOk()->assertJsonPath('data.balance', 5_000_000);
        $this->getJson("/api/wallets/{$this->receiver->id}")->assertNotFound();
    }

    public function test_topup_minimum(): void
    {
        $this->postJson('/api/wallets/topup', ['amount' => 999])->assertUnprocessable();
        $this->assertBalances(5_000_000, 0);

        $this->postJson('/api/wallets/topup', ['amount' => 1000])
            ->assertOk()
            ->assertJsonPath('data.balance_after', 5_001_000);
        $this->assertBalances(5_001_000, 0);
    }

    public function test_topup_idempotency(): void
    {
        $send = fn () => $this->postJson('/api/wallets/topup', ['amount' => 1000], ['Idempotency-Key' => 'k']);

        $send()->assertOk();
        $send()->assertOk();
        $this->assertBalances(5_001_000, 0);
    }

    public function test_transfer_minimum(): void
    {
        $this->transfer(999, 'a')->assertUnprocessable();
        $this->assertBalances(5_000_000, 0);

        $this->transfer(1000, 'b')->assertOk();
        $this->assertBalances(4_999_000, 1000);
    }

    public function test_transfer_cannot_exceed_balance(): void
    {
        $this->sender->update(['balance' => 5000]);

        $this->transfer(6000, 'a')->assertUnprocessable()->assertJsonPath('message', 'Saldo tidak mencukupi');
        $this->assertBalances(5000, 0);
    }

    public function test_transfer_to_self_or_unknown_wallet_is_rejected(): void
    {
        $this->transfer(1000, 'a', $this->sender->id)->assertUnprocessable();
        $this->transfer(1000, 'b', 99999)->assertUnprocessable();
        $this->assertBalances(5_000_000, 0);
    }

    public function test_daily_limit_boundary(): void
    {
        $this->transfer(1_999_000, 'a')->assertOk();
        $this->transfer(1000, 'b')->assertOk();
        $this->transfer(1000, 'c')->assertUnprocessable();
        $this->assertBalances(3_000_000, 2_000_000);
    }

    public function test_daily_limit_resets_at_midnight_jakarta(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-24 23:59:00', 'Asia/Jakarta')->utc());
        $this->transfer(2_000_000, 'a')->assertOk();
        $this->transfer(1000, 'b')->assertUnprocessable();

        Carbon::setTestNow(Carbon::parse('2026-11-25 00:00:00', 'Asia/Jakarta')->utc());
        $this->transfer(1000, 'c')->assertOk();
    }

    public function test_incoming_transfers_and_topups_do_not_use_the_limit(): void
    {
        $this->transfer(2_000_000, 'a')->assertOk();

        Sanctum::actingAs($this->receiver->user);
        $this->postJson('/api/wallets/topup', ['amount' => 1000])->assertOk();
        // Key 'a' milik pengguna lain tidak boleh bentrok.
        $this->transfer(2_000_000, 'a', $this->sender->id)->assertOk();
    }

    public function test_transfer_idempotency(): void
    {
        $first = $this->transfer(2_000_000, 'k')->assertOk();

        $this->transfer(2_000_000, 'k')
            ->assertOk()
            ->assertExactJson($first->json());
        $this->assertBalances(3_000_000, 2_000_000);
        $this->assertSame(1, Transaction::count());
    }

    public function test_idempotency_key_with_different_payload_conflicts(): void
    {
        $this->transfer(5000, 'k')->assertOk();
        $this->transfer(6000, 'k')->assertConflict();
        $this->assertBalances(4_995_000, 5000);
    }

    public function test_transfer_requires_idempotency_key(): void
    {
        $this->postJson('/api/wallets/transfer', ['to_wallet_id' => $this->receiver->id, 'amount' => 1000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');
    }

    public function test_transfer_rolls_back_when_credit_fails(): void
    {
        Wallet::updating(function (Wallet $wallet) {
            if ($wallet->id === $this->receiver->id) {
                throw new RuntimeException('simulasi kegagalan kredit');
            }
        });

        $this->transfer(1000, 'k')->assertInternalServerError();
        $this->assertBalances(5_000_000, 0);
        $this->assertSame(0, Transaction::count());
    }

    public function test_history_is_shown_from_each_owners_side(): void
    {
        $this->postJson('/api/wallets/topup', ['amount' => 1000])->assertOk();
        $this->transfer(5000, 'k')->assertOk();

        $this->getJson('/api/transactions')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.direction', 'out')
            ->assertJsonPath('data.0.balance_before', 5_001_000)
            ->assertJsonPath('data.0.balance_after', 4_996_000)
            ->assertJsonPath('data.1.type', 'topup')
            ->assertJsonPath('data.1.direction', 'in');

        Sanctum::actingAs($this->receiver->user);
        $this->getJson('/api/transactions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.direction', 'in')
            ->assertJsonPath('data.0.balance_before', 0)
            ->assertJsonPath('data.0.balance_after', 5000);
    }
}
