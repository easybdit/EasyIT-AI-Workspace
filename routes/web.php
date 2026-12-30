<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\GroupController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\McpController;
use App\Http\Controllers\Admin\OllamaController;
use App\Http\Controllers\Admin\ProviderController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SetupController;
use App\Http\Controllers\Admin\UsageController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\KnowledgeController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\ToolsController;
use App\Http\Controllers\WidgetController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'chat.index' : 'login'));
Route::get('/s/{token}', [ShareController::class, 'show'])->name('share.show');
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/icon.svg', [PwaController::class, 'icon'])->name('pwa.icon');

// Public website widget (no sign-in; limited per visitor IP).
Route::get('/widget/{token}.js', [WidgetController::class, 'script'])->name('widget.script');
Route::get('/widget/{token}', [WidgetController::class, 'frame'])->name('widget.frame');
Route::post('/widget/{token}/chat', [WidgetController::class, 'chat'])
    ->middleware('throttle:20,1')
    ->withoutMiddleware([VerifyCsrfToken::class, PreventRequestForgery::class])
    ->name('widget.chat');

Route::get('/join/{token}', [JoinController::class, 'show'])->name('join');

Route::middleware('auth')->group(function () {
    Route::get('/pending', [JoinController::class, 'pending'])->name('pending');
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/{conversation}', [ChatController::class, 'index'])->name('chat.show');
    Route::post('/chat', [ChatController::class, 'store'])->name('chat.store');
    Route::patch('/chat/{conversation}', [ChatController::class, 'update'])->name('chat.update');
    Route::delete('/chat/{conversation}', [ChatController::class, 'destroy'])->name('chat.destroy');
    Route::post('/chat/{conversation}/send', [ChatController::class, 'send'])->middleware('throttle:60,1')->name('chat.send');
    Route::post('/chat/{conversation}/share', [ChatController::class, 'share'])->name('chat.share');
    Route::get('/chat/{conversation}/export', [ChatController::class, 'export'])->name('chat.export');
    Route::post('/chat/{conversation}/files', [ChatController::class, 'attach'])->middleware('throttle:20,1')->name('chat.files.store');
    Route::get('/chat/{conversation}/files', [ChatController::class, 'files'])->name('chat.files');
    Route::delete('/chat/{conversation}/files/{document}', [ChatController::class, 'removeFile'])->name('chat.files.destroy');
    Route::get('/messages/{message}/download/{format}', [ChatController::class, 'download'])->name('messages.download');
    Route::get('/search', [ChatController::class, 'search'])->name('search');
    Route::post('/onboarding/dismiss', [ChatController::class, 'dismissOnboarding'])->name('onboarding.dismiss');
    Route::post('/messages/{message}/feedback', [ChatController::class, 'feedback'])->name('messages.feedback');
    Route::get('/messages/{message}/images/{index}', [ChatController::class, 'image'])->whereNumber('index')->name('chat.image');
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
    Route::post('/assistants/templates/{key}', [AssistantController::class, 'fromTemplate'])->where('key', '[a-z_-]+')->name('assistants.template');
    Route::put('/assistants/{assistant}', [AssistantController::class, 'update'])->name('assistants.update');
    Route::delete('/assistants/{assistant}', [AssistantController::class, 'destroy'])->name('assistants.destroy');

    Route::get('/compare', [ToolsController::class, 'compare'])->name('compare');
    Route::post('/compare/stream', [ToolsController::class, 'compareStream'])->middleware('throttle:30,1')->name('compare.stream');
    Route::get('/prompts', [ToolsController::class, 'prompts'])->name('prompts.index');
    Route::post('/prompts', [ToolsController::class, 'savePrompt'])->name('prompts.store');
    Route::put('/prompts/{prompt}', [ToolsController::class, 'savePrompt'])->name('prompts.update');
    Route::delete('/prompts/{prompt}', [ToolsController::class, 'deletePrompt'])->name('prompts.destroy');
    Route::post('/import', [ToolsController::class, 'import'])->middleware('throttle:5,1')->name('chats.import');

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

        Route::get('/setup', [SetupController::class, 'show'])->name('setup');
        Route::post('/setup/ollama', [SetupController::class, 'ollama'])->name('setup.ollama');
        Route::post('/setup/cloud', [SetupController::class, 'cloud'])->name('setup.cloud');
        Route::get('/ollama/{provider}', [OllamaController::class, 'show'])->name('ollama.show');
        Route::post('/ollama/{provider}/pull', [OllamaController::class, 'pull'])->name('ollama.pull');
        Route::delete('/ollama/{provider}/model', [OllamaController::class, 'destroy'])->name('ollama.destroy');
        Route::get('/ollama/{provider}/progress', [OllamaController::class, 'progress'])->name('ollama.progress');
        Route::post('/ollama/{provider}/recommended', [OllamaController::class, 'recommended'])->name('ollama.recommended');
        Route::post('/ollama/{provider}/cancel', [OllamaController::class, 'cancel'])->name('ollama.cancel');
        Route::post('/ollama/{provider}/unload', [OllamaController::class, 'unload'])->name('ollama.unload');
        Route::put('/ollama/{provider}/settings', [OllamaController::class, 'settings'])->name('ollama.settings');
        Route::get('/health', [HealthController::class, 'index'])->name('health');
        Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
        Route::post('/groups', [GroupController::class, 'save'])->name('groups.store');
        Route::put('/groups/{group}', [GroupController::class, 'save'])->name('groups.update');
        Route::delete('/groups/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
        Route::post('/assistants/{assistant}/widget', [WidgetController::class, 'settings'])->name('widget.settings');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::post('/users/{user}/approve', [UserController::class, 'approve'])->name('users.approve');
        Route::post('/invites', [UserController::class, 'storeInvite'])->name('invites.store');
        Route::delete('/invites/{invite}', [UserController::class, 'destroyInvite'])->name('invites.destroy');
        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('/backups/{name}', [BackupController::class, 'download'])->where('name', 'backup-[0-9-]+\.zip')->name('backups.download');
        Route::post('/backups/restore', [BackupController::class, 'restore'])->middleware('throttle:3,10')->name('backups.restore');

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
