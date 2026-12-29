<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\McpController;
use App\Http\Controllers\Admin\ProviderController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UsageController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\KnowledgeController;
use App\Http\Controllers\ShareController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'chat.index' : 'login'));
Route::get('/s/{token}', [ShareController::class, 'show'])->name('share.show');

Route::middleware('auth')->group(function () {
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/{conversation}', [ChatController::class, 'index'])->name('chat.show');
    Route::post('/chat', [ChatController::class, 'store'])->name('chat.store');
    Route::patch('/chat/{conversation}', [ChatController::class, 'update'])->name('chat.update');
    Route::delete('/chat/{conversation}', [ChatController::class, 'destroy'])->name('chat.destroy');
    Route::post('/chat/{conversation}/send', [ChatController::class, 'send'])->middleware('throttle:60,1')->name('chat.send');
    Route::post('/chat/{conversation}/share', [ChatController::class, 'share'])->name('chat.share');
    Route::get('/chat/{conversation}/export', [ChatController::class, 'export'])->name('chat.export');
    Route::post('/approvals/{approval}', [ChatController::class, 'decide'])->name('approvals.decide');

    Route::get('/knowledge', [KnowledgeController::class, 'index'])->name('knowledge.index');
    Route::post('/knowledge', [KnowledgeController::class, 'store'])->name('knowledge.store');
    Route::get('/knowledge/{knowledgeBase}', [KnowledgeController::class, 'show'])->name('knowledge.show');
    Route::delete('/knowledge/{knowledgeBase}', [KnowledgeController::class, 'destroy'])->name('knowledge.destroy');
    Route::post('/knowledge/{knowledgeBase}/files', [KnowledgeController::class, 'upload'])->middleware('throttle:30,1')->name('knowledge.upload');
    Route::get('/knowledge/{knowledgeBase}/search', [KnowledgeController::class, 'search'])->name('knowledge.search');
    Route::post('/documents/{document}/reindex', [KnowledgeController::class, 'reindex'])->name('documents.reindex');
    Route::delete('/documents/{document}', [KnowledgeController::class, 'destroyDocument'])->name('documents.destroy');

    Route::get('/assistants', [AssistantController::class, 'index'])->name('assistants.index');
    Route::post('/assistants', [AssistantController::class, 'store'])->name('assistants.store');
    Route::put('/assistants/{assistant}', [AssistantController::class, 'update'])->name('assistants.update');
    Route::delete('/assistants/{assistant}', [AssistantController::class, 'destroy'])->name('assistants.destroy');

    Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::post('/account/locale', [AccountController::class, 'locale'])->name('account.locale');
    Route::post('/account/team', [AccountController::class, 'switchTeam'])->name('account.team');
    Route::post('/account/tokens', [AccountController::class, 'createToken'])->name('account.tokens.store');
    Route::delete('/account/tokens/{apiToken}', [AccountController::class, 'deleteToken'])->name('account.tokens.destroy');
    Route::get('/account/export', [AccountController::class, 'exportData'])->name('account.export');
    Route::delete('/account/chats', [AccountController::class, 'deleteChats'])->name('account.chats.destroy');

    Route::prefix('admin')->name('admin.')->middleware('team.admin')->group(function () {
        Route::get('/providers', [ProviderController::class, 'index'])->name('providers.index');
        Route::post('/providers', [ProviderController::class, 'store'])->name('providers.store');
        Route::put('/providers/{provider}', [ProviderController::class, 'update'])->name('providers.update');
        Route::delete('/providers/{provider}', [ProviderController::class, 'destroy'])->name('providers.destroy');
        Route::post('/providers/{provider}/test', [ProviderController::class, 'test'])->name('providers.test');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::get('/mcp', [McpController::class, 'index'])->name('mcp.index');
        Route::post('/mcp', [McpController::class, 'store'])->name('mcp.store');
        Route::post('/mcp/{server}/refresh', [McpController::class, 'refresh'])->name('mcp.refresh');
        Route::patch('/mcp/{server}', [McpController::class, 'update'])->name('mcp.update');
        Route::delete('/mcp/{server}', [McpController::class, 'destroy'])->name('mcp.destroy');

        Route::get('/usage', [UsageController::class, 'index'])->name('usage.index');
        Route::get('/audit', [UsageController::class, 'audit'])->name('audit.index');
        Route::get('/audit/export', [UsageController::class, 'exportAudit'])->name('audit.export');
    });
});
