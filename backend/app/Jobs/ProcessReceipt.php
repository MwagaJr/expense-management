<?php

namespace App\Jobs;

use App\Exceptions\ProcessingException;
use App\Models\Receipt;
use App\Services\Receipts\OcrService;
use App\Services\Receipts\ReceiptExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessReceipt implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** Must stay below the queue's retry_after. */
    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public int $receiptId) {}

    public function handle(OcrService $ocr, ReceiptExtractor $extractor): void
    {
        $receipt = Receipt::find($this->receiptId);
        if ($receipt === null || $receipt->status === 'completed') {
            return;
        }

        $receipt->update(['status' => 'processing', 'error' => null]);
        try {
            $ocr->read($receipt);
            $extractor->extract($receipt);
            $receipt->update(['status' => 'completed', 'processed_at' => now()]);
        } catch (ProcessingException $e) {
            $this->fail($e); // Reading the same image again would not help.
        }
    }

    public function failed(?Throwable $e): void
    {
        Receipt::find($this->receiptId)?->update([
            'status' => 'failed', 'processed_at' => now(),
            'error' => $e instanceof ProcessingException ? $e->getMessage() : 'The receipt could not be read. Enter the details yourself.',
        ]);
    }
}
