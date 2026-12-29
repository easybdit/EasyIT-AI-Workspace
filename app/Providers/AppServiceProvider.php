<?php

namespace App\Providers;

use App\Services\Rag\Chunker;
use App\Services\Rag\LocalVectorStore;
use App\Services\Rag\VectorStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(VectorStore::class, LocalVectorStore::class);
        $this->app->bind(Chunker::class, fn () => new Chunker(
            (int) config('easywebui.rag.chunk_words', 350),
            (int) config('easywebui.rag.overlap_words', 50),
        ));
    }

    public function boot(): void
    {
        // Every relation must be eager-loaded with with(); a lazy load is a bug.
        Model::preventLazyLoading(! $this->app->isProduction());
        Route::model('server', \App\Models\McpServer::class);
        Route::model('approval', \App\Models\ToolApproval::class);
    }
}
