<?php

namespace App\Services\Rag;

interface VectorStore
{
    /** @return array<int, array{chunk_id: int, score: float}> best first */
    public function search(array $knowledgeBaseIds, array $queryVector, int $limit = 5): array;
}
