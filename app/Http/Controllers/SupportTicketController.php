<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\SupportTicket;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function index(TenantContext $tenantContext): View
    {
        $tickets = SupportTicket::query()
            ->with(['member', 'assignee'])
            ->where('tenant_id', $tenantContext->id())
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('support-tickets.index', compact('tickets'));
    }

    public function store(Request $request, TenantContext $tenantContext): RedirectResponse
    {
        $member = $request->user()->member()
            ->where('tenant_id', $tenantContext->id())
            ->firstOrFail();

        $data = $request->validate([
            'category' => ['required', 'string', 'in:general,loan,savings,account,other'],
            'subject' => ['required', 'string', 'min:3', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'priority' => ['sometimes', 'string', 'in:low,normal,high,urgent'],
        ]);

        $ticket = SupportTicket::query()->create([
            'tenant_id' => $tenantContext->id(),
            'member_id' => $member->id,
            'category' => $data['category'],
            'subject' => trim($data['subject']),
            'message' => trim($data['message']),
            'priority' => $data['priority'] ?? 'normal',
            'status' => 'new',
        ]);

        app(AuditLogger::class)->log(
            'support_ticket.created',
            (int) $request->user()->id,
            SupportTicket::class,
            (int) $ticket->id,
            $ticket->subject,
            reason: 'Member support request submitted',
            after: [
                'category' => $ticket->category,
                'priority' => $ticket->priority,
                'status' => $ticket->status,
            ],
            tenantId: $tenantContext->id(),
        );

        return back()->with('status', 'Your support request has been submitted. The SACCO team will review it soon.');
    }

    public function update(Request $request, TenantContext $tenantContext, SupportTicket $ticket): RedirectResponse
    {
        abort_unless($ticket->tenant_id === $tenantContext->id(), 404);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:new,in_progress,resolved,closed'],
            'priority' => ['sometimes', 'string', 'in:low,normal,high,urgent'],
            'response' => ['nullable', 'string', 'max:2000'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $before = [
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'response' => $ticket->response,
            'assigned_to' => $ticket->assigned_to,
        ];

        $ticket->fill([
            'status' => $data['status'],
            'priority' => $data['priority'] ?? $ticket->priority,
            'response' => trim((string) ($data['response'] ?? $ticket->response)),
            'assigned_to' => $data['assigned_to'] ?? $ticket->assigned_to,
        ]);
        $ticket->save();

        app(AuditLogger::class)->log(
            'support_ticket.updated',
            (int) $request->user()->id,
            SupportTicket::class,
            (int) $ticket->id,
            $ticket->subject,
            reason: 'Support ticket status updated',
            before: $before,
            after: [
                'status' => $ticket->status,
                'priority' => $ticket->priority,
                'response' => $ticket->response,
                'assigned_to' => $ticket->assigned_to,
            ],
            tenantId: $tenantContext->id(),
        );

        return back()->with('status', 'Support ticket updated.');
    }
}
