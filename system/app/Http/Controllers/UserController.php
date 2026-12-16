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
        return view('users.index', ['users' => User::with(['role', 'branch'])->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('users.form', ['user' => new User(['is_active' => true]), 'roles' => Role::orderBy('id')->get(), 'branches' => Branch::orderBy('code')->get()]);
    }

    public function store(Request $request)
    {
        $user = User::create($this->validated($request));
        AuditLog::record('user.create', "إضافة المستخدم {$user->username}", $user);

        return redirect()->route('users.index')->with('success', "تمت إضافة المستخدم {$user->name}.");
    }

    public function edit(User $user)
    {
        return view('users.form', ['user' => $user, 'roles' => Role::orderBy('id')->get(), 'branches' => Branch::orderBy('code')->get()]);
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
        AuditLog::record('user.update', "تعديل المستخدم {$user->username}", $user);

        return redirect()->route('users.index')->with('success', 'تم حفظ المستخدم.');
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
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
