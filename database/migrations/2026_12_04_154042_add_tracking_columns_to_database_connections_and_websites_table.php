<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('website_database_connections', function (Blueprint $table) {
            $table->timestamp('last_tested_at')->nullable()->after('password');
            $table->string('last_test_status', 20)->nullable()->after('last_tested_at');
            $table->text('last_test_message')->nullable()->after('last_test_status');
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->timestamp('last_provisioning_attempt_at')->nullable()->after('provisioning_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('website_database_connections', function (Blueprint $table) {
            $table->dropColumn(['last_tested_at', 'last_test_status', 'last_test_message']);
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn('last_provisioning_attempt_at');
        });
    }
};
