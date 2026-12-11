<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReceiptTest extends TestCase
{
    private function upload(string $sample = 'restaurant-eur', ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->employee)->postJson('/api/v1/receipts', ['file' => $this->sample($sample)]);
    }

    /** Real Tesseract on real images; only the field parsing is rule-based. */
    #[DataProvider('samples')]
    public function test_tesseract_reads_real_receipts(string $sample, array $expected): void
    {
        config(['services.openai.key' => null]);
        $id = $this->upload($sample)->assertStatus(202)->json('data.id');
        $data = $this->getJson("/api/v1/receipts/$id")->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.extraction_source', 'rules')->json('data');
        foreach ($expected as $field => $value) {
            $this->assertSame($value, $data['extraction'][$field], $field);
        }
        $this->assertGreaterThan(70, $data['ocr_confidence']);
    }

    public static function samples(): array
    {
        return [
            ['fuel-tzs', ['merchant' => 'KILIMA FUEL STATION', 'date' => '2026-12-03', 'receipt_number' => 'KF-20418', 'total' => '97600.00', 'tax' => '14888.14', 'currency' => 'TZS']],
            ['restaurant-eur', ['merchant' => 'Trattoria Esempio', 'date' => '2026-12-02', 'receipt_number' => '2026-0871', 'total' => '43.00', 'tax' => '3.91', 'currency' => 'EUR']],
            ['hotel-usd', ['merchant' => 'Lakeshore Sample Hotel', 'date' => '2026-12-04', 'receipt_number' => 'LS-77120', 'total' => '291.60', 'tax' => '21.60', 'currency' => 'USD']],
            ['stationery-usd', ['date' => '2026-12-05', 'total' => '51.30', 'currency' => 'USD']],
        ];
    }

    public function test_openai_structures_the_text_and_unprinted_totals_are_flagged(): void
    {
        $answer = ['merchant' => 'Trattoria Esempio', 'date' => '2026-12-02', 'receipt_number' => '2026-0871', 'total' => '99.99', 'tax' => '3.91', 'currency' => 'EUR', 'items' => [['description' => 'Risotto', 'quantity' => 1, 'amount' => '16.50']]];
        Http::fake(['api.openai.com/*' => Http::response($this->aiResponse($answer))]);
        $id = $this->upload()->json('data.id');
        $data = $this->getJson("/api/v1/receipts/$id")->json('data');
        $this->assertSame('openai', $data['extraction_source']);
        $this->assertSame('Risotto', $data['extraction']['items'][0]['description']);
        $this->assertStringContainsString('total was not found', $data['extraction']['warnings'][0]);
        Http::assertSent(fn ($r) => str_contains($r['input'], 'Trattoria') && $r['text']['format']['strict'] === true && $r['store'] === false);
    }

    public function test_if_openai_fails_the_receipt_is_still_read(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'bad key']], 401)]);
        $id = $this->upload()->json('data.id');
        $this->getJson("/api/v1/receipts/$id")->assertJsonPath('data.status', 'completed')->assertJsonPath('data.extraction_source', 'rules')->assertJsonPath('data.extraction.total', '43.00');
    }

    public function test_malformed_ai_values_are_dropped(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiResponse(['merchant' => str_repeat('x', 400), 'date' => '2026-02-31', 'receipt_number' => null, 'total' => 'lots', 'tax' => '-1', 'currency' => 'ZZZ', 'items' => 'none']))]);
        $x = $this->getJson('/api/v1/receipts/'.$this->upload()->json('data.id'))->json('data.extraction');
        $this->assertSame([null, null, null, null, []], [$x['date'], $x['total'], $x['tax'], $x['currency'], $x['items']]);
        $this->assertSame(255, strlen($x['merchant']));
    }

    public function test_only_real_images_and_pdfs_are_accepted(): void
    {
        $this->actingAs($this->employee);
        $this->postJson('/api/v1/receipts', ['file' => UploadedFile::fake()->createWithContent('receipt.png', '<?php echo 1;')])->assertJsonValidationErrors('file');
        $this->postJson('/api/v1/receipts', ['file' => UploadedFile::fake()->create('big.pdf', 11000)])->assertJsonValidationErrors('file');
        $this->postJson('/api/v1/receipts', ['file' => new UploadedFile(base_path('tests/Support/hotel-usd.png'), 'hotel.pdf', null, null, true)])->assertJsonValidationErrors('file');
    }

    public function test_a_blank_image_fails_with_a_helpful_message(): void
    {
        Process::run(['convert', '-size', '600x600', 'xc:white', 'png:/tmp/blank.png']);
        $id = $this->actingAs($this->employee)->postJson('/api/v1/receipts', ['file' => new UploadedFile('/tmp/blank.png', 'blank.png', null, null, true)])->json('data.id');
        $this->getJson("/api/v1/receipts/$id")->assertJsonPath('data.status', 'failed');
        $this->assertStringContainsString('No readable text', Receipt::find($id)->error);
    }

    public function test_a_receipt_backs_one_expense_only(): void
    {
        config(['services.openai.key' => null]);
        [$a, $b] = [$this->upload()->json('data.id'), $this->upload()->json('data.id')];
        $this->postJson('/api/v1/expenses', $this->payload(['receipt_ids' => [$a]]))->assertCreated()->assertJsonCount(1, 'data.receipts');
        $this->postJson('/api/v1/expenses', $this->payload(['receipt_ids' => [$b]]))->assertConflict()->assertJsonPath('code', 'duplicate_receipt');
        $this->upload('restaurant-eur', $this->finance)->assertConflict();
        // People's actions are audited; the OCR job's own progress is not.
        $this->assertSame(['receipt.created', 'receipt.created', 'receipt.updated'], AuditLog::where('subject_type', 'Receipt')->orderBy('id')->pluck('action')->all());
    }

    public function test_receipts_are_private_until_the_report_is_submitted(): void
    {
        config(['services.openai.key' => null]);
        $id = $this->upload()->json('data.id');
        $e = $this->postJson('/api/v1/expenses', $this->payload(['receipt_ids' => [$id]]))->json('data.id');
        $this->get("/api/v1/receipts/$id/preview")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->manager)->getJson("/api/v1/receipts/$id")->assertNotFound();

        $report = $this->draft(null, [Expense::find($e)]);
        $this->act($this->employee, $report, 'submit')->assertOk();
        $this->actingAs($this->manager)->get("/api/v1/receipts/$id/preview")->assertOk();
        $this->get("/api/v1/receipts/$id/file")->assertOk()->assertDownload();
        $this->actingAs($this->user('employee', $this->manager))->getJson("/api/v1/receipts/$id")->assertNotFound();
    }
}
