<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            // The original payout columns have six whole-rupee digits. MIS plan amounts can have ten.
            $columns = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->where('TABLE_NAME', 'user_payouts')
                ->whereIn('COLUMN_NAME', ['amount', 'net_amount'])
                ->whereRaw('NUMERIC_PRECISION - NUMERIC_SCALE < 10')
                ->pluck('NUMERIC_SCALE', 'COLUMN_NAME');

            if ($columns->isNotEmpty()) {
                Schema::table('user_payouts', function (Blueprint $table) use ($columns) {
                    foreach ($columns as $name => $scale) {
                        $table->decimal($name, 10 + $scale, $scale)->default(0)->change();
                    }
                });
            }
        }

        Schema::create('mis_referral_schedules', function (Blueprint $table) {
            $table->id();
            $table->date('effective_on')->unique();
            $table->json('percentages');
            $table->timestamps();
        });

        $rates = DB::table('referral_settings')->where('type', 'MIS')->pluck('percentage', 'level')->all();
        DB::table('mis_referral_schedules')->insert([
            'effective_on' => '1970-01-01',
            'percentages' => json_encode(array_replace(array_fill_keys(range(1, 6), 0), $rates), JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('mis_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mis_application_id')->constrained();
            $table->unsignedSmallInteger('period');
            $table->date('due_date');
            $table->unsignedInteger('member_income');
            $table->timestamps();
            $table->unique(['mis_application_id', 'period']);
        });

        Schema::create('mis_payout_credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mis_payout_id')->constrained();
            $table->unsignedTinyInteger('level');
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->unsignedInteger('amount');
            $table->string('status', 20);
            $table->foreignId('wallet_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->unique(['mis_payout_id', 'level']);
        });

        Schema::table('mis_applications', function (Blueprint $table) {
            $table->date('next_payout_date')->nullable()->index();
        });

        DB::table('mis_applications')->where('status', 'active')
            ->update(['next_payout_date' => DB::raw('first_payout_date')]);
    }

    public function down(): void
    {
        if (DB::table('mis_payouts')->exists()) {
            throw new RuntimeException('The MIS payout history cannot be rolled back after wallet credits have posted.');
        }

        Schema::table('mis_applications', function (Blueprint $table) {
            $table->dropIndex(['next_payout_date']);
            $table->dropColumn('next_payout_date');
        });

        Schema::dropIfExists('mis_payout_credits');
        Schema::dropIfExists('mis_payouts');
        Schema::dropIfExists('mis_referral_schedules');
    }
};
