<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * كل جداول النشاط: المحاسبة، العملاء والموردين، المخزون، المبيعات، المشتريات،
 * الموارد البشرية، وعلاقات العملاء. كل جدول يحمل company_id لعزل بيانات كل شركة.
 */
return new class extends Migration
{
    private function money(Blueprint $t, string $col): void
    {
        $t->decimal($col, 14, 2)->default(0);
    }

    public function up(): void
    {
        // ───────────── المحاسبة ─────────────
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->string('code', 20);
            $t->string('name');
            $t->string('name_en')->nullable();
            $t->string('type'); // asset | liability | equity | revenue | expense
            $t->string('system_key')->nullable(); // cash, bank, ar, ap, inventory, sales, vat_out, vat_in, cogs ...
            $t->boolean('is_group')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'code']);
        });

        Schema::create('cost_centers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20)->nullable();
            $t->string('name');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number');
            $t->date('date');
            $t->string('description')->nullable();
            $t->string('source_type')->nullable(); // invoice, purchase, payment, expense, payroll, manual ...
            $t->unsignedBigInteger('source_id')->nullable();
            $this->money($t, 'total');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'date']);
            $t->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained();
            $t->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $this->money($t, 'debit');
            $this->money($t, 'credit');
            $t->string('memo')->nullable();
            $t->index(['company_id', 'account_id']);
        });

        // ───────────── العملاء والموردين ─────────────
        foreach (['customers', 'suppliers'] as $tbl) {
            Schema::create($tbl, function (Blueprint $t) use ($tbl) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('code')->nullable();
                $t->string('name');
                $t->string('phone')->nullable();
                $t->string('email')->nullable();
                $t->string('vat_number', 20)->nullable();
                $t->string('cr_number', 20)->nullable();
                $t->string('city')->nullable();
                $t->string('address')->nullable();
                $this->money($t, 'opening_balance');
                if ($tbl === 'customers') {
                    $this->money($t, 'credit_limit');
                    $t->integer('loyalty_points')->default(0);
                    $t->string('group')->nullable();
                }
                $t->text('notes')->nullable();
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }

        // ───────────── المخزون ─────────────
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('location')->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type')->default('product'); // product | service
            $t->string('sku')->nullable();
            $t->string('barcode')->nullable();
            $t->string('name');
            $t->string('name_en')->nullable();
            $t->string('unit')->default('حبة');
            $this->money($t, 'sale_price');
            $this->money($t, 'cost_price');
            $t->decimal('tax_rate', 5, 2)->default(15);
            $t->boolean('price_includes_tax')->default(false);
            $t->decimal('min_stock', 14, 3)->default(0);
            $t->boolean('active')->default(true);
            $t->text('description')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'barcode']);
        });

        Schema::create('stock_levels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $t->decimal('qty', 14, 3)->default(0);
            $t->unique(['product_id', 'warehouse_id']);
        });

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->string('type'); // sale, purchase, return_in, return_out, adjustment, transfer_in, transfer_out, opening
            $t->decimal('qty', 14, 3); // + داخل / - خارج
            $this->money($t, 'unit_cost');
            $t->string('ref_type')->nullable();
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'product_id']);
        });

        // ───────────── المبيعات ─────────────
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->uuid('uuid');
            $t->string('type')->default('invoice'); // invoice | quote | credit_note
            $t->string('number');
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('related_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $t->date('date');
            $t->date('due_date')->nullable();
            $t->string('status')->default('draft'); // draft, issued, partial, paid, cancelled, accepted (quote), converted
            $t->boolean('is_pos')->default(false);
            $this->money($t, 'subtotal');
            $this->money($t, 'discount');
            $this->money($t, 'tax');
            $this->money($t, 'total');
            $this->money($t, 'paid');
            $this->money($t, 'cost_total');
            $t->text('notes')->nullable();
            $t->text('qr')->nullable();
            $t->timestamp('issued_at')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'type', 'date']);
        });

        Schema::create('invoice_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description');
            $t->decimal('qty', 14, 3);
            $this->money($t, 'unit_price');
            $this->money($t, 'discount');
            $t->decimal('tax_rate', 5, 2)->default(15);
            $this->money($t, 'tax');
            $this->money($t, 'total');
            $this->money($t, 'unit_cost');
        });

        // ───────────── المشتريات ─────────────
        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('type')->default('purchase'); // purchase | order | return
            $t->string('number');
            $t->string('supplier_invoice_no')->nullable();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('related_purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
            $t->date('date');
            $t->date('due_date')->nullable();
            $t->string('status')->default('draft'); // draft, received, partial, paid, cancelled
            $this->money($t, 'subtotal');
            $this->money($t, 'discount');
            $this->money($t, 'tax');
            $this->money($t, 'total');
            $this->money($t, 'paid');
            $t->text('notes')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description');
            $t->decimal('qty', 14, 3);
            $this->money($t, 'unit_cost');
            $this->money($t, 'discount');
            $t->decimal('tax_rate', 5, 2)->default(15);
            $this->money($t, 'tax');
            $this->money($t, 'total');
        });

        // ───────────── المدفوعات والمصروفات ─────────────
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number');
            $t->string('direction'); // in (من عميل) | out (لمورد)
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('account_id')->constrained(); // الصندوق أو البنك
            $t->date('date');
            $this->money($t, 'amount');
            $t->string('method')->default('cash'); // cash, bank, card, cheque
            $t->string('reference')->nullable();
            $t->string('notes')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number');
            $t->date('date');
            $t->foreignId('account_id')->constrained(); // حساب المصروف
            $t->foreignId('paid_from_account_id')->constrained('accounts');
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $this->money($t, 'amount'); // قبل الضريبة
            $this->money($t, 'tax');
            $this->money($t, 'total');
            $t->string('description')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        // ───────────── الموارد البشرية ─────────────
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->foreignId('manager_id')->nullable(); // employee
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code')->nullable();
            $t->string('name');
            $t->string('job_title')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('nationality')->nullable();
            $t->string('id_number')->nullable();
            $t->date('hire_date')->nullable();
            $t->date('contract_end')->nullable();
            $this->money($t, 'basic_salary');
            $this->money($t, 'housing_allowance');
            $this->money($t, 'transport_allowance');
            $this->money($t, 'other_allowance');
            $this->money($t, 'gosi_deduction');
            $t->decimal('annual_leave_days', 5, 1)->default(21);
            $t->string('bank_iban')->nullable();
            $t->string('status')->default('active'); // active, on_leave, terminated
            $t->timestamps();
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->time('check_in')->nullable();
            $t->time('check_out')->nullable();
            $t->string('status')->default('present'); // present, absent, late, leave
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'date']);
        });

        Schema::create('leaves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type')->default('annual'); // annual, sick, unpaid, other
            $t->date('from_date');
            $t->date('to_date');
            $t->unsignedInteger('days')->default(1);
            $t->string('status')->default('pending'); // pending, approved, rejected
            $t->string('reason')->nullable();
            $t->timestamps();
        });

        Schema::create('advances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('paid_from_account_id')->constrained('accounts');
            $t->date('date');
            $this->money($t, 'amount');
            $this->money($t, 'monthly_installment');
            $this->money($t, 'remaining');
            $t->string('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('month', 7); // 2026-12
            $t->string('status')->default('draft'); // draft | posted
            $t->foreignId('paid_from_account_id')->nullable()->constrained('accounts');
            $this->money($t, 'total_gross');
            $this->money($t, 'total_deductions');
            $this->money($t, 'total_net');
            $t->timestamps();
            $t->unique(['company_id', 'month']);
        });

        Schema::create('payslips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $this->money($t, 'basic');
            $this->money($t, 'allowances');
            $this->money($t, 'bonus');
            $this->money($t, 'absence_deduction');
            $this->money($t, 'gosi');
            $this->money($t, 'advance_deduction');
            $this->money($t, 'other_deduction');
            $this->money($t, 'net');
        });

        // ───────────── علاقات العملاء ─────────────
        Schema::create('appointments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->dateTime('starts_at');
            $t->unsignedInteger('duration_minutes')->default(30);
            $t->string('status')->default('scheduled'); // scheduled, done, cancelled, no_show
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('customer_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind')->default('note'); // note, call, visit, whatsapp
            $t->text('body');
            $t->date('follow_up_date')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'customer_notes', 'appointments', 'payslips', 'payroll_runs', 'advances', 'leaves',
            'attendances', 'employees', 'departments', 'expenses', 'payments', 'purchase_items',
            'purchases', 'invoice_items', 'invoices', 'stock_movements', 'stock_levels', 'products',
            'warehouses', 'categories', 'suppliers', 'customers', 'journal_lines', 'journal_entries',
            'cost_centers', 'accounts',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
