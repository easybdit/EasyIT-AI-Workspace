<?php

namespace App\Http\Controllers;

use App\Jobs\IndexDocument;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\KnowledgeBase;
use App\Models\Provider;
use App\Services\Rag\DocumentParser;
use App\Services\Rag\RagService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class KnowledgeController extends Controller
{
    public function index()
    {
        return Inertia::render('Knowledge/Index', [
            'knowledgeBases' => KnowledgeBase::whereNull('conversation_id')->withCount('documents')->orderBy('name')->get(),
            'providers' => Provider::where('enabled', true)->get(['id', 'name', 'driver', 'embedding_model']),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canChat(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'provider_id' => ['nullable', 'integer'],
            'embedding_model' => ['nullable', 'string', 'max:200'],
        ]);
        if (! empty($data['provider_id'])) {
            Provider::findOrFail($data['provider_id']);
        }
        $kb = KnowledgeBase::create($data + ['user_id' => $request->user()->id]);
        AuditLog::record('knowledge.created', $kb->name);

        return redirect()->route('knowledge.show', $kb);
    }

    public function show(KnowledgeBase $knowledgeBase)
    {
        return Inertia::render('Knowledge/Show', [
            'knowledgeBase' => $knowledgeBase,
            'documents' => $knowledgeBase->documents()->latest()->get(['id', 'name', 'size', 'status', 'error', 'chunk_count', 'created_at']),
            'extensions' => DocumentParser::EXTENSIONS,
            'maxKb' => config('workspace.max_upload_kb'),
        ]);
    }

    public function destroy(Request $request, KnowledgeBase $knowledgeBase)
    {
        abort_unless($request->user()->isTeamAdmin() || $knowledgeBase->user_id === $request->user()->id, 403);
        foreach ($knowledgeBase->documents as $doc) {
            Storage::disk(config('workspace.files_disk'))->delete($doc->path);
        }
        AuditLog::record('knowledge.deleted', $knowledgeBase->name);
        $knowledgeBase->delete();

        return redirect()->route('knowledge.index');
    }

    public function upload(Request $request, KnowledgeBase $knowledgeBase)
    {
        abort_unless($request->user()->canChat(), 403);
        $request->validate([
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ['file', 'max:'.config('workspace.max_upload_kb'), 'extensions:'.implode(',', DocumentParser::EXTENSIONS)],
        ]);

        foreach ($request->file('files') as $file) {
            $path = $file->store("knowledge/{$knowledgeBase->team_id}/{$knowledgeBase->id}", config('workspace.files_disk'));
            $doc = Document::create([
                'knowledge_base_id' => $knowledgeBase->id,
                'name' => mb_substr($file->getClientOriginalName(), 0, 250),
                'path' => $path,
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
            IndexDocument::dispatch($doc->id);
        }

        return back()->with('success', 'Files uploaded. Indexing runs in the background.');
    }

    public function reindex(Document $document)
    {
        $document->update(['status' => 'pending']);
        IndexDocument::dispatch($document->id);

        return back();
    }

    public function destroyDocument(Document $document)
    {
        Storage::disk(config('workspace.files_disk'))->delete($document->path);
        $document->delete();

        return back();
    }

    public function search(Request $request, KnowledgeBase $knowledgeBase, RagService $rag)
    {
        $q = $request->validate(['q' => ['required', 'string', 'max:1000']])['q'];

        return response()->json(['results' => $rag->search([$knowledgeBase->id], $q, 5)]);
    }
}
