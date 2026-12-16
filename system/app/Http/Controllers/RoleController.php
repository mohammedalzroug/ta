<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RoleController extends Controller
{
    public function index()
    {
        return view('roles.index', ['roles' => Role::withCount(['users', 'permissions'])->orderBy('id')->get()]);
    }

    public function create()
    {
        return $this->form(new Role);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'permissions' => 'array']);
        $role = Role::create(['name' => $data['name'], 'key' => 'role_'.Str::lower(Str::random(8))]);
        $role->permissions()->sync($data['permissions'] ?? []);
        AuditLog::record('role.create', "إضافة الدور {$role->name}", $role);

        return redirect()->route('roles.index')->with('success', 'تمت إضافة الدور.');
    }

    public function edit(Role $role)
    {
        return $this->form($role);
    }

    public function update(Request $request, Role $role)
    {
        abort_if($role->isAdmin(), 403, 'دور المدير العام له كل الصلاحيات ولا يُعدّل.');
        $data = $request->validate(['name' => 'required|string|max:100', 'permissions' => 'array']);
        $role->update(['name' => $data['name']]);
        $role->permissions()->sync($data['permissions'] ?? []);
        AuditLog::record('role.update', "تعديل صلاحيات الدور {$role->name}", $role, ['permissions' => $role->permissions()->pluck('key')]);

        return redirect()->route('roles.index')->with('success', 'تم حفظ الصلاحيات.');
    }

    private function form(Role $role)
    {
        return view('roles.form', [
            'role' => $role,
            'groups' => Permission::orderBy('id')->get()->groupBy('group'),
            'selected' => $role->exists ? $role->permissions()->pluck('permissions.id')->all() : [],
        ]);
    }
}
