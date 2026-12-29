<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProspectAssetController;
use App\Http\Controllers\WidgetController;
use App\Models\Tenant;
use Illuminate\Support\Facades\Route;

// Public Valtora AaaS Landing Page
Route::get('/', function () {
    $tenants = Tenant::orderByRaw("CASE WHEN status = 'live' THEN 0 ELSE 1 END")->get();

    return view('landing', [
        'tenantCount' => $tenants->count(),
        'liveRevenue' => (float) \App\Models\RevenueAttribution::sum('amount'),
        'activeConversations' => \App\Models\Conversation::count(),
        'tenants' => $tenants,
    ]);
})->name('landing');

// Custom Dark Authentication
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Embeddable Website Sales Concierge Widget JS
Route::get('/widget/{tenant:slug}.js', [WidgetController::class, 'script'])->name('widget.script');

// Public Proactive Value-First Preview, Audit & Tracked CTA Redirects (A/B Engine)
Route::get('/p/{token}', [ProspectAssetController::class, 'showPreview'])->name('public.preview');
Route::get('/a/{token}', [ProspectAssetController::class, 'showAudit'])->name('public.audit');
Route::get('/g/{token}/{action}', [ProspectAssetController::class, 'trackClick'])->name('public.asset.click');
Route::get('/media/preview/{folder}/{file}', [ProspectAssetController::class, 'servePreviewMedia'])
    ->where(['folder' => '[a-z0-9_-]+', 'file' => '[a-z0-9._-]+'])
    ->name('public.preview.media');

// Authenticated Valtora Control Center
Route::middleware('auth')->prefix('app')->name('app.')->group(function () {
    Route::post('/tenant/switch', [DashboardController::class, 'switchTenant'])->name('tenant.switch');
    Route::get('/', [DashboardController::class, 'overview'])->name('overview');

    Route::get('/leads', [DashboardController::class, 'leads'])->name('leads');
    Route::post('/leads', [DashboardController::class, 'storeLead'])->name('leads.store');
    Route::post('/leads/import', [DashboardController::class, 'importLeadsCsv'])->name('leads.import');
    Route::post('/leads/discover', [DashboardController::class, 'runDiscoveryBatch'])->name('leads.discover');
    Route::post('/leads/{lead}/score', [DashboardController::class, 'scoreLead'])->name('leads.score');
    Route::post('/leads/{lead}/generate-asset', [DashboardController::class, 'generateLeadAsset'])->name('leads.generate-asset');
    Route::post('/leads/{lead}/enroll-followup', [DashboardController::class, 'enrollLeadFollowup'])->name('leads.enroll-followup');
    Route::post('/leads/{lead}/toggle-optout', [DashboardController::class, 'toggleLeadOptOut'])->name('leads.toggle-optout');
    Route::post('/followups/run', [DashboardController::class, 'runFollowups'])->name('followups.run');
    Route::post('/followups/{sequence}/cancel', [DashboardController::class, 'cancelFollowup'])->name('followups.cancel');
    Route::post('/approvals/approve-all', [DashboardController::class, 'approveAllPending'])->name('approvals.approve-all');
    Route::post('/approvals/{approval}', [DashboardController::class, 'handleApproval'])->name('approvals.handle');

    Route::get('/inbox', [DashboardController::class, 'inbox'])->name('inbox');
    Route::post('/inbox/simulate', [DashboardController::class, 'simulateInbound'])->name('inbox.simulate');
    Route::post('/inbox/poll-email', [DashboardController::class, 'pollEmailReplies'])->name('inbox.poll-email');
    Route::post('/inbox/{conversation}/reply', [DashboardController::class, 'sendHumanReply'])->name('inbox.reply');
    Route::post('/inbox/{conversation}/toggle-autopilot', [DashboardController::class, 'toggleAutopilot'])->name('inbox.toggle');

    Route::get('/brain', [DashboardController::class, 'brain'])->name('brain');
    Route::post('/brain', [DashboardController::class, 'updateBrain'])->name('brain.update');
    Route::post('/brain/auto-study', [DashboardController::class, 'autoStudyBrain'])->name('brain.auto-study');

    Route::get('/webhooks', [DashboardController::class, 'webhooks'])->name('webhooks');
    Route::post('/webhooks/rotate', [DashboardController::class, 'rotateWebhookSecret'])->name('webhooks.rotate');
    Route::post('/webhooks/simulate', [DashboardController::class, 'simulateWebhook'])->name('webhooks.simulate');

    Route::get('/activity', [DashboardController::class, 'activity'])->name('activity');
    Route::post('/activity/digest', [DashboardController::class, 'sendDigest'])->name('activity.digest');

    Route::get('/settings', [DashboardController::class, 'settings'])->name('settings');
    Route::post('/settings', [DashboardController::class, 'updateSettings'])->name('settings.update');
    Route::post('/settings/global', [DashboardController::class, 'updateGlobalSettings'])->name('settings.global');
    Route::post('/settings/test-sms', [DashboardController::class, 'testSms'])->name('settings.test-sms');
    Route::post('/settings/test-email', [DashboardController::class, 'testEmail'])->name('settings.test-email');
    Route::get('/settings/email-preview', [DashboardController::class, 'previewEmail'])->name('settings.email-preview');
    Route::post('/settings/reset-demo', [DashboardController::class, 'resetDemoData'])->name('settings.reset-demo');
    Route::post('/tenants', [DashboardController::class, 'storeTenant'])->name('tenants.store');
});
