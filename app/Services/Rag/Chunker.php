<?php

namespace App\Services\Rag;

/**
 * Splits text into overlapping chunks of roughly N words. Words, not
 * characters, so Bangla and English text get similar chunk sizes.
 */
class Chunker
{
    public function __construct(
        protected int $size = 350,
        protected int $overlap = 50,
    ) {
    }

    /** @param array<int, array{page: ?int, text: string}> $pages */
    public function chunk(array $pages): array
    {
        $chunks = [];
        foreach ($pages as $page) {
            $words = preg_split('/\s+/u', trim($page['text']), -1, PREG_SPLIT_NO_EMPTY);
            if (! $words) {
                continue;
            }
            $step = max(1, $this->size - $this->overlap);
            for ($start = 0; $start < count($words); $start += $step) {
                $piece = array_slice($words, $start, $this->size);
                $chunks[] = ['page' => $page['page'], 'content' => implode(' ', $piece)];
                if ($start + $this->size >= count($words)) {
                    break;
                }
            }
        }

        return $chunks;
    }
}
