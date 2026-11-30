<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WalletBusinessRuleTest extends TestCase
{
    use RefreshDatabase;

    /** Buat user + wallet dengan saldo tertentu */
    private function userWithWallet(int $balance): array
    {
        $user = User::factory()->create();
        $wallet = Wallet::forceCreate(['user_id' => $user->id, 'balance' => $balance]);

        return [$user, $wallet];
    }

    /** AB3: top-up di bawah Rp1.000 ditolak dan saldo tidak berubah */
    public function test_topup_di_bawah_1000_ditolak(): void
    {
        [$user, $wallet] = $this->userWithWallet(0);
        Sanctum::actingAs($user);

        $this->postJson('/api/wallets/topup', ['amount' => 500])
             ->assertStatus(422);

        $this->assertEquals(0, $wallet->fresh()->balance);
    }

    /** Fitur top-up + ledger: saldo bertambah, balance_before/after tercatat */
    public function test_topup_valid_menambah_saldo_dan_mencatat_ledger(): void
    {
        [$user, $wallet] = $this->userWithWallet(0);
        Sanctum::actingAs($user);

        $this->postJson('/api/wallets/topup', ['amount' => 5000])
             ->assertOk();

        $this->assertEquals(5000, $wallet->fresh()->balance);
        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'type' => 'topup',
            'balance_before' => 0,
            'balance_after' => 5000,
        ]);
    }

    /** AB1 + AB2: transfer melebihi saldo ditolak, saldo kedua wallet tidak berubah */
    public function test_transfer_melebihi_saldo_ditolak_dan_saldo_tidak_berubah(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(10000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $this->postJson('/api/wallets/transfer', [
            'to_wallet_id' => $receiverWallet->id,
            'amount' => 50000,
        ], ['Idempotency-Key' => 'tes-saldo-kurang'])
             ->assertStatus(422);

        $this->assertEquals(10000, $senderWallet->fresh()->balance);
        $this->assertEquals(0, $receiverWallet->fresh()->balance);
        $this->assertEquals(0, Transaction::where('type', 'transfer')->count());
    }

    /** Fitur transfer: saldo berpindah dari pengirim ke penerima */
    public function test_transfer_valid_memindahkan_saldo(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(10000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $this->postJson('/api/wallets/transfer', [
            'to_wallet_id' => $receiverWallet->id,
            'amount' => 3000,
        ], ['Idempotency-Key' => 'tes-transfer-valid'])
             ->assertOk();

        $this->assertEquals(7000, $senderWallet->fresh()->balance);
        $this->assertEquals(3000, $receiverWallet->fresh()->balance);
    }

    /** AB4: total transfer harian lebih dari Rp2.000.000 ditolak */
    public function test_transfer_melewati_limit_harian_ditolak(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(5000000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $this->postJson('/api/wallets/transfer', [
            'to_wallet_id' => $receiverWallet->id,
            'amount' => 1500000,
        ], ['Idempotency-Key' => 'limit-1'])
             ->assertOk();

        // total hari ini menjadi 2.100.000 -> harus ditolak
        $this->postJson('/api/wallets/transfer', [
            'to_wallet_id' => $receiverWallet->id,
            'amount' => 600000,
        ], ['Idempotency-Key' => 'limit-2'])
             ->assertStatus(422);

        $this->assertEquals(3500000, $senderWallet->fresh()->balance);
    }

    /** AB5: request dengan Idempotency-Key yang sama tidak diproses dua kali */
    public function test_idempotency_key_sama_tidak_diproses_dua_kali(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(100000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $data = ['to_wallet_id' => $receiverWallet->id, 'amount' => 20000];

        $this->postJson('/api/wallets/transfer', $data, ['Idempotency-Key' => 'sama-123'])
             ->assertOk();
        $this->postJson('/api/wallets/transfer', $data, ['Idempotency-Key' => 'sama-123'])
             ->assertOk();

        // saldo hanya berpindah SEKALI
        $this->assertEquals(80000, $senderWallet->fresh()->balance);
        $this->assertEquals(20000, $receiverWallet->fresh()->balance);
        $this->assertEquals(1, Transaction::where('type', 'transfer')->count());
    }
}
