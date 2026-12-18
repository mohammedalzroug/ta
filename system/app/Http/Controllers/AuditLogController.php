<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = AuditLog::with(['user', 'branch'])
            ->when($request->query('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where('description', 'like', "%{$v}%"))
            ->latest('id')->paginate(per_page(50))->withQueryString();

        return view('audit.index', ['logs' => $logs, 'users' => User::orderBy('name')->get()]);
    }
}
