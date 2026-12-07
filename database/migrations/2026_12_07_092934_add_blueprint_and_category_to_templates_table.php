<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add reversible category and structured section_blueprint JSON columns to templates.
     */
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            if (! Schema::hasColumn('templates', 'category')) {
                $table->string('category', 60)->nullable()->after('slug');
            }

            if (! Schema::hasColumn('templates', 'section_blueprint')) {
                $table->json('section_blueprint')->nullable()->after('version');
            }
        });
    }

    /**
     * Reverse the schema additions cleanly.
     */
    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            if (Schema::hasColumn('templates', 'section_blueprint')) {
                $table->dropColumn('section_blueprint');
            }

            if (Schema::hasColumn('templates', 'category')) {
                $table->dropColumn('category');
            }
        });
    }
};
