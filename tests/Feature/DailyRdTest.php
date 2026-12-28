<?php

namespace Tests\Feature;

use App\Models\DailyRdEnrollment;
use App\Models\DailyRdPayment;
use App\Models\DailyRdPlan;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DailyRdTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        // This project also relies on a legacy schema outside its migration history.
        $migrations = [
            '2014_10_12_000000_create_users_table',
            '2024_12_31_125938_create_user_payouts_table',
            '2025_02_17_174250_create_wallet_transactions_table',
            '2026_09_23_162946_create_referral_settings_table',
            '2026_09_28_112136_create_user_kycs_table',
            '2026_12_26_120000_create_daily_rd_tables',
        ];
        foreach ($migrations as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        Schema::table('users', function (Blueprint $table) {
            $table->string('member_id')->unique();
            $table->string('sponsor_id')->nullable();
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_blocked')->default(false);
        });

        Storage::fake('local');
    }

    public function test_plan_snapshot_and_daily_schedule_survive_plan_edits(): void
    {
        $admin = $this->user('admin');
        $customer = $this->user('customer');
        $plan = DailyRdPlan::where('duration_months', 66)->firstOrFail();

        Sanctum::actingAs($customer);
        $this->getJson('/api/daily-rd/plans')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin, 'admin')->get(route('admin.daily_rd_plans.index'))
            ->assertOk()->assertSee('66-Month Daily RD');
        $this->get(route('admin.daily_rd_plans.edit', $plan))->assertOk()->assertSee('₹198,000.00');
        $this->post(route('admin.daily_rd_plans.visibility', $plan), ['revision' => 1, 'is_active' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();

        Sanctum::actingAs($customer);
        $this->getJson('/api/daily-rd/plans')->assertOk()
            ->assertJsonPath('data.0.options.0.maturity_amount', '198000.00');
        $request = ['plan_id' => $plan->id, 'revision' => 1, 'daily_amount' => 50];
        $id = $this->postJson('/api/daily-rd/enrollments', $request)
            ->assertCreated()->assertJsonPath('data.installment_count', 1980)->json('data.id');
        $this->postJson('/api/daily-rd/enrollments', $request)->assertUnprocessable();

        $this->actingAs($admin, 'admin')
            ->put(route('admin.daily_rd_plans.update', $plan), [
                'name' => 'Updated plan',
                'duration_months' => 22,
                'minimum_daily_amount' => 50,
                'maximum_daily_amount' => 1000,
                'daily_amount_step' => 50,
                'return_percentage' => 25,
                'revision' => 1,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($plan->fresh()->is_active);

        $this->travelTo(now()->setDate(2027, 8, 31)->setTime(11, 0));
        $approval = route('admin.daily_rd.review', $id);
        $this->post($approval, ['decision' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($approval, ['decision' => 'approve'])->assertUnprocessable();

        $deposit = DailyRdEnrollment::findOrFail($id);
        $this->assertSame('66-Month Daily RD', $deposit->plan_name);
        $this->assertSame('198000.00', $deposit->maturity_amount);
        $this->assertSame('2033-02-28', $deposit->maturity_date);
        $this->assertDatabaseCount('daily_rd_installments', 1980);
        $this->assertSame('2027-08-31', $deposit->installments()->where('installment_number', 1)->value('due_date'));
        $this->assertSame('2027-09-04', $deposit->installments()->where('installment_number', 5)->value('due_date'));
        $this->get(route('admin.daily_rd.show', $id))->assertOk()->assertSee('Installment schedule');

        Sanctum::actingAs($this->user('other'));
        $this->getJson("/api/daily-rd/enrollments/{$id}")->assertNotFound();
    }

    public function test_payment_review_handles_resubmission_and_credits_referral_once(): void
    {
        $sponsor = $this->user('sponsor');
        $customer = $this->user('customer', $sponsor->member_id);
        $admin = $this->user('admin');
        DB::table('referral_settings')->insert(['type' => 'RD', 'level' => 1, 'percentage' => 10]);

        $plan = DailyRdPlan::where('duration_months', 22)->firstOrFail();
        $plan->update(['is_active' => true]);
        $this->travelTo(now()->setDate(2027, 1, 2)->setTime(11, 0));

        Sanctum::actingAs($customer);
        $id = $this->postJson('/api/daily-rd/enrollments', [
            'plan_id' => $plan->id, 'revision' => 1, 'daily_amount' => 50,
        ])->assertCreated()->assertJsonPath('data.maturity_amount', '41250.00')->json('data.id');

        $this->actingAs($admin, 'admin')->post(route('admin.daily_rd.review', $id), ['decision' => 'approve'])
            ->assertRedirect()->assertSessionHasNoErrors();

        Sanctum::actingAs($customer);
        $deposit = DailyRdEnrollment::findOrFail($id);
        $first = $deposit->installments()->where('installment_number', 1)->firstOrFail();
        $second = $deposit->installments()->where('installment_number', 2)->firstOrFail();
        $url = "/api/daily-rd/enrollments/{$id}";
        $this->getJson($url)->assertOk()->assertJsonPath('can_pay', true)->assertJsonCount(30, 'installments.data');
        $this->postProof("{$url}/installments/{$second->id}/pay")->assertUnprocessable();
        $this->postProof("{$url}/installments/{$first->id}/pay")->assertCreated();
        $this->postProof("{$url}/installments/{$first->id}/pay")->assertUnprocessable();
        $firstPayment = DailyRdPayment::firstOrFail();

        $this->travel(1)->day();
        $this->postProof("{$url}/installments/{$second->id}/pay")->assertCreated();
        $this->actingAs($admin, 'admin')->get(route('admin.daily_rd.proof', $firstPayment))->assertOk();
        $this->get(route('admin.daily_rd.payments'))->assertOk()->assertSee('View screenshot');
        $this->post(route('admin.daily_rd.review_payment', $firstPayment), [
            'decision' => 'reject', 'admin_remarks' => 'Screenshot is unclear.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('wallet_transactions', 0);

        Sanctum::actingAs($customer);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('next_installment.latest_payment.admin_remarks', 'Screenshot is unclear.');
        $this->postProof("{$url}/installments/{$first->id}/pay")->assertCreated();
        $resubmission = $first->payments()->latest('id')->firstOrFail();

        $this->actingAs($admin, 'admin')->postJson(route('admin.daily_rd.review_payment', $firstPayment), [
            'decision' => 'approve',
        ])->assertUnprocessable();
        $review = route('admin.daily_rd.review_payment', $resubmission);
        $this->post($review, ['decision' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($review, ['decision' => 'approve'])->assertUnprocessable();
        $this->assertSame(1, $deposit->fresh()->approved_count);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseHas('wallet_transactions', ['user_id' => $sponsor->member_id, 'amount' => 5]);

        $deposit->installments()->where('installment_number', '>', 2)->update(['status' => 'paid']);
        $deposit->update(['approved_count' => $deposit->installment_count - 1]);
        $maturity = $deposit->maturity_date;
        $secondPayment = $second->payments()->firstOrFail();
        $this->post(route('admin.daily_rd.review_payment', $secondPayment), [
            'decision' => 'approve',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('completed', $deposit->fresh()->status);
        $this->assertSame($maturity, $deposit->fresh()->maturity_date);
    }

    private function user(string $memberId, ?string $sponsorId = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => $memberId,
            'email' => "{$memberId}@example.test",
            'password' => 'unused',
            'member_id' => $memberId,
            'sponsor_id' => $sponsorId,
        ]);
        DB::table('user_kycs')->insert(['user_id' => $id, 'aadhar_status' => 1, 'pan_status' => 1]);

        return User::findOrFail($id);
    }

    private function postProof(string $url)
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2cAAAAASUVORK5CYII=');

        return $this->post($url, [
            'payment_method' => 'UPI',
            'payment_screenshot' => UploadedFile::fake()->createWithContent('payment.png', $png),
        ], ['Accept' => 'application/json']);
    }
}
