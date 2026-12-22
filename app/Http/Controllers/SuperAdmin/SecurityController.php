<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The signed-in administrator's own security status and the platform audit trail. Read-only. */
class SecurityController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('super-admin.security', [
            'admin' => $request->user('super_admin'),
            'entries' => PlatformAuditLog::query()->orderByDesc('created_at')->orderByDesc('id')->paginate(25),
        ]);
    }
}
