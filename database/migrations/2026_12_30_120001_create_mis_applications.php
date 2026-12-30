<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mis_plans', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1);
        });

        Schema::create('mis_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mis_plan_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('plan_name', 120);
            $table->unsignedInteger('deposit_amount');
            $table->decimal('monthly_rate', 9, 6);
            $table->unsignedInteger('monthly_income');
            $table->unsignedSmallInteger('duration_months');
            $table->string('payment_method', 20);
            $table->string('payment_reference', 100);
            $table->string('payment_reference_claim', 100)->nullable();
            $table->unique(['payment_method', 'payment_reference_claim'], 'mis_payment_reference_claim_unique');
            $table->string('proof_path');
            $table->string('status', 20)->default('pending_approval')->index();
            $table->text('admin_remarks')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->date('start_date')->nullable();
            $table->date('first_payout_date')->nullable();
            $table->date('maturity_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mis_applications');
        Schema::table('mis_plans', function (Blueprint $table) {
            $table->dropColumn('revision');
        });
    }
};
