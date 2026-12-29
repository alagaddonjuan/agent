<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->text('apify_api_token')->nullable()->after('google_places_api_key');
        });

        Schema::table('prospect_assets', function (Blueprint $table) {
            $table->string('slug', 48)->nullable()->unique()->after('token');
        });
    }

    public function down(): void
    {
        Schema::table('prospect_assets', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });

        Schema::table('platform_settings', function (Blueprint $table) {
            $table->dropColumn('apify_api_token');
        });
    }
};
