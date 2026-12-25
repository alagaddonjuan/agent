<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->text('gemini_api_key')->nullable();
            $table->string('ai_model_fast', 64)->default('gemini-3.6-flash');
            $table->string('ai_model_reasoning', 64)->default('gemini-3.6-flash');
            $table->string('at_username', 64)->nullable()->default('q4gl-ml');
            $table->text('at_api_key')->nullable();
            $table->string('at_api_url', 255)->nullable()->default('https://api.africastalking.com/version1/messaging');
            $table->string('at_sender_transactional', 32)->nullable();
            $table->string('at_sender_promotional', 32)->nullable();
            $table->string('whatsapp_waba_id', 64)->nullable();
            $table->string('whatsapp_phone_number_id', 64)->nullable();
            $table->string('whatsapp_display_number', 32)->nullable()->default('+2349045936806');
            $table->text('whatsapp_access_token')->nullable();
            $table->string('whatsapp_verify_token', 128)->nullable()->default('q4i_global_verify_2026');
            $table->string('founder_alert_phone', 40)->nullable();
            $table->string('founder_alert_email', 180)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
