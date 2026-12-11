<?php

namespace App\Services\Ocr;

use App\Exceptions\ProcessingException;
use Illuminate\Support\Facades\Process;

class TesseractEngine
{
    public function recognize(string $image): OcrData
    {
        // Argument array, so nothing passes through a shell.
        // Page mode 6 reads a receipt as one block, which keeps each price on the same line as its label.
        $result = Process::timeout(config('expenses.ocr.timeout'))
            ->env(['OMP_THREAD_LIMIT' => '2'])
            ->run(['tesseract', $image, 'stdout', '-l', config('expenses.ocr.languages'), '--oem', '1', '--psm', '6', 'tsv']);

        if ($result->failed()) {
            throw new ProcessingException('ocr_engine', 'The OCR engine could not read the document.');
        }

        return self::parseTsv($result->output());
    }

    public function version(): string
    {
        $result = Process::run(['tesseract', '--version']);

        return strtok($result->output() ?: $result->errorOutput(), "\n") ?: 'tesseract';
    }

    public static function parseTsv(string $tsv): OcrData
    {
        $lines = [];
        $words = [];
        foreach (array_slice(explode("\n", trim($tsv)), 1) as $row) {
            $c = explode("\t", rtrim($row, "\r"));
            // Level 5 rows are words; confidence -1 marks layout boxes.
            if (count($c) < 12 || $c[0] !== '5' || (float) $c[10] < 0 || trim($c[11]) === '') {
                continue;
            }
            $lines["$c[1].$c[2].$c[3].$c[4]"][] = $c[11];
            $words[] = ['text' => $c[11], 'conf' => round((float) $c[10], 2)];
        }

        return new OcrData(implode("\n", array_map(fn ($l) => implode(' ', $l), $lines)), $words);
    }
}
