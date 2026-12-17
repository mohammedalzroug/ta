<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\AccountService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private Branch $b1;

    private Branch $b2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        $this->b2 = Branch::create(['code' => 'B2', 'name' => 'الثاني']);
        app(AccountService::class)->ensureBranchAccounts($this->b1);
        app(AccountService::class)->ensureBranchAccounts($this->b2);
    }

    private function user(string $role, ?Branch $branch = null): User
    {
        return User::create(['name' => $role, 'username' => $role.rand(1, 9999), 'password' => 'secret12',
            'role_id' => Role::where('key', $role)->value('id'), 'branch_id' => $branch?->id]);
    }

    public function test_guest_is_redirected_to_login_and_can_log_in(): void
    {
        $this->get('/')->assertRedirect('/login');
        $u = $this->user('admin');
        $this->post('/login', ['username' => $u->username, 'password' => 'secret12'])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('مرحباً');
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $u = $this->user('admin');
        $u->update(['is_active' => false]);
        $this->post('/login', ['username' => $u->username, 'password' => 'secret12'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_cashier_cannot_open_accounting_screens(): void
    {
        $this->actingAs($this->user('cashier', $this->b1));
        $this->get('/')->assertRedirect('/sales/new/pos'); // موظف المبيعات يدخل مباشرة إلى نقطة البيع
        foreach (['/journal', '/journal/create', '/accounts', '/reports/trial-balance', '/settings', '/users'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_admin_can_open_every_screen(): void
    {
        $this->actingAs($this->user('admin'));
        foreach (['/', '/journal', '/journal/create', '/accounts', '/accounts/create', '/reports/ledger', '/reports/trial-balance',
            '/rates', '/branches', '/users', '/roles', '/settings', '/audit', '/password'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_manual_entry_via_http_and_accounting_error_is_shown(): void
    {
        $this->actingAs($this->user('accountant'));
        $cash = \App\Models\Account::where('system_key', "cash_lyd.branch.{$this->b1->id}")->value('id');
        $rent = \App\Models\Account::where('system_key', 'exp_rent')->value('id');

        $this->post('/journal', [
            'entry_date' => now()->toDateString(), 'description' => 'إيجار', 'branch_id' => $this->b1->id,
            'lines' => [['account_id' => $rent, 'debit' => '900'], ['account_id' => $cash, 'credit' => '800']],
        ])->assertSessionHasErrors('accounting');

        // لا يُصرف من الصندوق أكثر من رصيده
        $rentEntry = ['entry_date' => now()->toDateString(), 'description' => 'إيجار', 'branch_id' => $this->b1->id,
            'lines' => [['account_id' => $rent, 'debit' => '900'], ['account_id' => $cash, 'credit' => '900']]];
        $this->post('/journal', $rentEntry)->assertSessionHasErrors('accounting');
        $this->assertStringContainsString('لا يمكن الصرف', session('errors')->first('accounting'));
        $this->assertDatabaseCount('journal_entries', 0);

        app(\App\Services\Accounting\JournalService::class)->post(['entry_date' => now()->toDateString(), 'description' => 'تمويل', 'branch_id' => $this->b1->id,
            'lines' => [['account_id' => $cash, 'debit' => '1000'], ['account' => 'capital', 'credit' => '1000']]]);
        $this->post('/journal', $rentEntry)->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseCount('journal_entries', 2);
        // تاريخ سابق للتمويل: الرصيد في ذلك اليوم صفر
        $this->post('/journal', array_merge($rentEntry, ['entry_date' => now()->subDay()->toDateString(),
            'lines' => [['account_id' => $rent, 'debit' => '50'], ['account_id' => $cash, 'credit' => '50']]]))->assertSessionHasErrors('accounting');
    }

    public function test_branch_user_cannot_post_to_another_branch(): void
    {
        $role = Role::create(['key' => 'branch_acc', 'name' => 'محاسب فرع']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('key', ['journal.view', 'journal.create'])->pluck('id'));
        $u = User::create(['name' => 'x', 'username' => 'bx', 'password' => 'secret12', 'role_id' => $role->id, 'branch_id' => $this->b1->id]);
        $this->actingAs($u);
        $cash = \App\Models\Account::where('system_key', "cash_lyd.branch.{$this->b2->id}")->value('id');
        $rent = \App\Models\Account::where('system_key', 'exp_rent')->value('id');

        $this->post('/journal', [
            'entry_date' => now()->toDateString(), 'description' => 'x', 'branch_id' => $this->b2->id,
            'lines' => [['account_id' => $rent, 'debit' => '1'], ['account_id' => $cash, 'credit' => '1']],
        ])->assertForbidden();
    }

    public function test_valuation_change_blocked_after_entries(): void
    {
        $this->actingAs($this->user('admin'));
        $year = \App\Models\FiscalYear::current();
        $this->put("/settings/years/{$year->id}", ['valuation_method' => 'fifo'])->assertSessionHasNoErrors();
        $this->assertSame('fifo', $year->fresh()->valuation_method);

        $cash = "cash_lyd.branch.{$this->b1->id}";
        app(\App\Services\Accounting\JournalService::class)->post(['entry_date' => now()->toDateString(), 'description' => 'x',
            'lines' => [['account' => 'exp_rent', 'debit' => '1'], ['account' => 'capital', 'credit' => '1']]]);
        $this->put("/settings/years/{$year->id}", ['valuation_method' => 'average'])->assertSessionHasErrors('valuation_method');
        $this->assertSame('fifo', $year->fresh()->valuation_method);
    }

    public function test_demo_seed_produces_balanced_books(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $tb = app(\App\Services\Accounting\LedgerService::class)->trialBalance('2000-01-01', now()->toDateString());
        $this->assertTrue($tb['balanced']);
    }
}
