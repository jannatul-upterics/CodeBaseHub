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
        Schema::table('websites', function (Blueprint $table) {
            $table->string('sync_token_hash', 64)->nullable()->after('last_provisioning_attempt_at');
            $table->string('sync_token_prefix', 24)->nullable()->after('sync_token_hash');
            $table->timestamp('sync_token_created_at')->nullable()->after('sync_token_prefix');
            $table->string('sync_status', 24)->default('pending')->after('sync_token_created_at');
            $table->timestamp('last_synced_at')->nullable()->after('sync_status');
            $table->text('last_sync_error')->nullable()->after('last_synced_at');
            $table->json('last_sync_summary')->nullable()->after('last_sync_error');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn([
                'sync_token_hash',
                'sync_token_prefix',
                'sync_token_created_at',
                'sync_status',
                'last_synced_at',
                'last_sync_error',
                'last_sync_summary',
            ]);
        });
    }
};
