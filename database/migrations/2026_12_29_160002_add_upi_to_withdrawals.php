<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('withdrawal_upi_id')->nullable();
        });
        Schema::table('user_payouts', function (Blueprint $table) {
            $table->text('withdrawal_upi_id')->nullable();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('user_payouts')->whereNotNull('withdrawal_upi_id')->exists()
            || \Illuminate\Support\Facades\DB::table('users')->whereNotNull('withdrawal_upi_id')->exists()) {
            throw new \RuntimeException('Rolling back would remove saved UPI destinations.');
        }

        Schema::table('user_payouts', function (Blueprint $table) {
            $table->dropColumn('withdrawal_upi_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('withdrawal_upi_id');
        });
    }
};
