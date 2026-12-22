<?php

use App\Http\Controllers\AgencyWorkbenchController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandCatalogController;
use App\Http\Controllers\BrandMemoryController;
use App\Http\Controllers\OrchestratorDelegationController;
use App\Http\Controllers\PlatformAccountController;
use App\Http\Controllers\ProviderSettingsController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DraftController;
use App\Http\Controllers\DraftPosterController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LinkedInController;
use App\Http\Controllers\PublicationController;
use App\Http\Controllers\SafetyController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [HealthController::class, 'public'])->name('health');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});

// Callback checks the authenticated owner in the controller to avoid persisting a guest's OAuth code as the intended URL.
Route::get('/linkedin/callback', [LinkedInController::class, 'callback'])->name('linkedin.callback');

Route::middleware('auth')->group(function (): void {
    Route::get('/system/readiness', [HealthController::class, 'readiness'])->name('system.readiness');
    Route::post('/linkedin/media', [\App\Http\Controllers\LinkedInMediaController::class, 'store'])->middleware('throttle:12,1');
    Route::get('/linkedin/media/{id}', [\App\Http\Controllers\LinkedInMediaController::class, 'show'])->whereNumber('id');
    Route::post('/linkedin/connect', [LinkedInController::class, 'connect'])->middleware('throttle:5,1')->name('linkedin.connect');
    Route::post('/linkedin/disconnect', [LinkedInController::class, 'disconnect'])->name('linkedin.disconnect');
    Route::post('/safety/kill-switch', [SafetyController::class, 'toggleKillSwitch'])->name('safety.kill-switch');
    Route::post('/safety/timezone', [SafetyController::class, 'updateTimezone'])->name('safety.timezone');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('/settings/brand', [BrandMemoryController::class, 'update'])->name('settings.brand');
    Route::post('/settings/provider', [ProviderSettingsController::class, 'update'])->name('settings.provider');
    Route::post('/settings/provider/models', [ProviderSettingsController::class, 'models'])->middleware('throttle:20,1')->name('settings.provider.models');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/conversations', [ConversationController::class, 'create'])->name('conversations.create');
    Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'message'])
        ->whereNumber('conversation')->name('conversations.message');
    Route::post('/drafts/{draft}/edit', [DraftController::class, 'edit'])
        ->whereNumber('draft')->name('drafts.edit');
    Route::post('/drafts/{draft}/approve', [DraftController::class, 'approve'])
        ->whereNumber('draft')->name('drafts.approve');
    Route::post('/drafts/{draft}/reject', [DraftController::class, 'reject'])
        ->whereNumber('draft')->name('drafts.reject');
    Route::post('/drafts/{draft}/mock-publish', [DraftController::class, 'mockPublish'])
        ->whereNumber('draft')->name('drafts.mock-publish');
    Route::post('/drafts/{draft}/schedule', [PublicationController::class, 'schedule'])
        ->whereNumber('draft')->name('drafts.schedule');
    Route::post('/drafts/{draft}/manual-copy', [PublicationController::class, 'manualCopy'])
        ->whereNumber('draft')->name('drafts.manual-copy');
    Route::post('/publications/{publication}/reschedule', [PublicationController::class, 'reschedule'])
        ->whereNumber('publication')->name('publications.reschedule');
    Route::post('/publications/{publication}/cancel', [PublicationController::class, 'cancel'])
        ->whereNumber('publication')->name('publications.cancel');
    Route::post('/publications/{publication}/analytics/sync', [PublicationController::class, 'syncAnalytics'])
        ->whereNumber('publication')->name('publications.analytics.sync');
    Route::post('/drafts/{draft}/creative-brief', [AgencyWorkbenchController::class, 'generateCreativeBrief'])
        ->whereNumber('draft')->name('drafts.creative-brief');
    Route::post('/community/items', [AgencyWorkbenchController::class, 'storeCommunityItem'])
        ->name('community.store');
    Route::post('/community/items/{item}/approve', [AgencyWorkbenchController::class, 'approveCommunityReply'])
        ->whereNumber('item')->name('community.approve');
    Route::post('/community/items/{item}/copy', [AgencyWorkbenchController::class, 'copyCommunityReply'])
        ->whereNumber('item')->name('community.copy');
    Route::post('/community/items/{item}/dismiss', [AgencyWorkbenchController::class, 'dismissCommunityItem'])
        ->whereNumber('item')->name('community.dismiss');
    Route::post('/brands', [BrandCatalogController::class, 'store'])->name('brands.store');
    Route::post('/brands/{brand}', [BrandCatalogController::class, 'update'])->whereNumber('brand')->name('brands.update');
    Route::delete('/brands/{brand}', [BrandCatalogController::class, 'destroy'])->whereNumber('brand')->name('brands.destroy');
    Route::post('/platforms/accounts', [PlatformAccountController::class, 'store'])->name('platforms.accounts.store');
    Route::delete('/platforms/accounts/{account}', [PlatformAccountController::class, 'destroy'])->whereNumber('account')->name('platforms.accounts.destroy');
    Route::post('/settings/connections', [OrchestratorDelegationController::class, 'storeConnection'])->name('settings.connections.store');
    Route::delete('/settings/connections/{connection}', [OrchestratorDelegationController::class, 'destroyConnection'])->whereNumber('connection')->name('settings.connections.destroy');
    Route::post('/settings/connections/{connection}/models', [OrchestratorDelegationController::class, 'discoverConnectionModels'])->middleware('throttle:20,1')->whereNumber('connection')->name('settings.connections.models');
    Route::post('/settings/delegation', [OrchestratorDelegationController::class, 'saveRoute'])->name('settings.delegation.save');
    Route::post('/drafts/{draft}/design-poster', [DraftPosterController::class, 'design'])->whereNumber('draft')->name('drafts.design-poster');
    Route::get('/drafts/{draft}/poster', [DraftPosterController::class, 'show'])->whereNumber('draft')->name('drafts.poster');
});
