<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_payouts', function (Blueprint $table) {
            $table->foreignId('withdrawal_transaction_id')->nullable()->unique()->constrained('transactions')->nullOnDelete();
            $table->uuid('withdrawal_request_key')->nullable()->unique();
            $table->string('withdrawal_bank_reference', 100)->nullable()->unique();
            $table->decimal('withdrawal_admin_rate', 5, 2)->nullable();
            $table->decimal('withdrawal_tds_rate', 5, 2)->nullable();
            $table->text('withdrawal_bank')->nullable();
            $table->string('rejection_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_payouts', function (Blueprint $table) {
            $table->dropForeign(['withdrawal_transaction_id']);
            $table->dropUnique(['withdrawal_transaction_id']);
            $table->dropUnique(['withdrawal_request_key']);
            $table->dropUnique(['withdrawal_bank_reference']);
            $table->dropColumn([
                'withdrawal_transaction_id', 'withdrawal_request_key', 'withdrawal_bank_reference', 'withdrawal_admin_rate',
                'withdrawal_tds_rate', 'withdrawal_bank', 'rejection_reason',
            ]);
        });
    }
};
