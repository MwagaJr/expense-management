<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    public function test_an_employee_can_create_edit_and_delete_a_draft(): void
    {
        $id = $this->actingAs($this->employee)->postJson('/api/v1/expenses', $this->payload())->assertCreated()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.base_amount', '40.00')->json('data.id');
        $this->putJson("/api/v1/expenses/$id", $this->payload(['amount' => '41.50']))->assertOk()->assertJsonPath('data.amount', '41.50');
        $this->getJson('/api/v1/expenses?search=bistro')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/expenses/$id")->assertNoContent();
        $this->assertDatabaseMissing('expenses', ['id' => $id]);
    }

    #[DataProvider('invalid')]
    public function test_bad_input_is_refused(array $bad, string $field): void
    {
        $this->actingAs($this->employee)->postJson('/api/v1/expenses', $this->payload($bad))->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalid(): array
    {
        return [
            'zero amount' => [['amount' => '0'], 'amount'], 'negative' => [['amount' => '-5'], 'amount'], 'three decimals' => [['amount' => '1.005'], 'amount'],
            'tax above amount' => [['tax_amount' => '50'], 'tax_amount'], 'future date' => [['expense_date' => '2999-01-01'], 'expense_date'],
            'no merchant' => [['merchant' => ''], 'merchant'], 'unknown currency' => [['currency' => 'XXX'], 'currency'], 'unknown category' => [['category_id' => 999999], 'category_id'],
        ];
    }

    public function test_a_retired_category_cannot_be_used(): void
    {
        $this->category()->update(['is_active' => false]);
        $this->actingAs($this->employee)->postJson('/api/v1/expenses', $this->payload())->assertJsonValidationErrors('category_id');
    }

    public function test_other_peoples_drafts_are_invisible(): void
    {
        $e = $this->expense();
        foreach ([$this->manager, $this->finance, $this->admin] as $other) {
            $this->actingAs($other)->getJson("/api/v1/expenses/$e->id")->assertNotFound();
            $this->putJson("/api/v1/expenses/$e->id", $this->payload())->assertNotFound();
            $this->deleteJson("/api/v1/expenses/$e->id")->assertNotFound();
        }
    }

    public function test_a_submitted_expense_is_locked_even_at_database_level(): void
    {
        $e = $this->expense();
        $this->submitted(null, [$e]);
        $this->actingAs($this->employee)->putJson("/api/v1/expenses/$e->id", $this->payload())->assertConflict()->assertJsonPath('code', 'locked');
        $this->deleteJson("/api/v1/expenses/$e->id")->assertConflict();

        $this->expectExceptionMessage('locked by a submitted report');
        \DB::update('update expenses set amount = 1 where id = ?', [$e->id]);
    }
}
