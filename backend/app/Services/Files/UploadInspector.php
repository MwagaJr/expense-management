<?php

namespace App\Services\Files;

use App\Exceptions\ProcessingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;

/**
 * Decides whether an upload is what it claims to be and safe to process. Trusts only file
 * content: the client-supplied MIME type is never consulted.
 */
class UploadInspector
{
    /** Active content has no place in a receipt. */
    private const PDF_ACTIVE_CONTENT = '~/(JavaScript|Launch|EmbeddedFile|RichMedia|XFA)\b~';

    /**
     * @return array{mime: string, pages: int}
     *
     * @throws ProcessingException
     */
    public function inspect(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        $extensions = config('expenses.receipts.mimes')[$mime] ?? null;

        if ($extensions === null) {
            throw new ProcessingException('file_type', 'Only PDF, JPG and PNG files are accepted.');
        }
        if (! in_array(strtolower($file->getClientOriginalExtension()), $extensions, true)) {
            throw new ProcessingException('file_extension', 'The file extension does not match the file content.');
        }

        return ['mime' => $mime, 'pages' => $mime === 'application/pdf' ? $this->inspectPdf($path) : $this->inspectImage($path)];
    }

    private function inspectImage(string $path): int
    {
        // Reads the header only, so a decompression bomb is refused before anything decodes it.
        $size = @getimagesize($path);
        if ($size === false) {
            throw new ProcessingException('image_corrupt', 'The image could not be read.');
        }
        [$width, $height] = $size;
        if (min($width, $height) < config('expenses.receipts.min_side')) {
            throw new ProcessingException('image_too_small', 'The image resolution is too low to read.');
        }
        if ($width * $height > config('expenses.receipts.max_pixels')) {
            throw new ProcessingException('image_too_large', 'The image dimensions are too large.');
        }

        return 1;
    }

    private function inspectPdf(string $path): int
    {
        if (preg_match(self::PDF_ACTIVE_CONTENT, file_get_contents($path))) {
            throw new ProcessingException('pdf_active_content', 'PDFs with scripts, forms or attachments are not accepted.');
        }

        $result = Process::timeout(15)->run(['pdfinfo', $path]);
        if ($result->failed()) {
            throw new ProcessingException('pdf_unreadable', 'The PDF is damaged or password-protected.');
        }
        $info = $result->output();
        if (preg_match('/^Encrypted:\s+yes/mi', $info)) {
            throw new ProcessingException('pdf_encrypted', 'Password-protected PDFs are not accepted.');
        }
        // Catches scripts hidden in compressed object streams, which the byte scan cannot see.
        if (preg_match('/^JavaScript:\s+yes/mi', $info)) {
            throw new ProcessingException('pdf_active_content', 'PDFs with scripts, forms or attachments are not accepted.');
        }
        $pages = preg_match('/^Pages:\s+(\d+)/mi', $info, $m) ? (int) $m[1] : 0;
        $max = config('expenses.receipts.max_pages');
        if ($pages < 1 || $pages > $max) {
            throw new ProcessingException('pdf_pages', "PDFs may have between 1 and $max pages.");
        }

        return $pages;
    }
}
