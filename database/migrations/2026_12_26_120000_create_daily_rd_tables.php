<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_rd_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('duration_months');
            $table->unsignedInteger('minimum_daily_amount');
            $table->unsignedInteger('maximum_daily_amount');
            $table->unsignedInteger('daily_amount_step');
            $table->unsignedInteger('return_basis_points');
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('daily_rd_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('daily_rd_plan_id')->constrained();
            $table->string('plan_name');
            $table->unsignedSmallInteger('duration_months');
            $table->unsignedSmallInteger('installment_count');
            $table->unsignedSmallInteger('approved_count')->default(0);
            $table->unsignedInteger('daily_amount');
            $table->unsignedInteger('contribution_total');
            $table->decimal('maturity_amount', 13, 2);
            $table->string('status')->default('pending_approval');
            $table->date('start_date')->nullable();
            $table->date('maturity_date')->nullable();
            $table->text('admin_remarks')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['status', 'id']);
        });

        Schema::create('daily_rd_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_rd_enrollment_id')->constrained();
            $table->unsignedSmallInteger('installment_number');
            $table->date('due_date');
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->unique(['daily_rd_enrollment_id', 'installment_number'], 'daily_rd_installment_number_unique');
            $table->index(['daily_rd_enrollment_id', 'status', 'due_date'], 'daily_rd_installments_due_index');
        });

        Schema::create('daily_rd_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_rd_installment_id')->constrained();
            $table->string('payment_method');
            $table->string('transaction_reference')->nullable();
            $table->string('proof_path');
            $table->string('status')->default('pending_approval');
            $table->text('admin_remarks')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        foreach ([22 => 2500, 44 => 6000, 66 => 10000] as $months => $return) {
            DB::table('daily_rd_plans')->insert([
                'name' => "{$months}-Month Daily RD",
                'duration_months' => $months,
                'minimum_daily_amount' => 50,
                'maximum_daily_amount' => 1000,
                'daily_amount_step' => 50,
                'return_basis_points' => $return,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_rd_payments');
        Schema::dropIfExists('daily_rd_installments');
        Schema::dropIfExists('daily_rd_enrollments');
        Schema::dropIfExists('daily_rd_plans');
    }
};
