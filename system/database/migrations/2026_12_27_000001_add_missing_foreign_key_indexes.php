<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * فهارس أعمدة الربط: MySQL ينشئها تلقائياً مع المفتاح الأجنبي، أما SQLite (نسخة التجربة) فلا.
 * بدونها يصبح فتح قيد أو فاتورة بطيئاً جداً بعد عشرات آلاف الحركات (اكتُشف في محاكاة السنة الكاملة).
 */
return new class extends Migration
{
    private const COLUMNS = [
        'journal_lines' => ['journal_entry_id', 'bank_reconciliation_id'],
        'journal_entries' => ['branch_id', 'fiscal_year_id', 'reversal_of_id'],
        'audit_logs' => ['user_id'],
        'accounts' => ['parent_id'],
        'stock_movements' => ['warehouse_id'],
        'stock_layers' => ['warehouse_id', 'movement_id'],
        'stock_balances' => ['warehouse_id'],
        'stock_documents' => ['warehouse_id', 'journal_entry_id'],
        'stock_document_lines' => ['stock_document_id', 'item_id'],
        'items' => ['category_id'],
        'sales_invoices' => ['customer_id', 'shift_id', 'journal_entry_id', 'seller_id', 'warehouse_id'],
        'sales_invoice_lines' => ['sales_invoice_id', 'item_id'],
        'sales_invoice_services' => ['sales_invoice_id', 'employee_id'],
        'sales_payments' => ['sales_invoice_id', 'account_id'],
        'sales_returns' => ['sales_invoice_id', 'customer_id', 'shift_id', 'journal_entry_id'],
        'sales_return_lines' => ['sales_return_id', 'sales_invoice_line_id', 'item_id'],
        'purchase_invoices' => ['journal_entry_id', 'warehouse_id'],
        'purchase_invoice_lines' => ['purchase_invoice_id', 'item_id'],
        'purchase_costs' => ['purchase_invoice_id', 'journal_entry_id'],
        'purchase_returns' => ['supplier_id', 'journal_entry_id'],
        'purchase_return_lines' => ['purchase_return_id', 'purchase_invoice_line_id', 'item_id'],
        'supplier_payments' => ['supplier_id', 'journal_entry_id'],
        'customer_receipts' => ['customer_id', 'shift_id', 'journal_entry_id'],
        'vouchers' => ['employee_id', 'money_account_id', 'journal_entry_id'],
        'shifts' => ['cash_account_id', 'usd_account_id'],
        'shift_commissions' => ['shift_id', 'employee_id'],
        'payroll_lines' => ['employee_id'],
        'maintenance_jobs' => ['sales_invoice_id', 'customer_id', 'technician_id'],
        'maintenance_job_logs' => ['maintenance_job_id'],
        'delivery_orders' => ['sales_invoice_id', 'delivery_company_id', 'delivery_settlement_id'],
        'card_settlements' => ['journal_entry_id'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $col) {
                if (Schema::hasColumn($table, $col) && ! $this->indexed($table, $col)) {
                    Schema::table($table, fn ($t) => $t->index($col));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $col) {
                if (Schema::hasTable($table) && Schema::hasIndex($table, "{$table}_{$col}_index")) {
                    Schema::table($table, fn ($t) => $t->dropIndex([$col]));
                }
            }
        }
    }

    /** هل يوجد فهرس يبدأ بهذا العمود (ومنها فهرس المفتاح الأجنبي في MySQL) */
    private function indexed(string $table, string $col): bool
    {
        foreach (Schema::getIndexes($table) as $ix) {
            if (($ix['columns'][0] ?? null) === $col) {
                return true;
            }
        }

        return false;
    }
};
