<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->text('google_places_api_key')->nullable()->after('whatsapp_verify_token');
            $table->boolean('auto_discovery_enabled')->default(false)->after('founder_alert_email');
            $table->boolean('auto_followup_enabled')->default(true)->after('auto_discovery_enabled');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->json('discovery_queries')->nullable()->after('product_brain');
            $table->json('discovery_cities')->nullable()->after('discovery_queries');
            $table->boolean('auto_discovery_enabled')->default(false)->after('discovery_cities');
            $table->boolean('auto_followup_enabled')->default(true)->after('auto_discovery_enabled');
            $table->string('followup_mode', 24)->default('approval_queue')->after('auto_followup_enabled');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->boolean('opted_out')->default(false)->after('escalated_to_human');
            $table->string('website_url', 255)->nullable()->after('social_handle');
            $table->string('place_id', 120)->nullable()->index()->after('website_url');
        });

        Schema::create('followup_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('step_number');
            $table->string('channel', 24);
            $table->string('status', 24)->default('pending');
            $table->timestamp('scheduled_at')->index();
            $table->timestamp('sent_at')->nullable();
            $table->text('message_body')->nullable();
            $table->string('cancel_reason', 120)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'scheduled_at']);
            $table->index(['lead_id', 'step_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('followup_sequences');

        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['place_id']);
            $table->dropColumn(['opted_out', 'website_url', 'place_id']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'discovery_queries',
                'discovery_cities',
                'auto_discovery_enabled',
                'auto_followup_enabled',
                'followup_mode',
            ]);
        });

        Schema::table('platform_settings', function (Blueprint $table) {
            $table->dropColumn([
                'google_places_api_key',
                'auto_discovery_enabled',
                'auto_followup_enabled',
            ]);
        });
    }
};
