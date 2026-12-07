<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        Schema::table('settings', function (Blueprint $table) {
            if (! Schema::hasColumn('settings', 'central_setting_id')) {
                $table->unsignedBigInteger('central_setting_id')->nullable()->index()->after('website_id');
            }
            if (! Schema::hasColumn('settings', 'type')) {
                $table->string('type', 32)->default('string')->after('setting_value');
            }
            if (! Schema::hasColumn('settings', 'group')) {
                $table->string('group', 64)->default('general')->after('type');
            }
            if (! Schema::hasColumn('settings', 'is_public')) {
                $table->boolean('is_public')->default(true)->after('group');
            }
            if (! Schema::hasColumn('settings', 'source')) {
                $table->string('source', 24)->default('central')->index()->after('is_public');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $columns = array_values(array_filter([
            Schema::hasColumn('settings', 'central_setting_id') ? 'central_setting_id' : null,
            Schema::hasColumn('settings', 'type') ? 'type' : null,
            Schema::hasColumn('settings', 'group') ? 'group' : null,
            Schema::hasColumn('settings', 'is_public') ? 'is_public' : null,
            Schema::hasColumn('settings', 'source') ? 'source' : null,
        ]));

        if (! empty($columns)) {
            Schema::table('settings', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
