<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index()
    {
        return view('users.index', ['users' => User::with(['role', 'branch', 'cashAccount'])->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('users.form', ['user' => new User(['is_active' => true]), 'roles' => Role::orderBy('id')->get(), 'branches' => Branch::orderBy('code')->get(), 'boxes' => $this->boxes()]);
    }

    public function store(Request $request)
    {
        $user = User::create($this->validated($request));
        $this->saveBox($request, $user);
        AuditLog::record('user.create', "إضافة المستخدم {$user->username}", $user);

        return redirect()->route('users.index')->with('success', "تمت إضافة المستخدم {$user->name}.");
    }

    public function edit(User $user)
    {
        return view('users.form', ['user' => $user, 'roles' => Role::orderBy('id')->get(), 'branches' => Branch::orderBy('code')->get(), 'boxes' => $this->boxes()]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        if ($user->is(auth()->user()) && (! $data['is_active'] || (int) $data['role_id'] !== $user->role_id)) {
            return back()->withErrors(['role_id' => 'لا يمكنك إيقاف حسابك أو تغيير دورك بنفسك.'])->withInput();
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        $this->saveBox($request, $user);
        AuditLog::record('user.update', "تعديل المستخدم {$user->username}", $user);

        return redirect()->route('users.index')->with('success', 'تم حفظ المستخدم.');
    }

    /** حسابات «الصندوق — دينار» التي يمكن ربطها بمستخدم (عدا خزائن الإيرادات) */
    private function boxes()
    {
        $all = \App\Models\Account::query()->get(['id', 'parent_id']);
        $ids = \App\Models\Account::bySystemKey('cash_lyd')->descendantIds($all);

        return \App\Models\Account::whereIn('id', $ids)->where('is_group', false)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('system_key')->orWhere('system_key', 'not like', 'revenue_safe.%'))->orderBy('code')->get();
    }

    private function saveBox(Request $request, User $user): void
    {
        $choice = $request->input('cash_box');
        if ($choice === 'new') {
            $user->forceFill(['cash_account_id' => null])->save();
            app(\App\Services\Finance\CashBoxService::class)->createFor($user);
        } elseif ($choice !== null) {
            app(\App\Services\Finance\CashBoxService::class)->link($user, $choice === '' ? null : (int) $choice);
        }
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users')->ignore($user)],
            'phone' => 'nullable|string|max:30',
            'password' => [$user ? 'nullable' : 'required', Password::min(6)],
            'role_id' => 'required|exists:roles,id',
            'branch_id' => 'nullable|exists:branches,id',
            'cash_box' => 'nullable|string|max:20',
        ]);
        unset($data['cash_box']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
