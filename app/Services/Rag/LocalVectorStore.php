<?php

namespace App\Services\Rag;

use App\Models\Chunk;

/**
 * Cosine similarity in PHP over the chunks stored in MySQL or SQLite. No extra
 * service to install, fine up to tens of thousands of chunks per knowledge
 * base. Bigger installs can swap in a pgvector or Qdrant store through the
 * VectorStore interface.
 */
class LocalVectorStore implements VectorStore
{
    public function search(array $knowledgeBaseIds, array $queryVector, int $limit = 5): array
    {
        if (! $knowledgeBaseIds || ! $queryVector) {
            return [];
        }
        $qNorm = $this->norm($queryVector);
        if ($qNorm == 0.0) {
            return [];
        }

        $best = [];
        Chunk::query()
            ->whereIn('knowledge_base_id', $knowledgeBaseIds)
            ->whereNotNull('embedding')
            ->select(['id', 'embedding'])
            ->chunkById(500, function ($rows) use (&$best, $queryVector, $qNorm, $limit) {
                foreach ($rows as $row) {
                    $v = $row->vector();
                    if (count($v) !== count($queryVector)) {
                        continue;
                    }
                    $dot = 0.0;
                    foreach ($v as $i => $x) {
                        $dot += $x * $queryVector[$i];
                    }
                    $n = $this->norm($v);
                    $score = $n == 0.0 ? 0.0 : $dot / ($n * $qNorm);
                    $best[] = ['chunk_id' => $row->id, 'score' => $score];
                }
                usort($best, fn ($a, $b) => $b['score'] <=> $a['score']);
                $best = array_slice($best, 0, $limit);
            });

        return $best;
    }

    protected function norm(array $v): float
    {
        $sum = 0.0;
        foreach ($v as $x) {
            $sum += $x * $x;
        }

        return sqrt($sum);
    }
}
