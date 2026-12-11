<?php

namespace App\Services\Receipts;

use App\Exceptions\ProcessingException;
use App\Models\Receipt;
use App\Services\Files\WorkingDirectory;
use App\Services\Ocr\ImagePreprocessor;
use App\Services\Ocr\OcrData;
use App\Services\Ocr\TesseractEngine;
use Illuminate\Support\Facades\Storage;

/** Runs Tesseract over a stored receipt and saves the text and a safe preview image. */
class OcrService
{
    public function __construct(private ImagePreprocessor $preprocessor, private TesseractEngine $engine) {}

    public function read(Receipt $receipt): void
    {
        $disk = Storage::disk(config('expenses.receipts.disk'));

        $data = WorkingDirectory::use(function (string $dir) use ($receipt, $disk) {
            file_put_contents("$dir/source", $disk->get($receipt->path));
            $pages = $this->preprocessor->pages("$dir/source", $receipt->mime_type, $dir);

            $this->preprocessor->preview($pages[0], "$dir/preview.jpg");
            $preview = preg_replace('/\.\w+$/', '', $receipt->path).'-preview.jpg';
            $disk->put($preview, file_get_contents("$dir/preview.jpg"));
            $receipt->update(['preview_path' => $preview]);

            $data = $this->recognize($pages, $dir, ImagePreprocessor::STANDARD);
            if (($data->meanConfidence() ?? 0) < config('expenses.ocr.retry_below')) {
                $retry = $this->recognize($pages, $dir, ImagePreprocessor::ENHANCED);
                $data = $this->score($retry) > $this->score($data) ? $retry : $data;
            }

            return $data;
        });

        if (trim($data->text) === '') {
            throw new ProcessingException('ocr_no_text', 'No readable text was found. Try a sharper, well-lit photo, or enter the details yourself.');
        }
        $receipt->update(['ocr_text' => $data->text, 'ocr_confidence' => $data->meanConfidence()]);
    }

    private function recognize(array $pages, string $dir, string $profile): OcrData
    {
        return OcrData::merge(array_map(function ($page) use ($dir, $profile) {
            $this->preprocessor->prepare($page, "$dir/ocr.png", $profile);

            return $this->engine->recognize("$dir/ocr.png");
        }, $pages));
    }

    /** Total confidence over confident words: rewards reading more text, not just reading it surely. */
    private function score(OcrData $data): float
    {
        return array_sum(array_filter(array_column($data->words, 'conf'), fn ($c) => $c >= 60));
    }
}
