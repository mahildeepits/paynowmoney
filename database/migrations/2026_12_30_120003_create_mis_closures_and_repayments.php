<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mis_closure_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mis_application_id')->constrained();
            $table->date('unpaid_payout_date');
            $table->string('status', 20)->default('pending');
            $table->text('admin_remarks')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mis_principal_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mis_application_id')->unique()->constrained();
            $table->foreignId('mis_closure_request_id')->nullable()->unique()->constrained();
            $table->string('reason', 20);
            $table->unsignedInteger('amount');
            $table->string('transfer_method', 20)->nullable();
            $table->string('transfer_reference', 100)->nullable()->unique();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('mis_closure_requests')->exists() || DB::table('mis_principal_repayments')->exists()) {
            throw new RuntimeException('MIS closure and repayment records cannot be discarded once created.');
        }

        Schema::dropIfExists('mis_principal_repayments');
        Schema::dropIfExists('mis_closure_requests');
    }
};
