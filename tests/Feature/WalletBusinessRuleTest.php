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

    // Transfer wajib PIN, jadi user uji dianggap sudah membuat PIN di halaman Profil.
    private const PIN = '123456';

    /** Buat user (sudah punya PIN) + wallet dengan saldo tertentu */
    private function userWithWallet(int $balance): array
    {
        $user = User::factory()->create(['pin' => self::PIN]);
        $wallet = Wallet::forceCreate(['user_id' => $user->id, 'balance' => $balance]);

        return [$user, $wallet];
    }

    /** Kirim transfer; $pin null berarti field pin tidak dikirim sama sekali */
    private function transfer(Wallet $to, int $amount, string $key, ?string $pin = self::PIN)
    {
        $body = ['to_wallet_id' => $to->id, 'amount' => $amount];

        if ($pin !== null) {
            $body['pin'] = $pin;
        }

        return $this->postJson('/api/wallets/transfer', $body, ['Idempotency-Key' => $key]);
    }

    /** AB3: top-up di bawah Rp1.000 ditolak dan saldo tidak berubah */
    public function test_topup_di_bawah_1000_ditolak(): void
    {
        [$user, $wallet] = $this->userWithWallet(0);
        Sanctum::actingAs($user);

        $this->postJson('/api/wallets/topup', ['amount' => 500])
             ->assertStatus(422)
             ->assertJsonValidationErrors('amount');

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

    /** AB1 + AB2: transfer melebihi saldo (PIN benar) ditolak karena saldo, saldo kedua wallet tidak berubah */
    public function test_transfer_melebihi_saldo_ditolak_dan_saldo_tidak_berubah(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(10000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $this->transfer($receiverWallet, 50000, 'tes-saldo-kurang')
             ->assertStatus(422)
             ->assertJsonPath('message', 'Saldo tidak mencukupi')
             ->assertJsonMissingValidationErrors(['pin', 'amount']);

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

        $this->transfer($receiverWallet, 3000, 'tes-transfer-valid')
             ->assertOk()
             ->assertJsonPath('message', 'Transfer berhasil');

        $this->assertEquals(7000, $senderWallet->fresh()->balance);
        $this->assertEquals(3000, $receiverWallet->fresh()->balance);
    }

    /** Aturan bisnis: nominal transfer minimal Rp1.000 */
    public function test_transfer_di_bawah_1000_ditolak(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(10000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $this->transfer($receiverWallet, 999, 'tes-transfer-kecil')
             ->assertStatus(422)
             ->assertJsonValidationErrors('amount');

        $this->transfer($receiverWallet, 1000, 'tes-transfer-pas')
             ->assertOk();

        $this->assertEquals(9000, $senderWallet->fresh()->balance);
        $this->assertEquals(1000, $receiverWallet->fresh()->balance);
    }

    /** PIN: transfer tanpa field pin ditolak, saldo tidak berubah */
    public function test_transfer_tanpa_pin_ditolak(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(10000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $this->transfer($receiverWallet, 3000, 'tes-tanpa-pin', pin: null)
             ->assertStatus(422)
             ->assertJsonValidationErrors('pin');

        $this->assertEquals(10000, $senderWallet->fresh()->balance);
        $this->assertEquals(0, $receiverWallet->fresh()->balance);
        $this->assertEquals(0, Transaction::where('type', 'transfer')->count());
    }

    /** PIN: transfer dengan PIN salah ditolak, saldo tidak berubah */
    public function test_transfer_dengan_pin_salah_ditolak(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(10000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $this->transfer($receiverWallet, 3000, 'tes-pin-salah', pin: '000000')
             ->assertStatus(422)
             ->assertJsonPath('message', 'PIN salah. Sisa 4 percobaan');

        $this->assertEquals(10000, $senderWallet->fresh()->balance);
        $this->assertEquals(0, $receiverWallet->fresh()->balance);
        $this->assertEquals(0, Transaction::where('type', 'transfer')->count());
    }

    /** AB4: total transfer harian lebih dari Rp2.000.000 ditolak */
    public function test_transfer_melewati_limit_harian_ditolak(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(5000000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $this->transfer($receiverWallet, 1500000, 'limit-1')
             ->assertOk();

        // total hari ini menjadi 2.100.000 -> harus ditolak
        $this->transfer($receiverWallet, 600000, 'limit-2')
             ->assertStatus(422)
             ->assertJsonPath('message', 'Batas transfer harian Rp2.000.000 terlampaui');

        $this->assertEquals(3500000, $senderWallet->fresh()->balance);
    }

    /** AB5: request dengan Idempotency-Key yang sama tidak diproses dua kali */
    public function test_idempotency_key_sama_tidak_diproses_dua_kali(): void
    {
        [$sender, $senderWallet] = $this->userWithWallet(100000);
        [, $receiverWallet] = $this->userWithWallet(0);
        Sanctum::actingAs($sender);

        $this->transfer($receiverWallet, 20000, 'sama-123')
             ->assertOk();
        $this->transfer($receiverWallet, 20000, 'sama-123')
             ->assertOk();

        // saldo hanya berpindah SEKALI
        $this->assertEquals(80000, $senderWallet->fresh()->balance);
        $this->assertEquals(20000, $receiverWallet->fresh()->balance);
        $this->assertEquals(1, Transaction::where('type', 'transfer')->count());
    }
}
