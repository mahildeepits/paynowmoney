<?php

namespace Tests\Feature;

use App\Models\PaymentRequest;
use App\Models\ReferralSetting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ActivationReferralSettingsTest extends TestCase
{
    public function test_admin_can_change_the_rates_used_by_payment_approval(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        foreach ([
            '2014_10_12_000000_create_users_table',
            '2024_12_31_125938_create_user_payouts_table',
            '2025_02_17_174250_create_wallet_transactions_table',
            '2026_09_18_183447_create_payment_requests_table',
            '2026_09_23_162946_create_referral_settings_table',
            '2026_12_30_120000_create_mis_plans_and_referral_settings',
            '2026_12_30_120001_create_mis_applications',
            '2026_12_30_120002_create_mis_payouts',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('member_id')->unique();
            $table->string('sponsor_id')->nullable();
            $table->boolean('is_paid')->default(true);
            $table->string('user_icon')->nullable();
        });

        $admin = $this->createUser('admin');
        $thirdSponsor = $this->createUser('third');
        $secondSponsor = $this->createUser('second', $thirdSponsor->member_id);
        $directSponsor = $this->createUser('direct', $secondSponsor->member_id);
        $customer = $this->createUser('customer', $directSponsor->member_id, false);
        ReferralSetting::create(['type' => 'RD', 'level' => 1, 'percentage' => 3]);
        $updateUrl = route('admin.referral-settings.activation.update');
        $indexUrl = route('admin.referral-settings.index');
        $rates = [1 => '10.50', 2 => '2.25', 3 => 0, 4 => 0, 5 => 0, 6 => 0];

        $this->put($updateUrl, ['activation_percentages' => $rates])->assertRedirect(route('admin.login'));
        $this->assertSame(ReferralSetting::DEFAULT_ACTIVATION_RATES, ReferralSetting::activationRates());
        $this->actingAs($admin, 'admin')->get($indexUrl)->assertOk()->assertSee('Direct sponsor (%)');
        $this->putJson($updateUrl, ['activation_percentages' => array_replace($rates, [1 => '-1'])])
            ->assertUnprocessable()->assertJsonValidationErrors('activation_percentages.1');
        $this->assertSame(1, ReferralSetting::where('type', '!=', 'MIS')->count());

        $this->put($updateUrl, ['activation_percentages' => array_replace($rates, [1 => 11])])
            ->assertRedirect($indexUrl)->assertSessionHasNoErrors();
        $this->put($updateUrl, ['activation_percentages' => $rates])
            ->assertRedirect($indexUrl)->assertSessionHasNoErrors();
        $this->get($indexUrl)->assertOk()->assertSee('activation_percentages[1]')->assertSee('10.5');
        $this->assertSame(7, ReferralSetting::where('type', '!=', 'MIS')->count());
        $this->assertDatabaseHas('referral_settings', ['type' => 'RD', 'level' => 1, 'percentage' => 3]);

        $payment = PaymentRequest::create(['user_id' => $customer->member_id, 'amount' => 2500]);
        $this->post(route('admin.payment-requests.status', $payment), ['status' => 'approved'])
            ->assertRedirect(route('admin.payment-requests.index'));
        $this->assertDatabaseCount('wallet_transactions', 2);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $directSponsor->member_id,
            'keyword' => 'activation_level_1_income',
            'amount' => 263,
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $secondSponsor->member_id,
            'keyword' => 'activation_level_2_income',
            'amount' => 56,
        ]);
    }

    private function createUser(string $memberId, ?string $sponsorId = null, bool $paid = true): User
    {
        return User::create([
            'name' => $memberId,
            'email' => "{$memberId}@example.test",
            'password' => 'unused',
            'member_id' => $memberId,
            'sponsor_id' => $sponsorId,
            'is_paid' => $paid,
        ]);
    }
}
