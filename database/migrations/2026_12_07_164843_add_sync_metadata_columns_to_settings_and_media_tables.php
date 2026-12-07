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
        Schema::table('settings', function (Blueprint $table) {
            $table->string('type', 32)->default('string')->after('setting_value');
            $table->string('group', 64)->default('general')->index()->after('type');
            $table->boolean('is_public')->default(true)->index()->after('group');
        });

        Schema::table('media', function (Blueprint $table) {
            $table->string('original_name')->nullable()->after('file_name');
            $table->string('disk', 32)->default('public')->after('file_path');
            $table->text('caption')->nullable()->after('alt_text');
            $table->string('collection', 64)->default('default')->index()->after('caption');
            $table->string('model_type')->nullable()->after('collection');
            $table->unsignedBigInteger('model_id')->nullable()->after('model_type');
            $table->index(['model_type', 'model_id'], 'idx_media_model');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['type', 'group', 'is_public']);
        });

        Schema::table('media', function (Blueprint $table) {
            $table->dropIndex('idx_media_model');
            $table->dropColumn([
                'original_name',
                'disk',
                'caption',
                'collection',
                'model_type',
                'model_id',
            ]);
        });
    }
};
