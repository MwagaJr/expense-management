<?php

namespace App\Services\Ocr;

use App\Exceptions\ProcessingException;
use Illuminate\Support\Facades\Process;

class ImagePreprocessor
{
    public const STANDARD = 'standard';

    public const ENHANCED = 'enhanced';

    /**
     * Keeps a hostile image from exhausting the worker. The explicit "jpeg:"/"png:" prefixes used
     * below also stop ImageMagick from picking a decoder based on file content.
     */
    private const LIMITS = ['-limit', 'memory', '512MiB', '-limit', 'map', '1GiB', '-limit', 'time', '60'];

    /**
     * Splits a document into one image per page.
     *
     * @return list<string> ImageMagick input specs such as "png:/path"
     */
    public function pages(string $file, string $mime, string $dir): array
    {
        if ($mime !== 'application/pdf') {
            return [($mime === 'image/png' ? 'png:' : 'jpeg:').$file];
        }

        $this->run(['pdftoppm', '-r', (string) config('expenses.ocr.dpi'), '-png',
            '-l', (string) config('expenses.receipts.max_pages'), $file, "$dir/pdf"]);
        $pages = glob("$dir/pdf*.png");
        sort($pages, SORT_NATURAL);

        return array_map(fn ($p) => "png:$p", $pages);
    }

    /** Cleans a page up for OCR: upright, grayscale, readable size, straight, high contrast. */
    public function prepare(string $page, string $output, string $profile): void
    {
        $args = ['convert', ...self::LIMITS, $page.'[0]', '-auto-orient', '-background', 'white', '-alpha', 'remove',
            '-colorspace', 'Gray', '-resize', '2000x2000<', '-resize', '3500x3500>', '-deskew', '40%', '+repage'];

        if ($profile === self::ENHANCED) {
            // Dividing by a blurred copy flattens shadows and uneven lighting in phone photos.
            array_push($args, '-median', '3', '(', '+clone', '-blur', '0x40', ')', '-compose', 'Divide_Src', '-composite');
        }

        array_push($args, '-normalize', '-unsharp', '0x1.5', '-strip', "png:$output");
        $this->run($args);
    }

    /** A freshly encoded JPEG, so the browser is never handed the bytes a user uploaded. */
    public function preview(string $page, string $output): void
    {
        $this->run(['convert', ...self::LIMITS, $page.'[0]', '-auto-orient', '-background', 'white', '-alpha', 'remove',
            '-resize', '1600x1600>', '-strip', '-quality', '85', "jpeg:$output"]);
    }

    private function run(array $command): void
    {
        if (Process::timeout(90)->run($command)->failed()) {
            throw new ProcessingException('image_processing', 'The document image could not be processed.');
        }
    }
}
