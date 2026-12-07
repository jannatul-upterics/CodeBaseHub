<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('website_theme_settings')) {
            Schema::create('website_theme_settings', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('website_id')->nullable()->index();
                $table->unsignedBigInteger('theme_id')->nullable()->index();
                $table->unsignedBigInteger('central_theme_setting_id')->nullable()->index();
                $table->string('theme_slug', 64)->nullable();
                $table->string('theme_name', 120)->nullable();
                $table->string('theme_type', 32)->nullable();
                $table->string('setting_key')->index();
                $table->longText('setting_value')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('website_theme_settings');
    }
};
