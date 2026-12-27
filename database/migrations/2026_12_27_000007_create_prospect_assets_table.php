<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('outreach_strategy', 24)->default('ab_auto')->after('followup_mode');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->string('outreach_variant', 24)->nullable()->index()->after('attribution_ref');
        });

        Schema::create('prospect_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('token', 16)->unique();
            $table->string('variant', 24)->index();
            $table->string('source_url', 255)->nullable();
            $table->string('source_platform', 60)->nullable();
            $table->unsignedTinyInteger('audit_score')->nullable();
            $table->json('findings')->nullable();
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('cta_clicks_count')->default(0);
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'variant']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospect_assets');

        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['outreach_variant']);
            $table->dropColumn('outreach_variant');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('outreach_strategy');
        });
    }
};
