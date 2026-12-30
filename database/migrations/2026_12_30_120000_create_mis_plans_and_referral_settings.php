<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mis_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->unsignedInteger('deposit_amount');
            $table->decimal('monthly_rate', 9, 6);
            $table->unsignedSmallInteger('duration_months');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        $now = now();
        $settings = [];
        foreach ([1 => '9.00', 2 => '2.50', 3 => '1.50', 4 => '1.00', 5 => '0.50', 6 => '0.50'] as $level => $rate) {
            $settings[] = [
                'type' => 'MIS',
                'level' => $level,
                'percentage' => $rate,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('referral_settings')->insertOrIgnore($settings);
    }

    public function down(): void
    {
        DB::table('referral_settings')->where('type', 'MIS')->delete();
        Schema::dropIfExists('mis_plans');
    }
};
