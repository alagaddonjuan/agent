<?php

use App\Http\Controllers\ApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Q4I Product Lifecycle Webhook Receiver (HMAC-SHA256 verified)
    Route::post('/webhooks/{tenant:slug}', [ApiController::class, 'receiveWebhook'])->name('api.webhooks.receive');

    // Meta WhatsApp Business Cloud API
    Route::get('/whatsapp/webhook', [ApiController::class, 'verifyWhatsApp'])->name('api.whatsapp.verify');
    Route::post('/whatsapp/webhook', [ApiController::class, 'receiveWhatsApp'])->name('api.whatsapp.receive');

    // Embeddable Web Concierge Widget API
    Route::post('/widget/{tenant:slug}/message', [ApiController::class, 'widgetMessage'])->name('api.widget.message');
    Route::options('/widget/{tenant:slug}/message', function () {
        return response('', 204)->withHeaders([
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type',
        ]);
    });

    // Future CRM.q4iltd.com Provisioning & Billing API
    Route::prefix('crm')->group(function () {
        Route::get('/tenants', [ApiController::class, 'crmListTenants'])->name('api.crm.tenants.index');
        Route::post('/tenants', [ApiController::class, 'crmCreateTenant'])->name('api.crm.tenants.store');
        Route::get('/tenants/{tenant:slug}/summary', [ApiController::class, 'crmTenantSummary'])->name('api.crm.tenants.summary');
    });
});
