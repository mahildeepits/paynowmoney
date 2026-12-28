<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_types', function (Blueprint $table) {
            $table->unsignedInteger('level')->default(1);
            $table->unsignedInteger('required_team_users')->nullable();
        });

        DB::table('loan_types')->chunkById(100, function ($loans) {
            foreach ($loans as $loan) {
                $level = (float) $loan->loan_amount === 5000.0 ? 1 : 2;
                if (preg_match('/\blevel[\s_-]*([1-9]\d*)\b/i', $loan->name, $matches)) {
                    $level = (int) $matches[1];
                }

                DB::table('loan_types')->where('id', $loan->id)->update([
                    'level' => $level,
                    'required_team_users' => $level > 1 ? $loan->required_direct_users : null,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('loan_types', function (Blueprint $table) {
            $table->dropColumn(['level', 'required_team_users']);
        });
    }
};
