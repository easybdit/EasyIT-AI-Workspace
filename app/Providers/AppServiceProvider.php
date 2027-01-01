<?php

namespace App\Providers;

use App\Models\McpServer;
use App\Models\ToolApproval;
use App\Services\Rag\Chunker;
use App\Services\Rag\LocalVectorStore;
use App\Services\Rag\VectorStore;
use App\Support\DesktopKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        DesktopKey::register();

        $this->app->bind(VectorStore::class, LocalVectorStore::class);
        $this->app->bind(Chunker::class, fn () => new Chunker(
            (int) config('workspace.rag.chunk_words', 350),
            (int) config('workspace.rag.overlap_words', 50),
        ));
    }

    public function boot(): void
    {
        // Every relation must be eager-loaded with with(); a lazy load is a bug.
        Model::preventLazyLoading(! $this->app->isProduction());
        Route::model('server', McpServer::class);
        Route::model('approval', ToolApproval::class);
    }
}
