<?php

namespace Tests\Feature;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Branch;
use App\Models\FiscalYear;
use App\Models\Setting;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalServiceTest extends TestCase
{
    use RefreshDatabase;

    private JournalService $journal;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->journal = app(JournalService::class);
        $this->branch = Branch::create(['code' => 'B1', 'name' => 'الرئيسي']);
        app(AccountService::class)->ensureBranchAccounts($this->branch);
    }

    private function cash(): string
    {
        return "cash_lyd.branch.{$this->branch->id}";
    }

    private function postEntry(array $lines, array $extra = [], array $options = [])
    {
        return $this->journal->post(array_merge([
            'entry_date' => now()->toDateString(),
            'description' => 'اختبار',
            'branch_id' => $this->branch->id,
            'lines' => $lines,
        ], $extra), $options);
    }

    public function test_posts_balanced_entry_with_sequential_number(): void
    {
        $e1 = $this->postEntry([['account' => 'exp_rent', 'debit' => '1500'], ['account' => $this->cash(), 'credit' => '1500']]);
        $e2 = $this->postEntry([['account' => 'exp_misc', 'debit' => '10.5'], ['account' => $this->cash(), 'credit' => '10.5']]);

        $this->assertSame('1500.000', $e1->total);
        $this->assertStringEndsWith('-00001', $e1->number);
        $this->assertStringEndsWith('-00002', $e2->number);
        $this->assertSame($this->branch->id, $e1->lines[1]->branch_id);
    }

    public function test_rejects_unbalanced_entry(): void
    {
        $this->expectException(AccountingException::class);
        $this->expectExceptionMessage('غير متوازن');
        $this->postEntry([['account' => 'exp_rent', 'debit' => '100'], ['account' => $this->cash(), 'credit' => '99.999']]);
    }

    public function test_rejects_group_account(): void
    {
        $this->expectExceptionMessage('حساب تجميعي');
        $this->postEntry([['account' => 'cash_lyd', 'debit' => '100'], ['account' => 'capital', 'credit' => '100']]);
    }

    public function test_rejects_line_with_both_debit_and_credit(): void
    {
        $this->expectExceptionMessage('إما مدين أو دائن');
        $this->postEntry([['account' => 'exp_rent', 'debit' => '100', 'credit' => '100'], ['account' => $this->cash(), 'credit' => '0']]);
    }

    public function test_rejects_non_manual_account_in_manual_entry(): void
    {
        $this->expectExceptionMessage('لا يقبل القيود اليدوية');
        $this->postEntry([['account' => "inventory.branch.{$this->branch->id}", 'debit' => '100'], ['account' => 'capital', 'credit' => '100']], [], ['manual' => true]);
    }

    public function test_rejects_dates_outside_open_fiscal_year_or_locked_period(): void
    {
        try {
            $this->postEntry([['account' => 'exp_rent', 'debit' => '1'], ['account' => $this->cash(), 'credit' => '1']], ['entry_date' => '2001-01-01']);
            $this->fail('expected exception');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('لا توجد سنة مالية', $e->getMessage());
        }

        Setting::put('locked_until', now()->toDateString());
        $this->expectExceptionMessage('مقفلة');
        $this->postEntry([['account' => 'exp_rent', 'debit' => '1'], ['account' => $this->cash(), 'credit' => '1']]);
    }

    public function test_rejects_closed_fiscal_year(): void
    {
        FiscalYear::current()->update(['status' => 'closed']);
        $this->expectExceptionMessage('مقفلة');
        $this->postEntry([['account' => 'exp_rent', 'debit' => '1'], ['account' => $this->cash(), 'credit' => '1']]);
    }

    public function test_usd_line_converts_at_rate_and_tracks_dollars(): void
    {
        $entry = $this->postEntry([
            ['account' => 'usd_safe', 'fx_debit' => '100', 'fx_rate' => '7.32'],
            ['account' => $this->cash(), 'credit' => '732'],
        ]);
        $line = $entry->lines[0];
        $this->assertSame('732.000', $line->debit);
        $this->assertSame('USD', $line->currency_code);
        $this->assertSame('100.000', $line->fx_debit);

        $ledger = app(LedgerService::class)->ledger(Account::bySystemKey('usd_safe'), '2000-01-01', '2100-01-01');
        $this->assertSame('100.000', $ledger['closing_fx']);
        $this->assertSame('732.000', $ledger['closing']);
    }

    public function test_usd_account_requires_dollar_amount(): void
    {
        $this->expectExceptionMessage('حساب بالدولار');
        $this->postEntry([['account' => 'usd_safe', 'debit' => '732'], ['account' => $this->cash(), 'credit' => '732']]);
    }

    public function test_reversal_cancels_effect_and_cannot_repeat(): void
    {
        $entry = $this->postEntry([
            ['account' => 'usd_safe', 'fx_debit' => '50', 'fx_rate' => '7.1'],
            ['account' => $this->cash(), 'credit' => '355'],
        ]);
        $reversal = $this->journal->reverse($entry, now()->toDateString(), 'خطأ');

        $this->assertSame('reversed', $entry->fresh()->status);
        $this->assertSame($entry->id, $reversal->reversal_of_id);
        $ledger = app(LedgerService::class);
        $this->assertSame('0.000', $ledger->balance(Account::bySystemKey('usd_safe')));
        $this->assertSame('0.000', $ledger->ledger(Account::bySystemKey('usd_safe'), '2000-01-01', '2100-01-01')['closing_fx']);

        $this->expectExceptionMessage('معكوس مسبقاً');
        $this->journal->reverse($entry->fresh(), now()->toDateString(), 'مرة ثانية');
    }

    public function test_posted_entries_cannot_be_edited_or_deleted(): void
    {
        $entry = $this->postEntry([['account' => 'exp_rent', 'debit' => '100'], ['account' => $this->cash(), 'credit' => '100']]);

        try {
            $entry->update(['description' => 'تغيير']);
            $this->fail('update should fail');
        } catch (AccountingException) {
        }
        try {
            $entry->lines[0]->update(['debit' => '1']);
            $this->fail('line update should fail');
        } catch (AccountingException) {
        }
        $this->expectException(AccountingException::class);
        $entry->delete();
    }

    public function test_trial_balance_is_balanced_and_rolls_up_groups(): void
    {
        $this->postEntry([['account' => $this->cash(), 'debit' => '10000'], ['account' => 'capital', 'credit' => '10000']]);
        $this->postEntry([['account' => 'exp_rent', 'debit' => '2500'], ['account' => $this->cash(), 'credit' => '2500']]);

        $tb = app(LedgerService::class)->trialBalance(now()->startOfYear()->toDateString(), now()->toDateString());
        $this->assertTrue($tb['balanced']);
        $this->assertSame('10000.000', $tb['totals']['close_d']);
        $assets = collect($tb['rows'])->first(fn ($r) => $r['account']->code === '1');
        $this->assertSame('7500.000', $assets['close_d']);
    }

    public function test_branch_creation_makes_cash_and_inventory_accounts(): void
    {
        $this->assertNotNull(Account::where('system_key', "cash_lyd.branch.{$this->branch->id}")->first());
        $inv = Account::where('system_key', "inventory.branch.{$this->branch->id}")->first();
        $this->assertSame('110801', $inv->code);
        $this->assertFalse($inv->allow_manual);
    }

    public function test_valuation_method_locks_after_first_entry(): void
    {
        $year = FiscalYear::current();
        $this->assertFalse($year->valuationLocked());
        $this->postEntry([['account' => 'exp_rent', 'debit' => '1'], ['account' => $this->cash(), 'credit' => '1']]);
        $this->assertTrue($year->valuationLocked());
    }
}
