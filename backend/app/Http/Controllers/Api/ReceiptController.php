<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ProcessingException;
use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReceiptResource;
use App\Jobs\ProcessReceipt;
use App\Models\Receipt;
use App\Services\Files\UploadInspector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReceiptController extends Controller
{
    /** Accepts a receipt and queues it for reading. Poll `show` until the status is completed or failed. */
    public function store(Request $request, UploadInspector $inspector)
    {
        $file = $request->validate(['file' => ['required', 'file', 'max:'.config('expenses.receipts.max_kb')]])['file'];
        try {
            $info = $inspector->inspect($file);
        } catch (ProcessingException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $hash = hash_file('sha256', $file->getRealPath());
        if (Receipt::where('sha256', $hash)->whereNotNull('expense_id')->exists()) {
            throw new RuleViolation('This exact receipt has already been claimed on an expense.', 'duplicate_receipt');
        }

        $path = now()->format('Y/m').'/'.Str::uuid().'.'.config('expenses.receipts.mimes')[$info['mime']][0];
        $this->disk()->put($path, file_get_contents($file->getRealPath()));
        $receipt = Receipt::create([
            'uploaded_by' => $request->user()->id, 'path' => $path, 'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
            'mime_type' => $info['mime'], 'size' => $file->getSize(), 'sha256' => $hash, 'status' => 'pending',
        ]);
        ProcessReceipt::dispatch($receipt->id);

        return (new ReceiptResource($receipt->refresh()))->response()->setStatusCode(202);
    }

    public function show(Request $request, Receipt $receipt)
    {
        return new ReceiptResource($this->visible($request, $receipt));
    }

    /** A re-encoded image, so the browser never renders the bytes someone uploaded. */
    public function preview(Request $request, Receipt $receipt)
    {
        $path = $this->visible($request, $receipt)->preview_path ?? abort(404);

        return response($this->disk()->get($path), 200, ['Content-Type' => 'image/jpeg']);
    }

    public function file(Request $request, Receipt $receipt)
    {
        $this->visible($request, $receipt);

        return $this->disk()->download($receipt->path, Str::ascii($receipt->original_name) ?: 'receipt', ['Content-Type' => 'application/octet-stream']);
    }

    public function retry(Request $request, Receipt $receipt)
    {
        abort_unless($receipt->uploaded_by === $request->user()->id, 404);
        abort_unless($receipt->status === 'failed', 409, 'Only a failed receipt can be read again.');
        $receipt->update(['status' => 'pending', 'error' => null]);
        ProcessReceipt::dispatch($receipt->id);

        return new ReceiptResource($receipt->refresh());
    }

    /** Discards an upload that was never attached. Attached receipts are removed by editing the expense. */
    public function destroy(Request $request, Receipt $receipt)
    {
        abort_unless($receipt->uploaded_by === $request->user()->id && $receipt->expense_id === null, 404);
        $receipt->delete();

        return response()->noContent();
    }

    private function visible(Request $request, Receipt $receipt): Receipt
    {
        abort_unless($receipt->visibleTo($request->user()), 404);

        return $receipt;
    }

    private function disk()
    {
        return Storage::disk(config('expenses.receipts.disk'));
    }
}
