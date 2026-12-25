<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->string('category', 32)->index();
            $table->string('channel', 32)->nullable();
            $table->string('title', 180);
            $table->text('details')->nullable();
            $table->string('status', 24)->default('success')->index();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('sender_api_url', 255)->nullable()->after('whatsapp_verify_token');
            $table->text('sender_api_key')->nullable()->after('sender_api_url');
            $table->string('sender_id', 32)->nullable()->after('sender_api_key');
            $table->string('founder_alert_phone', 40)->nullable()->after('sender_id');
            $table->string('founder_alert_email', 180)->nullable()->after('founder_alert_phone');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'sender_api_url',
                'sender_api_key',
                'sender_id',
                'founder_alert_phone',
                'founder_alert_email',
            ]);
        });

        Schema::dropIfExists('agent_activities');
    }
};
