<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_bank_details', function (Blueprint $table) {
            $table->string('account_number', 34)->nullable()->change();
        });
    }

    public function down(): void
    {
        throw new \RuntimeException('Converting account numbers back to numeric storage can discard digits.');
    }
};
