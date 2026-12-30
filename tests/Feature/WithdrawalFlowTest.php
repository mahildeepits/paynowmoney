<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserPayout;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WithdrawalFlowTest extends TestCase
{
    private User $member;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:' . base64_encode(str_repeat('w', 32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        foreach ([
            '2014_10_12_000000_create_users_table',
            '2023_04_12_073827_create_settings_table',
            '2024_12_31_125938_create_user_payouts_table',
            '2025_02_17_174250_create_wallet_transactions_table',
            '2026_01_12_115858_add_status_to_user_payouts_table',
            '2026_01_12_133308_add_wallet_pin_to_users_table',
            '2026_01_12_133322_create_transactions_table',
            '2026_09_18_183447_create_payment_requests_table',
            '2026_12_29_160000_link_withdrawal_payouts_to_transactions',
            '2026_12_29_160002_add_upi_to_withdrawals',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('member_id')->unique();
            $table->string('sponsor_id')->nullable();
            $table->boolean('is_paid')->default(true);
        });
        Schema::create('user_bank_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique();
            $table->string('bank_name');
            $table->string('account_holder_name');
            $table->string('account_number');
            $table->string('ifsc_code');
            $table->timestamps();
        });

        $this->member = $this->user('member');
        $this->admin = $this->user('admin');
        foreach (range(1, 5) as $index) {
            $this->user("direct-{$index}", 'member');
        }

        DB::table('payment_requests')->insert([
            'user_id' => 'member', 'status' => 'approved', 'amount' => 2500, 'created_at' => now(),
        ]);
        DB::table('wallet_transactions')->insert([
            ['user_id' => 'member', 'keyword' => 'direct_income', 'amount' => 6000, 'created_at' => now()],
            ['user_id' => 'member', 'keyword' => 'reward_income', 'amount' => 500, 'created_at' => now()],
        ]);
    }

    public function test_wallet_withdrawal_from_setup_to_paid_and_rejected(): void
    {
        $settings = route('admin.withdrawal.charges');
        $this->post($settings, ['admin' => 3, 'tds' => 2])->assertRedirect(route('admin.login'));

        $this->actingAs($this->admin, 'admin');
        $this->post($settings, ['admin' => 99, 'tds' => 1])->assertSessionHasErrors('tds');
        $this->post($settings, ['admin' => '3.25', 'tds' => 2])->assertSessionHasNoErrors();
        $this->get(route('website.settings'))->assertOk()->assertSee('Withdrawal Charges')
            ->assertSee('Admin Charge (%)')->assertSee('TDS (%)')->assertSee('Withdrawal Requests');

        Sanctum::actingAs($this->member);
        $this->getJson('/api/wallet')->assertOk()
            ->assertJsonPath('data.withdrawal.has_pin', false)
            ->assertJsonPath('data.withdrawal.withdrawable_balance', 6000)
            ->assertJsonPath('data.locked_amount', 2500);
        $this->postJson('/api/withdrawal/pin', [
            'current_password' => 'wrong', 'wallet_pin' => '0123', 'confirm_pin' => '0123',
        ])->assertUnprocessable();
        $this->postJson('/api/withdrawal/pin', [
            'current_password' => 'test-password', 'wallet_pin' => '0123', 'confirm_pin' => '0123',
        ])->assertOk();

        $this->postJson('/api/withdrawal/bank', [
            'bank_name' => 'Test Bank', 'account_holder_name' => 'Test Member',
            'account_number' => '001234567890', 'ifsc_code' => 'TEST0123456',
        ])->assertOk();
        $this->postJson('/api/withdrawal/quote', ['amount' => 6001])->assertUnprocessable();
        $quote = $this->postJson('/api/withdrawal/quote', ['amount' => 2000])->assertOk()
            ->assertJsonPath('data.bank.last_four', '7890')
            ->assertJsonMissing(['account_number' => '001234567890'])
            ->assertJsonPath('data.admin_charges', 65)->assertJsonPath('data.tds', 40)
            ->assertJsonPath('data.net_amount', 1895)->json('data.quote');

        $request = ['amount' => 2000, 'withdrawal_pin' => '0123', 'quote' => $quote];
        $this->postJson('/api/withdrawal/request', ['withdrawal_pin' => '4321'] + $request)->assertUnprocessable();
        $id = $this->postJson('/api/withdrawal/request', $request)->assertOk()
            ->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->postJson('/api/withdrawal/request', $request)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('user_payouts', 1);
        $this->getJson('/api/wallet')->assertJsonPath('data.withdrawal.withdrawable_balance', 4000);
        $this->postJson('/api/withdrawal/quote', ['amount' => 2000])->assertUnprocessable();

        $this->actingAs($this->admin, 'admin');
        $this->post($settings, ['admin' => 10, 'tds' => 5])->assertSessionHasNoErrors();
        $this->get(route('admin.requested.payouts'))->assertOk()
            ->assertSee('Review request')->assertSee('Test Member')->assertSee('1,895');
        $this->post(route('admin.withdrawals.resolve', $id), [
            'decision' => 'paid', 'reference' => 'test-ref-1',
        ])->assertSessionHasNoErrors();
        $link = UserPayout::findOrFail($id)->withdrawal_transaction_id;
        $this->assertDatabaseHas('wallet_transactions', ['transaction_id' => (string) $link, 'status' => 1, 'tds' => 40]);
        $this->assertDatabaseHas('transactions', ['id' => $link, 'status' => 'success', 'transaction_hash' => 'TEST-REF-1']);

        Sanctum::actingAs($this->member);
        $this->getJson('/api/wallet')->assertJsonPath('data.withdrawal.history.0.status', 'paid')
            ->assertJsonPath('data.withdrawal.history.0.net_amount', 1895);
        $quote = $this->postJson('/api/withdrawal/quote', ['amount' => 2000])->assertOk()
            ->assertJsonPath('data.net_amount', 1700)->json('data.quote');
        $id = $this->postJson('/api/withdrawal/request', ['quote' => $quote] + $request)->assertOk()->json('data.id');

        $this->actingAs($this->admin, 'admin');
        $rejection = ['decision' => 'rejected', 'reason' => 'Bank details require confirmation'];
        $this->post(route('admin.withdrawals.resolve', $id), $rejection)->assertSessionHasNoErrors();
        $this->post(route('admin.withdrawals.resolve', $id), $rejection)->assertSessionHasErrors('withdrawal');

        Sanctum::actingAs($this->member);
        $this->getJson('/api/wallet')->assertOk()
            ->assertJsonPath('data.withdrawal.withdrawable_balance', 4000)
            ->assertJsonPath('data.withdrawal.history.0.status', 'rejected')
            ->assertJsonPath('data.withdrawal.history.0.rejection_reason', $rejection['reason'])
            ->assertJsonPath('data.withdrawal.history.1.status', 'paid')
            ->assertJsonPath('data.history.0.status', 2)
            ->assertJsonPath('data.history.1.status', 1);
        $this->getJson('/api/transactions')->assertOk()
            ->assertJsonPath('data.0.status', 2)
            ->assertJsonPath('data.1.status', 1);
    }

    public function test_a_rate_change_requires_a_new_quote_and_a_legacy_pending_debit_can_be_released(): void
    {
        $settings = route('admin.withdrawal.charges');
        $this->actingAs($this->admin, 'admin');
        $this->post($settings, ['admin' => 5, 'tds' => 0])->assertSessionHasNoErrors();
        $this->member->update(['wallet_pin' => Hash::make('0123')]);
        $this->member->bank_details()->create([
            'bank_name' => 'Test Bank', 'account_holder_name' => 'Test Member',
            'account_number' => '001234567890', 'ifsc_code' => 'TEST0123456',
        ]);

        Sanctum::actingAs($this->member);
        $quote = $this->postJson('/api/withdrawal/quote', ['amount' => 2000])->assertOk()->json('data.quote');
        $this->actingAs($this->admin, 'admin');
        $this->post($settings, ['admin' => 5, 'tds' => 2])->assertSessionHasNoErrors();
        Sanctum::actingAs($this->member);
        $this->postJson('/api/withdrawal/request', [
            'amount' => 2000, 'withdrawal_pin' => '0123', 'quote' => $quote,
        ])->assertUnprocessable()->assertJsonValidationErrors('withdrawal');
        $this->assertDatabaseCount('transactions', 0);

        $transaction = DB::table('transactions')->insertGetId([
            'user_id' => $this->member->id, 'type' => 'withdrawl', 'amount' => 2000, 'status' => 'pending',
        ]);
        $payout = UserPayout::create([
            'user_id' => $this->member->id, 'income_type' => 'withdrawal', 'amount' => 2000,
            'admin_charges' => 100, 'net_amount' => 1900, 'status' => 'pending', 'is_requested' => now(),
        ]);
        DB::table('wallet_transactions')->insert([
            'user_id' => 'member', 'keyword' => 'withdrawal', 'amount' => 2000, 'status' => 0,
            'transaction_id' => (string) $transaction, 'created_at' => now(),
        ]);
        $this->getJson('/api/wallet')->assertJsonPath('data.withdrawal.withdrawable_balance', 4000);
        $this->actingAs($this->admin, 'admin');
        $this->post(route('admin.withdrawals.resolve', $payout), [
            'decision' => 'rejected', 'reason' => 'Legacy request reviewed',
        ])->assertSessionHasNoErrors();

        Sanctum::actingAs($this->member);
        $this->getJson('/api/wallet')->assertJsonPath('data.withdrawal.withdrawable_balance', 6000);
        $this->assertDatabaseHas('user_payouts', [
            'id' => $payout->id, 'withdrawal_transaction_id' => $transaction, 'status' => 'rejected',
        ]);
    }

    public function test_member_can_save_both_destinations_and_use_upi_without_a_bank(): void
    {
        $this->actingAs($this->admin, 'admin');
        $this->post(route('admin.withdrawal.charges'), ['admin' => 5, 'tds' => 0])->assertSessionHasNoErrors();
        $this->member->update(['wallet_pin' => Hash::make('0123')]);
        Sanctum::actingAs($this->member);

        $this->postJson('/api/withdrawal/upi', ['upi_id' => 'invalid'])->assertUnprocessable();
        $this->postJson('/api/withdrawal/upi', ['upi_id' => 'member.qa@testupi'])->assertOk();
        $this->postJson('/api/withdrawal/upi', ['upi_id' => 'different@testupi'])->assertUnprocessable();
        $this->member->refresh();
        $this->getJson('/api/wallet')->assertJsonPath('data.withdrawal.upi', 'me•••@testupi')
            ->assertJsonPath('data.withdrawal.bank', null);

        $this->postJson('/api/withdrawal/quote', ['amount' => 2000, 'method' => 'bank'])->assertUnprocessable();
        $quote = $this->postJson('/api/withdrawal/quote', ['amount' => 2000, 'method' => 'upi'])->assertOk()
            ->assertJsonPath('data.method', 'upi')->assertJsonPath('data.upi', 'me•••@testupi')
            ->assertJsonPath('data.bank', null)->assertDontSee('member.qa@testupi')->json('data.quote');
        $id = $this->postJson('/api/withdrawal/request', [
            'amount' => 2000, 'withdrawal_pin' => '0123', 'quote' => $quote,
        ])->assertOk()->assertJsonPath('data.method', 'upi')->json('data.id');

        $this->postJson('/api/withdrawal/bank', [
            'bank_name' => 'Test Bank', 'account_holder_name' => 'Test Member',
            'account_number' => '001234567890', 'ifsc_code' => 'TEST0123456',
        ])->assertOk();
        $this->getJson('/api/wallet')->assertJsonPath('data.withdrawal.upi', 'me•••@testupi')
            ->assertJsonPath('data.withdrawal.bank.last_four', '7890')
            ->assertJsonPath('data.withdrawal.history.0.method', 'upi');
        $payout = UserPayout::findOrFail($id);
        $this->assertSame('member.qa@testupi', $payout->withdrawal_upi_id);
        $this->assertNull($payout->withdrawal_bank);
        $this->assertNotSame('member.qa@testupi', $payout->getRawOriginal('withdrawal_upi_id'));

        $this->actingAs($this->admin, 'admin');
        $this->get(route('admin.requested.payouts'))->assertOk()
            ->assertSee('member.qa@testupi')->assertDontSee('001234567890');
        $this->post(route('admin.withdrawals.resolve', $id), [
            'decision' => 'paid', 'reference' => 'UPI-TEST-1',
        ])->assertSessionHasNoErrors();

        Sanctum::actingAs($this->member);
        $this->getJson('/api/wallet')->assertJsonPath('data.withdrawal.history.0.status', 'paid')
            ->assertJsonPath('data.withdrawal.history.0.method', 'upi');
        $bankQuote = $this->postJson('/api/withdrawal/quote', ['amount' => 2000, 'method' => 'bank'])->assertOk()
            ->assertJsonPath('data.bank.last_four', '7890')->json('data.quote');
        $bankId = $this->postJson('/api/withdrawal/request', [
            'amount' => 2000, 'withdrawal_pin' => '0123', 'quote' => $bankQuote,
        ])->assertOk()->assertJsonPath('data.method', 'bank')->json('data.id');
        $this->assertNull(UserPayout::findOrFail($bankId)->withdrawal_upi_id);
    }

    private function user(string $memberId, ?string $sponsor = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => $memberId, 'member_id' => $memberId, 'sponsor_id' => $sponsor,
            'email' => "{$memberId}@example.test", 'password' => Hash::make('test-password'),
            'created_at' => now(),
        ]);

        return User::findOrFail($id);
    }
}
