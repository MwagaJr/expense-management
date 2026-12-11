<?php

namespace App\Services\Ocr;

final readonly class OcrData
{
    /** @param list<array{text: string, conf: float}> $words */
    public function __construct(
        public string $text,
        public array $words,
    ) {}

    public function meanConfidence(): ?float
    {
        return $this->words === [] ? null : round(array_sum(array_column($this->words, 'conf')) / count($this->words), 2);
    }

    /** @param list<self> $pages */
    public static function merge(array $pages): self
    {
        return new self(
            implode("\n\n", array_map(fn (self $p) => $p->text, $pages)),
            array_merge(...array_map(fn (self $p) => $p->words, $pages)),
        );
    }
}
