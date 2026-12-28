<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LoanEligibilityTest extends TestCase
{
    private int $levelOne;
    private int $levelTwo;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_09_19_145957_create_loan_types_table',
            '2026_09_19_150015_create_user_loans_table',
            '2026_09_28_112136_create_user_kycs_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('member_id')->unique();
            $table->string('sponsor_id')->nullable();
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_blocked')->default(false);
        });

        $this->levelOne = $this->legacyLoan('Level 1 Loan', 5000, 3);
        $this->levelTwo = $this->legacyLoan('Level 2 Loan', 10000, 25);
        (require database_path('migrations/2026_12_28_120000_add_team_requirements_to_loan_types.php'))->up();
    }

    public function test_loan_list_and_requests_enforce_the_same_direct_and_team_requirements(): void
    {
        $borrower = $this->member('borrower');
        DB::table('user_kycs')->insert(['user_id' => $borrower, 'aadhar_status' => 1, 'pan_status' => 1]);
        Sanctum::actingAs(User::findOrFail($borrower));

        $this->getJson('/api/loans/public')->assertOk()
            ->assertJsonPath('data.0.required_direct_users', 5)
            ->assertJsonPath('data.0.required_team_users', null)
            ->assertJsonPath('data.1.required_direct_users', 5)
            ->assertJsonPath('data.1.required_team_users', 25);

        for ($index = 1; $index <= 4; $index++) {
            $this->member("direct-{$index}", 'borrower');
        }
        $fifthDirect = $this->member('direct-5', 'borrower', false);
        $this->member('unpaid-downline', 'direct-1', false);

        for ($index = 1; $index <= 21; $index++) {
            $this->member("downline-{$index}", 'unpaid-downline');
        }

        $this->getJson('/api/loans/available')->assertOk()
            ->assertJsonPath('data.0.is_eligible', false)
            ->assertJsonPath('data.1.is_eligible', false)
            ->assertJsonPath('data.1.user_directs_count', 4)
            ->assertJsonPath('data.1.user_team_count', 25);
        $this->applyFor($this->levelOne)->assertStatus(400);
        $this->applyFor($this->levelTwo)->assertStatus(400)
            ->assertJsonPath('message', 'You need at least 5 active direct referrals for this loan.');

        DB::table('users')->where('id', $fifthDirect)->update(['is_paid' => 1]);
        DB::table('users')->whereIn('member_id', ['downline-20', 'downline-21'])->update(['is_paid' => 0]);
        $this->getJson('/api/loans/available')->assertOk()
            ->assertJsonPath('data.0.is_eligible', true)
            ->assertJsonPath('data.1.is_eligible', false)
            ->assertJsonPath('data.1.user_team_count', 24);
        $this->applyFor($this->levelOne)->assertOk();
        $this->applyFor($this->levelTwo)->assertStatus(400)
            ->assertJsonPath('message', 'You do not meet the active team requirement for this loan.');

        DB::table('users')->where('member_id', 'downline-20')->update(['is_paid' => 1]);
        $this->getJson('/api/loans/available')->assertOk()
            ->assertJsonPath('data.1.is_eligible', true)
            ->assertJsonPath('data.1.user_directs_count', 5)
            ->assertJsonPath('data.1.user_team_count', 25);
        $this->applyFor($this->levelTwo)->assertOk();
    }

    public function test_admin_sets_the_team_target_for_higher_loans(): void
    {
        $admin = User::findOrFail($this->member('admin'));
        $this->actingAs($admin, 'admin');
        $url = route('admin.loan_types.update', $this->levelTwo);
        $form = [
            'name' => 'Level 2 Loan',
            'level' => 2,
            'loan_amount' => 10000,
            'emi_amount' => 1000,
            'total_emis' => 12,
            'status' => 'on',
        ];

        $this->putJson($url, $form)->assertUnprocessable()->assertJsonValidationErrors('required_team_users');
        $this->put($url, $form + ['required_team_users' => 30, 'required_direct_users' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->getJson('/api/loans/public')->assertOk()
            ->assertJsonPath('data.1.required_team_users', 30)
            ->assertJsonPath('data.1.required_direct_users', 5);

        $form['level'] = 1;
        $form['name'] = 'Starter loan';
        $this->put($url, $form + ['required_team_users' => 30])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('loan_types', ['id' => $this->levelTwo, 'level' => 1, 'required_team_users' => null]);
    }

    private function legacyLoan(string $name, int $amount, int $directs): int
    {
        return DB::table('loan_types')->insertGetId([
            'name' => $name,
            'loan_amount' => $amount,
            'emi_amount' => 1000,
            'total_emis' => 12,
            'required_direct_users' => $directs,
        ]);
    }

    private function member(string $memberId, ?string $sponsorId = null, bool $paid = true): int
    {
        return DB::table('users')->insertGetId([
            'name' => $memberId,
            'email' => "{$memberId}@example.test",
            'password' => 'unused',
            'member_id' => $memberId,
            'sponsor_id' => $sponsorId,
            'is_paid' => $paid,
        ]);
    }

    private function applyFor(int $loanType): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/loans/request', ['loan_type_id' => $loanType]);
    }
}
