<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->string('name')->unique();
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $t->string('employee_number', 20)->unique();
            $t->foreignId('department_id')->constrained()->restrictOnDelete();
            $t->foreignId('manager_id')->nullable()->index()->constrained('employees')->restrictOnDelete();
            $t->string('job_title')->nullable();
            $t->timestamps();
            $t->index('department_id');
        });

        Schema::create('currencies', function (Blueprint $t) {
            $t->char('code', 3)->primary();
            $t->string('name');
            $t->unsignedSmallInteger('decimals')->default(2);
        });

        Schema::create('exchange_rates', function (Blueprint $t) {
            $t->id();
            $t->char('currency', 3);
            $t->foreign('currency')->references('code')->on('currencies');
            // 1 unit of `currency` = `rate` units of the base currency, from `effective_on` onwards.
            $t->decimal('rate', 18, 8);
            $t->date('effective_on');
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['currency', 'effective_on']);
        });

        Schema::create('expense_categories', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name')->unique();
            $t->string('description')->nullable();
            $t->decimal('receipt_required_above', 15, 2)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('spending_limits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->nullable()->constrained('expense_categories')->cascadeOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('period', 12);
            $t->decimal('amount', 15, 2);
            $t->string('enforcement', 8);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->foreignId('category_id')->constrained('expense_categories')->restrictOnDelete();
            $t->date('expense_date');
            $t->string('merchant');
            $t->string('receipt_number', 100)->nullable();
            $t->string('description', 1000)->nullable();
            $t->decimal('amount', 15, 2);
            $t->decimal('tax_amount', 15, 2)->nullable();
            $t->char('currency', 3);
            $t->foreign('currency')->references('code')->on('currencies');
            $t->foreignId('exchange_rate_id')->nullable()->constrained()->restrictOnDelete();
            $t->decimal('exchange_rate', 18, 8);
            $t->decimal('base_amount', 15, 2);
            $t->timestamps();
            $t->index(['employee_id', 'expense_date']);
            $t->index(['category_id', 'expense_date']);
        });

        Schema::create('receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('expense_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $t->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $t->string('path');
            $t->string('preview_path')->nullable();
            $t->string('original_name');
            $t->string('mime_type', 50);
            $t->unsignedInteger('size');
            $t->char('sha256', 64)->index();
            $t->string('status', 12)->default('pending');
            $t->text('ocr_text')->nullable();
            $t->decimal('ocr_confidence', 5, 2)->nullable();
            $t->jsonb('extraction')->nullable();
            $t->string('extraction_source', 20)->nullable();
            $t->string('error')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('expense_reports', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->nullable()->unique();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->string('title');
            $t->string('description', 2000)->nullable();
            $t->date('period_start');
            $t->date('period_end');
            $t->string('status', 24)->default('draft')->index();
            // The line manager this report was routed to when it was submitted.
            $t->foreignId('approver_id')->nullable()->index()->constrained('employees')->restrictOnDelete();
            $t->unsignedSmallInteger('round')->default(0);
            $t->jsonb('policy_flags')->default('[]');
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'status']);
        });

        Schema::create('expense_report_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('expense_report_id')->constrained()->cascadeOnDelete();
            // Unique: an expense can only ever be claimed on one report.
            $t->foreignId('expense_id')->unique()->constrained()->restrictOnDelete();
            // Base-currency amount payable. Frozen on submission; only an adjustment changes it.
            $t->decimal('approved_amount', 15, 2);
            $t->timestamps();
            $t->index('expense_report_id');
        });

        Schema::create('approvals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('expense_report_id')->index()->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->unsignedSmallInteger('round');
            $t->string('stage', 12);
            $t->string('action', 24);
            $t->string('from_status', 24);
            $t->string('to_status', 24);
            $t->string('comment', 2000)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['actor_id', 'action']);
        });

        Schema::create('adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('expense_report_item_id')->index()->constrained()->restrictOnDelete();
            $t->decimal('old_amount', 15, 2);
            $t->decimal('new_amount', 15, 2);
            $t->string('reason', 1000);
            $t->string('status', 12)->default('pending');
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('reimbursements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('expense_report_id')->index()->constrained()->restrictOnDelete();
            $t->decimal('amount', 15, 2);
            $t->string('method', 20);
            $t->string('payment_reference', 100)->unique();
            $t->date('paid_on')->index();
            $t->string('notes', 1000)->nullable();
            $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->index()->constrained()->restrictOnDelete();
            $t->string('action', 60)->index();
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->jsonb('old_values')->nullable();
            $t->jsonb('new_values')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->jsonb('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        $this->constraints();
    }

    /** Rules the database enforces itself, so no application bug can break them. */
    private function constraints(): void
    {
        $checks = [
            'employees' => ['not_own_manager' => 'manager_id IS NULL OR manager_id <> id'],
            'exchange_rates' => ['rate_positive' => 'rate > 0'],
            'spending_limits' => ['amount_positive' => 'amount > 0', 'period' => "period IN ('expense','monthly')", 'enforcement' => "enforcement IN ('warn','block')"],
            'expenses' => ['amount_positive' => 'amount > 0', 'tax' => 'tax_amount IS NULL OR (tax_amount >= 0 AND tax_amount <= amount)', 'rate_positive' => 'exchange_rate > 0'],
            'receipts' => ['status' => "status IN ('pending','processing','completed','failed')"],
            'expense_reports' => [
                'status' => "status IN ('draft','submitted','manager_review','finance_review','correction_requested','approved','rejected','reimbursed')",
                'period' => 'period_end >= period_start',
            ],
            'expense_report_items' => ['amount' => 'approved_amount >= 0'],
            'approvals' => ['stage' => "stage IN ('employee','manager','finance')"],
            'adjustments' => ['amount' => 'new_amount >= 0 AND new_amount <> old_amount', 'status' => "status IN ('pending','approved','declined')", 'four_eyes' => 'decided_by IS NULL OR decided_by <> requested_by'],
            'reimbursements' => ['amount_positive' => 'amount > 0'],
        ];
        foreach ($checks as $table => $rules) {
            foreach ($rules as $name => $sql) {
                DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_{$name}_check CHECK ($sql)");
            }
        }

        DB::statement('CREATE UNIQUE INDEX spending_limits_scope_unique ON spending_limits (category_id, department_id, period) NULLS NOT DISTINCT');
        // The same receipt file cannot back two expenses.
        DB::statement('CREATE UNIQUE INDEX receipts_attached_sha256_unique ON receipts (sha256) WHERE expense_id IS NOT NULL');
        // One open adjustment per item.
        DB::statement("CREATE UNIQUE INDEX adjustments_pending_unique ON adjustments (expense_report_item_id) WHERE status = 'pending'");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION forbid_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION '% is append-only', TG_TABLE_NAME;
            END $$;
            CREATE TRIGGER audit_logs_append_only BEFORE UPDATE OR DELETE ON audit_logs FOR EACH ROW EXECUTE FUNCTION forbid_change();
            CREATE TRIGGER approvals_append_only BEFORE UPDATE OR DELETE ON approvals FOR EACH ROW EXECUTE FUNCTION forbid_change();

            CREATE OR REPLACE FUNCTION reimbursement_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                report_status text;
                payable numeric;
                paid numeric;
            BEGIN
                SELECT status INTO report_status FROM expense_reports WHERE id = NEW.expense_report_id FOR UPDATE;
                IF report_status IS DISTINCT FROM 'approved' THEN
                    RAISE EXCEPTION 'only approved reports can be reimbursed';
                END IF;
                SELECT COALESCE(SUM(approved_amount), 0) INTO payable FROM expense_report_items WHERE expense_report_id = NEW.expense_report_id;
                SELECT COALESCE(SUM(amount), 0) INTO paid FROM reimbursements WHERE expense_report_id = NEW.expense_report_id;
                IF paid + NEW.amount > payable THEN
                    RAISE EXCEPTION 'reimbursement exceeds the approved amount';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER reimbursements_guard BEFORE INSERT ON reimbursements FOR EACH ROW EXECUTE FUNCTION reimbursement_guard();
            CREATE TRIGGER reimbursements_append_only BEFORE UPDATE OR DELETE ON reimbursements FOR EACH ROW EXECUTE FUNCTION forbid_change();

            -- Amounts on a submitted expense are frozen until the report is returned for correction.
            CREATE OR REPLACE FUNCTION expense_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM expense_report_items i JOIN expense_reports r ON r.id = i.expense_report_id
                           WHERE i.expense_id = OLD.id AND r.status NOT IN ('draft', 'correction_requested')) THEN
                    RAISE EXCEPTION 'expense % is locked by a submitted report', OLD.id;
                END IF;
                RETURN COALESCE(NEW, OLD);
            END $$;
            CREATE TRIGGER expenses_locked BEFORE UPDATE OR DELETE ON expenses FOR EACH ROW EXECUTE FUNCTION expense_guard();
        SQL);
    }

    public function down(): void
    {
        foreach (['notifications', 'audit_logs', 'reimbursements', 'adjustments', 'approvals', 'expense_report_items', 'expense_reports', 'receipts', 'expenses', 'spending_limits', 'expense_categories', 'exchange_rates', 'currencies', 'employees', 'departments'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS forbid_change, reimbursement_guard, expense_guard');
    }
};
