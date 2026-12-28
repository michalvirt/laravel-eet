<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eet_transactions', function (Blueprint $table) {
            // dat_prij of a confirmation or dat_odmit of an error answer.
            $table->timestamp('server_time')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('eet_transactions', function (Blueprint $table) {
            $table->dropColumn('server_time');
        });
    }
};
