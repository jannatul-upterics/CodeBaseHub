<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('media')) {
            return;
        }

        Schema::table('media', function (Blueprint $table) {
            if (! Schema::hasColumn('media', 'central_media_id')) {
                $table->unsignedBigInteger('central_media_id')->nullable()->index()->after('website_id');
            }
            if (! Schema::hasColumn('media', 'original_name')) {
                $table->string('original_name')->nullable()->after('file_name');
            }
            if (! Schema::hasColumn('media', 'disk')) {
                $table->string('disk', 32)->default('public')->after('file_path');
            }
            if (! Schema::hasColumn('media', 'caption')) {
                $table->text('caption')->nullable()->after('alt_text');
            }
            if (! Schema::hasColumn('media', 'collection')) {
                $table->string('collection', 64)->default('default')->after('caption');
            }
            if (! Schema::hasColumn('media', 'model_type')) {
                $table->string('model_type')->nullable()->after('collection');
            }
            if (! Schema::hasColumn('media', 'model_id')) {
                $table->unsignedBigInteger('model_id')->nullable()->after('model_type');
            }
            if (! Schema::hasColumn('media', 'public_url')) {
                $table->string('public_url')->nullable()->after('model_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('media')) {
            return;
        }

        $columns = array_values(array_filter([
            Schema::hasColumn('media', 'central_media_id') ? 'central_media_id' : null,
            Schema::hasColumn('media', 'original_name') ? 'original_name' : null,
            Schema::hasColumn('media', 'disk') ? 'disk' : null,
            Schema::hasColumn('media', 'caption') ? 'caption' : null,
            Schema::hasColumn('media', 'collection') ? 'collection' : null,
            Schema::hasColumn('media', 'model_type') ? 'model_type' : null,
            Schema::hasColumn('media', 'model_id') ? 'model_id' : null,
            Schema::hasColumn('media', 'public_url') ? 'public_url' : null,
        ]));

        if (! empty($columns)) {
            Schema::table('media', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
