<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('company_user')->where('role', 'owner')->update(['role' => 'admin']);
        DB::table('company_user')->where('role', 'cashier')->update(['role' => 'user']);

        Schema::table('users', function (Blueprint $table) {
            // Set for accounts that may found their first company.
            $table->boolean('can_create_companies')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('can_create_companies');
        });

        DB::table('company_user')->where('role', 'admin')->update(['role' => 'owner']);
        DB::table('company_user')->where('role', 'user')->update(['role' => 'cashier']);
    }
};
