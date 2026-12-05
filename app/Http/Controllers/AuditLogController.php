<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'action' => ['nullable', 'string', 'max:80'],
        ]);
        $tenantId = (int) $request->user()->tenant_id;
        $query = DB::table('audit_logs')
            ->leftJoin('users', function ($join): void {
                $join->on('users.id', '=', 'audit_logs.user_id')
                    ->on('users.tenant_id', '=', 'audit_logs.tenant_id');
            })
            ->where('audit_logs.tenant_id', $tenantId)
            ->select([
                'audit_logs.id',
                'audit_logs.action',
                'audit_logs.subject_type',
                'audit_logs.subject_id',
                'audit_logs.reference',
                'audit_logs.reason',
                'audit_logs.before',
                'audit_logs.after',
                'audit_logs.ip',
                'audit_logs.created_at',
                'users.name as user_name',
                'users.email as user_email',
            ])
            ->when($data['from'] ?? null, fn ($query, $from) => $query->whereDate('audit_logs.created_at', '>=', $from))
            ->when($data['to'] ?? null, fn ($query, $to) => $query->whereDate('audit_logs.created_at', '<=', $to))
            ->when($data['action'] ?? null, fn ($query, $action) => $query->where('audit_logs.action', $action));

        $actions = DB::table('audit_logs')->where('tenant_id', $tenantId)
            ->distinct()->orderBy('action')->pluck('action');
        $logs = $query->orderByDesc('audit_logs.id')->paginate(30)->withQueryString();

        return view('audit.index', compact('logs', 'actions', 'data'));
    }
}
