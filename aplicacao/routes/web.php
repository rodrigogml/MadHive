<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatProposalController;
use App\Http\Controllers\CodexAuthController;
use App\Http\Controllers\CodexController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\KnowledgeController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDirectoryController;
use App\Http\Controllers\ProjectFileController;
use App\Http\Controllers\ProjectGitController;
use App\Http\Controllers\ProjectGitLocalController;
use App\Http\Controllers\SessionController;
use App\Http\Middleware\WorkspaceContext;
use App\Project\Git\Service\GitRemotes;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store']);
});
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');

$conversationRoutes = function () {
    Route::get('workspace', [ConversationController::class, 'workspace']);
    Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->whereUuid('conversation');
    Route::post('conversations/{conversation}/messages', [ConversationController::class, 'submit'])->whereUuid('conversation');
};

Route::middleware(['auth', WorkspaceContext::class])->group(function () use ($conversationRoutes) {
    Route::view('/', 'workspace')->name('home');
    Route::view('/piloto', 'workspace');
    Route::get('api/session', [SessionController::class, 'check']);
    Route::get('api/knowledge', KnowledgeController::class);
    Route::get('api/knowledge/navigation', [KnowledgeController::class, 'navigation']);
    Route::controller(ProjectController::class)->prefix('api/projects')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{project}', 'show');
        Route::put('{project}', 'update');
        Route::delete('{project}', 'destroy');
        Route::get('{project}/logo', 'logo');
        Route::get('{project}/files', 'files');
        Route::post('{project}/files', 'fileOperation');
        Route::post('{project}/files/share-content', 'shareFileContent');
        Route::get('{project}/briefing', 'briefing');
        Route::get('{project}/briefing/knowledge', 'briefingKnowledge');
    });
    Route::post('api/projects/{project}/git/local/{action}', ProjectGitLocalController::class)
        ->whereIn('action', ProjectGitLocalController::ACTIONS);
    Route::post('api/projects/{project}/git/remote/{action}', [ProjectGitLocalController::class, 'remote'])
        ->whereIn('action', GitRemotes::ACTIONS);
    Route::post('api/projects/{project}/git/{operation}', ProjectGitController::class)
        ->whereIn('operation', ['status', 'history', 'tree', 'commit', 'changes', 'compare']);
    Route::controller(ProjectFileController::class)->prefix('api/projects/{project}/files')->group(function () {
        Route::post('preview', 'preview');
        Route::post('create', 'create');
        Route::post('save', 'save');
        Route::post('folder', 'folder');
        Route::post('rename', 'rename');
        Route::post('upload', 'upload')->name('projects.files.upload');
        Route::post('download', 'download');
    });
    Route::controller(ProjectDirectoryController::class)->prefix('api/project-folders')->group(function () {
        Route::post('browse', 'browse');
        Route::post('check', 'check');
    });
    Route::prefix('api')->group($conversationRoutes);
});

Route::middleware(['auth', WorkspaceContext::class.':codex'])->group(function () use ($conversationRoutes) {
    Route::view('/discovery', 'workspace');
    Route::prefix('api/discovery')->group($conversationRoutes);
    Route::controller(ChatController::class)->prefix('api/chat/conversations')->group(function () {
        Route::get('/', 'index');
        Route::get('{conversation}', 'show')->whereUuid('conversation');
        Route::post('{conversation}/messages', 'submit')->whereUuid('conversation');
        Route::get('{conversation}/proposals/{response}', [ChatProposalController::class, 'show'])
            ->whereUuid(['conversation', 'response']);
        Route::post('{conversation}/proposals/{response}', [ChatProposalController::class, 'decide'])
            ->whereUuid(['conversation', 'response']);
        Route::post('{conversation}/proposals/{response}/publish', [ChatProposalController::class, 'publish'])
            ->whereUuid(['conversation', 'response']);
    });
    Route::controller(CodexController::class)->prefix('api/codex')->group(function () {
        Route::get('/', 'show');
        Route::post('/', 'update');
        Route::get('release', 'release');
        Route::get('usage', 'usage');
        Route::post('usage/redeem', 'redeem');
        Route::post('update', 'upgrade');
        Route::get('installations', 'installations');
        Route::post('install', 'install');
        Route::post('managed', 'managed');
        Route::post('managed/remove', 'remove');
        Route::post('system', 'system');
    });
    Route::controller(CodexAuthController::class)->prefix('api/codex')->group(function () {
        Route::post('login', 'start');
        Route::get('login/{id}', 'show')->whereUuid('id');
        Route::post('login/{id}/cancel', 'cancel')->whereUuid('id');
        Route::post('logout', 'logout');
    });
});
