<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\Rag\RagService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IndexDocument implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public function __construct(public int $documentId)
    {
    }

    public function handle(RagService $rag): void
    {
        $document = Document::withoutGlobalScopes()->find($this->documentId);
        if ($document) {
            $rag->index($document);
        }
    }
}
