<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 100)->unique();
            $table->string('product_url', 255);
            $table->string('status', 20)->default('sandbox')->index();
            $table->string('currency', 10)->default('NGN');
            $table->string('external_crm_id', 100)->nullable()->index();
            $table->decimal('monthly_price_ngn', 12, 2)->default(0);
            $table->string('webhook_secret', 128);
            $table->string('whatsapp_phone_number_id', 64)->nullable()->index();
            $table->string('whatsapp_waba_id', 64)->nullable();
            $table->string('whatsapp_display_number', 32)->nullable();
            $table->text('whatsapp_access_token')->nullable();
            $table->string('whatsapp_verify_token', 128)->nullable();
            $table->unsignedInteger('daily_outbound_cap')->default(40);
            $table->string('ai_model_fast', 64)->default('gemini-3.6-flash');
            $table->string('ai_model_reasoning', 64)->default('gemini-3.6-flash');
            $table->text('gemini_api_key')->nullable();
            $table->json('product_brain');
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('external_user_id', 100)->nullable()->index();
            $table->string('name', 150);
            $table->string('business_name', 180)->nullable();
            $table->string('phone', 40)->nullable()->index();
            $table->string('email', 180)->nullable()->index();
            $table->string('social_handle', 120)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('source', 40)->default('manual');
            $table->string('stage', 40)->default('discovered')->index();
            $table->string('ai_grade', 4)->nullable();
            $table->unsignedTinyInteger('ai_score')->default(0);
            $table->text('ai_reasoning')->nullable();
            $table->text('draft_pitch')->nullable();
            $table->text('wa_handoff_url')->nullable();
            $table->string('attribution_ref', 100)->nullable()->index();
            $table->boolean('autopilot_enabled')->default(true);
            $table->boolean('escalated_to_human')->default(false);
            $table->decimal('attributed_revenue', 14, 2)->default(0);
            $table->json('metadata')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'stage']);
            $table->index(['tenant_id', 'ai_grade']);
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->string('channel', 30)->default('whatsapp');
            $table->string('status', 30)->default('ai_active')->index();
            $table->string('external_thread_id', 120)->nullable()->index();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('window_expires_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('direction', 16);
            $table->string('sender_type', 24);
            $table->text('body');
            $table->string('media_type', 32)->nullable();
            $table->text('media_url')->nullable();
            $table->json('ai_metadata')->nullable();
            $table->string('external_message_id', 120)->nullable()->index();
            $table->string('delivery_status', 24)->default('sent');
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('approval_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->string('type', 40);
            $table->string('channel', 30)->default('whatsapp');
            $table->string('title', 180);
            $table->text('draft_content');
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('idempotency_key', 128);
            $table->string('event_type', 80)->index();
            $table->string('attribution_ref', 100)->nullable();
            $table->json('payload');
            $table->string('status', 24)->default('processed');
            $table->string('action_taken', 255)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key']);
        });

        Schema::create('revenue_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('webhook_event_id')->nullable()->constrained('webhook_events')->nullOnDelete();
            $table->string('external_order_id', 100);
            $table->decimal('amount', 14, 2);
            $table->decimal('platform_fee', 14, 2)->default(0);
            $table->string('currency', 10)->default('NGN');
            $table->string('campaign_ref', 100)->nullable()->index();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['tenant_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenue_attributions');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('approval_items');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('tenants');
    }
};
