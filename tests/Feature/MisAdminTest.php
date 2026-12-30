<?php

namespace Tests\Feature;

use App\Models\MisApplication;
use App\Models\MisPlan;
use App\Models\ReferralSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MisAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        foreach ([
            '2014_10_12_000000_create_users_table',
            '2024_12_31_125938_create_user_payouts_table',
            '2025_02_17_174250_create_wallet_transactions_table',
            '2026_09_23_162946_create_referral_settings_table',
            '2026_09_28_112136_create_user_kycs_table',
            '2026_12_30_120000_create_mis_plans_and_referral_settings',
            '2026_12_30_120001_create_mis_applications',
            '2026_12_30_120002_create_mis_payouts',
            '2026_12_30_120003_create_mis_closures_and_repayments',
            '2026_12_31_000000_use_current_mis_referral_rates',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('member_id')->nullable()->unique();
            $table->string('sponsor_id')->nullable();
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_blocked')->default(false);
        });

        Schema::create('user_bank_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique();
            $table->string('bank_name');
            $table->string('account_holder_name');
            $table->string('account_number');
            $table->string('ifsc_code');
        });

        Storage::fake('local');
    }

    public function test_admin_can_create_and_edit_a_plan_with_whole_rupee_income(): void
    {
        $index = route('admin.mis_plans.index');
        $terms = [
            'name' => 'MIS 25,000',
            'deposit_amount' => 25000,
            'monthly_rate' => '1.25',
            'duration_months' => 12,
            'is_active' => '0',
        ];

        $this->get($index)->assertRedirect(route('admin.login'));
        $this->actingAs($this->createAdmin(), 'admin');
        $this->get(route('admin.mis_plans.create'))->assertOk()->assertSee('Monthly payout preview');
        $this->postJson(route('admin.mis_plans.store'), array_replace($terms, ['monthly_rate' => '0.000001']))
            ->assertUnprocessable()->assertJsonValidationErrors('monthly_rate');
        $this->post(route('admin.mis_plans.store'), $terms)->assertRedirect($index)->assertSessionHasNoErrors();

        $plan = MisPlan::sole();
        $this->assertSame(312, $plan->monthlyIncome());
        $this->assertFalse($plan->is_active);
        $this->get($index)->assertOk()->assertSee('₹312');
        $this->get(route('admin.mis_plans.edit', $plan))->assertOk()->assertSee('MIS 25,000');

        $updatedTerms = array_replace($terms, ['deposit_amount' => 6000000, 'monthly_rate' => '1.166667', 'is_active' => '1']);
        $this->put(route('admin.mis_plans.update', $plan), $updatedTerms)->assertRedirect($index)->assertSessionHasNoErrors();
        $plan->refresh();
        $this->assertSame(70000, $plan->monthlyIncome());
        $this->assertTrue($plan->is_active);
    }

    public function test_mis_referral_rates_are_seeded_and_manageable_as_six_levels(): void
    {
        $rates = [1 => 9, 2 => 2.5, 3 => 1.5, 4 => 1, 5 => 0.5, 6 => 0.5];
        $this->assertEquals($rates, ReferralSetting::misRates());
        ReferralSetting::create(['type' => 'FD', 'level' => 1, 'percentage' => 3]);
        $url = route('admin.referral-settings.mis.update');
        $index = route('admin.referral-settings.index');
        $form = ['mis_percentages' => $rates];

        $this->put($url, $form)->assertRedirect(route('admin.login'));
        $this->actingAs($this->createAdmin(), 'admin')->get($index)
            ->assertOk()->assertSee('MIS referral income')->assertSee('mis_percentages[6]')->assertDontSee('mis_effective_on');
        $this->putJson($url, array_replace($form, ['mis_percentages' => $rates + [7 => 1]]))
            ->assertUnprocessable()->assertJsonValidationErrors('mis_percentages');
        $this->putJson($url, array_replace($form, ['mis_percentages' => array_replace($rates, [1 => 101])]))
            ->assertUnprocessable()->assertJsonValidationErrors('mis_percentages.1');
        $updatedRates = array_replace($rates, [1 => 8.25, 4 => 0]);
        $this->put($url, array_replace($form, ['mis_percentages' => $updatedRates]))
            ->assertRedirect($index . '#mis-referral-settings')->assertSessionHasNoErrors();
        $rate = ReferralSetting::where('type', 'MIS')->where('level', 1)->firstOrFail();
        $this->delete(route('admin.referral-settings.destroy', $rate))->assertSessionHas('error');
        $this->assertEquals($updatedRates, ReferralSetting::misRates());
        $this->assertDatabaseCount('mis_referral_schedules', 0);
        $this->assertDatabaseCount('referral_settings', 7);
        $this->assertDatabaseHas('referral_settings', ['type' => 'FD', 'level' => 1, 'percentage' => 3]);
    }

    public function test_cleanup_keeps_the_current_rates_and_deletes_old_and_future_schedules(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 15));
        $defaults = ReferralSetting::misRates();
        $expected = array_replace($defaults, [1 => 8.25, 4 => 0]);
        foreach ([
            '1970-01-01' => $defaults,
            '2027-01-01' => $expected,
            '2027-02-01' => array_replace($defaults, [1 => 10]),
        ] as $effectiveOn => $rates) {
            DB::table('mis_referral_schedules')->insert([
                'effective_on' => $effectiveOn,
                'percentages' => json_encode($rates, JSON_THROW_ON_ERROR),
            ]);
        }

        $migration = require database_path('migrations/2026_12_31_000000_use_current_mis_referral_rates.php');
        $migration->up();
        $this->assertEquals($expected, ReferralSetting::misRates());
        $this->assertDatabaseCount('mis_referral_schedules', 0);
    }

    public function test_member_application_keeps_quoted_terms_and_admin_can_approve_it_once(): void
    {
        $plan = $this->activePlan();
        $inactive = $this->activePlan();
        $inactive->update(['is_active' => false]);
        $member = $this->createMember('member');
        $admin = $this->createAdmin();
        $this->getJson('/api/mis/plans')->assertUnauthorized();
        Sanctum::actingAs($member);

        $this->getJson('/api/mis/plans')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('eligibility_message', null)->assertJsonPath('data.0.monthly_income', 1250);
        $this->submitProof($inactive)->assertUnprocessable()->assertJsonValidationErrors('plan_id');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $id = $this->submitProof($plan, ['monthly_income' => 99999])->assertCreated()
            ->assertJsonPath('data.monthly_income', 1250)->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonMissingPath('data.proof_path')->json('data.id');
        $application = MisApplication::findOrFail($id);
        Storage::disk('local')->assertExists($application->proof_path);
        $this->submitProof($plan, ['payment_reference' => 'utr-123'])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_reference');
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $proof = route('admin.mis_applications.proof', $application);
        $this->get($proof)->assertRedirect(route('admin.login'));
        $this->actingAs($admin, 'admin');
        $this->get(route('admin.mis_applications.index'))->assertOk()->assertSee('₹1,250');
        $details = route('admin.mis_applications.show', $application);
        $this->get($details)->assertOk()->assertSee('UTR-123');
        $this->get($proof)->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->put(route('admin.mis_plans.update', $plan), [
            'name' => 'Updated terms', 'deposit_amount' => 200000, 'monthly_rate' => '2',
            'duration_months' => 6, 'is_active' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        Sanctum::actingAs($member);
        $this->submitProof($plan, ['payment_reference' => 'UTR-456'])->assertUnprocessable()->assertJsonValidationErrors('plan_id');
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->travelTo(now()->setDate(2027, 1, 31)->setTime(10, 0));
        $this->actingAs($admin, 'admin');
        $review = route('admin.mis_applications.review', $application);
        $this->post($review, ['decision' => 'approve'])->assertRedirect($details)->assertSessionHasNoErrors();
        $this->postJson($review, ['decision' => 'reject', 'admin_remarks' => 'Duplicate review'])
            ->assertUnprocessable()->assertJsonValidationErrors('decision');

        Sanctum::actingAs($member);
        $this->getJson('/api/mis/applications')->assertOk()->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.deposit_amount', 100000)->assertJsonPath('data.0.monthly_income', 1250)
            ->assertJsonPath('data.0.start_date', '2027-01-31')->assertJsonPath('data.0.first_payout_date', '2027-02-28')
            ->assertJsonPath('data.0.maturity_date', '2028-01-31');

        Sanctum::actingAs($this->createMember('other'));
        $this->getJson('/api/mis/applications')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_rejection_requires_a_reason_and_allows_corrected_proof(): void
    {
        $plan = $this->activePlan();
        $member = $this->createMember('member', kycApproved: false);
        Sanctum::actingAs($member);
        $this->submitProof($plan)->assertForbidden();
        $this->assertSame([], Storage::disk('local')->allFiles());

        DB::table('user_kycs')->insert(['user_id' => $member->id, 'aadhar_status' => 1, 'pan_status' => 1]);
        Sanctum::actingAs($member->fresh());
        $this->postJson('/api/mis/applications', [
            'plan_id' => $plan->id, 'revision' => $plan->revision, 'payment_method' => 'UPI', 'payment_reference' => 'UTR-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('payment_screenshot');
        $id = $this->submitProof($plan)->assertCreated()->json('data.id');
        $this->actingAs($this->createAdmin(), 'admin');
        $review = route('admin.mis_applications.review', $id);
        $this->postJson($review, ['decision' => 'reject'])->assertUnprocessable()->assertJsonValidationErrors('admin_remarks');
        $this->post($review, ['decision' => 'reject', 'admin_remarks' => 'Upload a clearer screenshot.'])->assertRedirect();

        Sanctum::actingAs($member->fresh());
        $this->getJson('/api/mis/applications')->assertOk()->assertJsonPath('data.0.status', 'rejected')
            ->assertJsonPath('data.0.admin_remarks', 'Upload a clearer screenshot.')
            ->assertJsonPath('data.0.first_payout_date', null);
        $this->submitProof($plan)->assertCreated();
        $this->assertDatabaseCount('mis_applications', 2);
    }

    public function test_scheduled_income_credits_member_and_six_sponsors_once(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31)->setTime(10, 0));
        $sponsors = [];
        $parent = null;
        for ($level = 6; $level >= 1; $level--) {
            $parent = $this->createMember("sponsor-$level", sponsor: $parent);
            $sponsors[$level] = $parent;
        }
        $member = $this->createMember('member', sponsor: $parent);
        $admin = $this->createAdmin();
        $application = $this->approveDeposit($member, $admin, $this->activePlan());

        $this->travelTo(now()->setDate(2027, 2, 27));
        $this->artisan('mis:pay-income')->assertSuccessful();
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->travelTo(now()->setDate(2027, 2, 28));
        DB::unprepared("CREATE TRIGGER fail_mis_sponsor_credit BEFORE INSERT ON wallet_transactions
            WHEN NEW.keyword = 'mis_level_2_income' BEGIN SELECT RAISE(ABORT, 'test wallet failure'); END");
        $this->artisan('mis:pay-income')->assertFailed();
        $this->assertDatabaseCount('mis_payouts', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('user_payouts', 0);
        DB::unprepared('DROP TRIGGER fail_mis_sponsor_credit');
        $this->artisan('mis:pay-income')->expectsOutput('MIS payout periods credited: 1.')->assertSuccessful();
        $this->artisan('mis:pay-income')->expectsOutput('MIS payout periods credited: 0.')->assertSuccessful();

        $this->assertDatabaseCount('wallet_transactions', 7);
        $this->assertDatabaseCount('user_payouts', 7);
        $payout = $application->payouts()->sole();
        $this->assertSame('2027-02-28', $payout->due_date->toDateString());
        $this->assertSame('2027-03-31', $application->fresh()->next_payout_date->toDateString());
        $this->assertEquals(1250, $member->walletIncomesByKey());
        $this->assertEquals([1250, 112, 31, 18, 12, 6, 6], $payout->credits()->pluck('amount')->all());
        foreach ([1 => 112, 2 => 31, 3 => 18, 4 => 12, 5 => 6, 6 => 6] as $level => $amount) {
            $this->assertEquals($amount, $sponsors[$level]->walletIncomesByKey());
            $walletCredit = WalletTransaction::where('user_id', $sponsors[$level]->member_id)->sole();
            $this->assertSame("MIS Level {$level} Income", $walletCredit->slug);
        }

        $this->actingAs($admin, 'admin')->get(route('admin.mis_applications.show', $application))
            ->assertOk()->assertSee('Monthly payout history')->assertSee('sponsor-6');
        Sanctum::actingAs($member);
        $history = "/api/mis/applications/{$application->id}/payouts";
        $this->getJson($history)->assertOk()->assertJsonPath('payouts.data.0.member_income', 1250)
            ->assertJsonMissingPath('payouts.data.0.credits');
        Sanctum::actingAs($sponsors[1]);
        $this->getJson($history)->assertNotFound();
        $this->getJson('/api/transactions')->assertOk()->assertJsonPath('data.0.slug', 'MIS Level 1 Income')
            ->assertJsonPath('data.0.amount', 112);

        $this->actingAs($admin, 'admin')->put(route('admin.referral-settings.mis.update'), [
            'mis_percentages' => array_replace(ReferralSetting::misRates(), [1 => 8]),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->travelTo(now()->setDate(2027, 3, 31));
        $this->artisan('mis:pay-income')->expectsOutput('MIS payout periods credited: 1.')->assertSuccessful();
        $this->assertEquals(212, $sponsors[1]->walletIncomesByKey());
        $this->assertDatabaseHas('mis_payout_credits', [
            'mis_payout_id' => $payout->id, 'level' => 1, 'percentage' => 9, 'amount' => 112,
        ]);
    }

    public function test_catch_up_uses_current_rates_and_stops_after_the_last_period(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31)->setTime(10, 0));
        $third = $this->createMember('third');
        $second = $this->createMember('second', sponsor: $third);
        $second->forceFill(['is_paid' => false])->save();
        $direct = $this->createMember('direct', sponsor: $second);
        $member = $this->createMember('member', sponsor: $direct);
        $admin = $this->createAdmin();
        $plan = $this->activePlan();
        $plan->update(['duration_months' => 2]);
        $application = $this->approveDeposit($member, $admin, $plan);

        $this->put(route('admin.referral-settings.mis.update'), [
            'mis_percentages' => [1 => 8, 2 => 2.5, 3 => 1.5, 4 => 1, 5 => 0.5, 6 => 0.5],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->travelTo(now()->setDate(2027, 4, 30));
        $this->artisan('mis:pay-income')->expectsOutput('MIS payout periods credited: 2.')->assertSuccessful();
        $this->artisan('mis:pay-income')->expectsOutput('MIS payout periods credited: 0.')->assertSuccessful();
        $this->assertNull($application->fresh()->next_payout_date);
        $this->assertEquals(2500, $member->walletIncomesByKey());
        $this->assertEquals(200, $direct->walletIncomesByKey());
        $this->assertEquals(0, $second->walletIncomesByKey());
        $this->assertEquals(36, $third->walletIncomesByKey());
        $payouts = $application->payouts()->orderBy('period')->get();
        $this->assertSame(['2027-02-28', '2027-03-31'], $payouts->map(fn ($payout) => $payout->due_date->toDateString())->all());
        $this->assertSame('inactive', $payouts[1]->credits()->where('level', 2)->sole()->status);
        $this->assertSame('no_sponsor', $payouts[1]->credits()->where('level', 4)->sole()->status);
        $this->assertDatabaseCount('mis_principal_repayments', 1);
        $this->assertDatabaseHas('mis_principal_repayments', [
            'mis_application_id' => $application->id, 'reason' => 'maturity', 'amount' => 100000, 'paid_at' => null,
        ]);
        $this->assertSame('repayment_pending', $application->fresh()->status);
        $this->post(route('admin.mis_applications.record_repayment', $application), [
            'transfer_method' => 'bank', 'transfer_reference' => 'MATURITY-123',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('closed', $application->fresh()->status);
        $this->assertEquals(2500, $member->walletIncomesByKey());
    }

    public function test_early_closure_holds_and_forfeits_unpaid_income_and_queues_full_principal(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31)->setTime(10, 0));
        $sponsor = $this->createMember('sponsor');
        $member = $this->createMember('member', sponsor: $sponsor);
        $admin = $this->createAdmin();
        $application = $this->approveDeposit($member, $admin, $this->activePlan());
        $url = "/api/mis/applications/{$application->id}/closure";
        $details = route('admin.mis_applications.show', $application);
        $request = ['next_payout_date' => '2027-02-28'];

        Sanctum::actingAs($sponsor);
        $this->postJson($url, $request)->assertNotFound();
        Sanctum::actingAs($member);
        $this->getJson('/api/mis/applications')->assertOk()->assertJsonPath('data.0.can_request_closure', true);
        $closure = $this->postJson($url, $request)->assertCreated()
            ->assertJsonPath('data.unpaid_payout_date', '2027-02-28')->json('data.id');
        $this->postJson($url, $request)->assertUnprocessable();
        $this->getJson('/api/mis/applications')->assertOk()->assertJsonPath('data.0.status', 'closure_pending')
            ->assertJsonPath('data.0.can_request_closure', false);

        $this->travelTo(now()->setDate(2027, 3, 1));
        $this->artisan('mis:pay-income')->expectsOutput('MIS payout periods credited: 0.')->assertSuccessful();
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->actingAs($admin, 'admin');
        $this->get(route('admin.mis_applications.index', ['status' => 'closure_pending']))->assertOk()->assertSee('Early closure under review');
        $this->get($details)->assertOk()->assertSee('Approve closure');
        $review = route('admin.mis_applications.review_closure', [$application, $closure]);
        $this->post($review, ['decision' => 'approve'])->assertRedirect($details)->assertSessionHasNoErrors();
        $this->postJson($review, ['decision' => 'approve'])->assertUnprocessable();
        $this->assertDatabaseHas('mis_principal_repayments', [
            'mis_application_id' => $application->id, 'mis_closure_request_id' => $closure,
            'reason' => 'early_closure', 'amount' => 100000, 'paid_at' => null,
        ]);
        $this->get($details)->assertOk()->assertSee('Record repayment');
        $this->artisan('mis:pay-income')->assertSuccessful();
        $this->assertDatabaseCount('mis_payouts', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);

        $repayment = route('admin.mis_applications.record_repayment', $application);
        $this->postJson($repayment, ['transfer_method' => 'bank'])->assertUnprocessable()->assertJsonValidationErrors('transfer_reference');
        $receipt = ['transfer_method' => 'bank', 'transfer_reference' => 'REPAY-123'];
        $this->post($repayment, $receipt)->assertRedirect($details)->assertSessionHasNoErrors();
        $this->postJson($repayment, $receipt)->assertUnprocessable();
        $this->assertDatabaseCount('mis_principal_repayments', 1);

        Sanctum::actingAs($member);
        $this->getJson('/api/mis/applications')->assertOk()->assertJsonPath('data.0.status', 'closed')
            ->assertJsonPath('data.0.latest_closure.status', 'approved')
            ->assertJsonPath('data.0.principal_repayment.transfer_reference', 'REPAY-123');
        $this->assertDatabaseCount('wallet_transactions', 0);
    }

    public function test_rejected_closure_releases_held_payout_and_later_closure_keeps_credits(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31)->setTime(10, 0));
        $sponsor = $this->createMember('sponsor');
        $member = $this->createMember('member', sponsor: $sponsor);
        $admin = $this->createAdmin();
        $application = $this->approveDeposit($member, $admin, $this->activePlan());
        $url = "/api/mis/applications/{$application->id}/closure";

        $this->travelTo(now()->setDate(2027, 2, 28));
        $this->artisan('mis:pay-income')->assertSuccessful();
        Sanctum::actingAs($member);
        $this->postJson($url, ['next_payout_date' => '2027-02-28'])->assertUnprocessable();
        $closure = $this->postJson($url, ['next_payout_date' => '2027-03-31'])->assertCreated()->json('data.id');
        $this->travelTo(now()->setDate(2027, 4, 1));
        $this->artisan('mis:pay-income')->assertSuccessful();
        $this->assertEquals(1250, $member->walletIncomesByKey());

        $this->actingAs($admin, 'admin');
        $review = route('admin.mis_applications.review_closure', [$application, $closure]);
        $this->postJson($review, ['decision' => 'reject'])->assertUnprocessable()->assertJsonValidationErrors('closure_remarks');
        $this->post($review, ['decision' => 'reject', 'closure_remarks' => 'Closure rejected'])->assertRedirect();
        $this->artisan('mis:pay-income')->expectsOutput('MIS payout periods credited: 1.')->assertSuccessful();
        $this->assertEquals(2500, $member->walletIncomesByKey());
        $this->assertEquals(224, $sponsor->walletIncomesByKey());
        $this->assertDatabaseCount('mis_principal_repayments', 0);

        Sanctum::actingAs($member);
        $newClosure = $this->postJson($url, ['next_payout_date' => '2027-04-30'])->assertCreated()->json('data.id');
        $this->actingAs($admin, 'admin');
        $this->postJson($review, ['decision' => 'approve'])->assertUnprocessable();
        $this->post(route('admin.mis_applications.review_closure', [$application, $newClosure]), ['decision' => 'approve'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->travelTo(now()->setDate(2027, 5, 1));
        $this->artisan('mis:pay-income')->expectsOutput('MIS payout periods credited: 0.')->assertSuccessful();
        $this->assertEquals(2500, $member->walletIncomesByKey());
        $this->assertEquals(224, $sponsor->walletIncomesByKey());
    }

    private function approveDeposit(User $member, User $admin, MisPlan $plan): MisApplication
    {
        Sanctum::actingAs($member);
        $id = $this->submitProof($plan)->assertCreated()->json('data.id');
        $this->actingAs($admin, 'admin')->post(route('admin.mis_applications.review', $id), ['decision' => 'approve'])
            ->assertRedirect()->assertSessionHasNoErrors();

        return MisApplication::findOrFail($id);
    }

    private function activePlan(): MisPlan
    {
        return MisPlan::create([
            'name' => 'MIS 1 lakh', 'deposit_amount' => 100000, 'monthly_rate' => '1.25',
            'duration_months' => 12, 'is_active' => true,
        ])->refresh();
    }

    private function createMember(string $name, bool $kycApproved = true, ?User $sponsor = null): User
    {
        $user = User::create([
            'name' => $name, 'email' => "$name@example.test", 'password' => 'unused', 'member_id' => $name,
            'sponsor_id' => $sponsor?->member_id,
        ]);
        if ($kycApproved) {
            DB::table('user_kycs')->insert(['user_id' => $user->id, 'aadhar_status' => 1, 'pan_status' => 1]);
        }

        return $user->refresh();
    }

    private function submitProof(MisPlan $plan, array $overrides = [])
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2cAAAAASUVORK5CYII=');

        return $this->post('/api/mis/applications', array_replace([
            'plan_id' => $plan->id,
            'revision' => $plan->revision,
            'payment_method' => 'UPI',
            'payment_reference' => 'UTR-123',
            'payment_screenshot' => UploadedFile::fake()->createWithContent('payment.png', $png),
        ], $overrides), ['Accept' => 'application/json']);
    }

    private function createAdmin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'unused']);
    }
}
