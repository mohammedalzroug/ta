<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit()
    {
        return view('profile.password');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::min(6)],
        ]);
        $request->user()->update(['password' => $data['password']]);
        AuditLog::record('user.password', 'تغيير كلمة المرور');

        return redirect()->route('dashboard')->with('success', 'تم تغيير كلمة المرور.');
    }
}
