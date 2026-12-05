<?php

namespace App\Http\Controllers;

use App\Domain\Security\PermissionMatrix;
use App\Services\Audit\AuditLogger;
use App\Services\Loans\LoanDisbursementService;
use App\Services\Loans\LoanQuoteService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoanApplicationController extends Controller
{
    public function quote(Request $request, TenantContext $tenantContext, LoanQuoteService $quotes): View
    {
        $request->user()->member()
            ->where('tenant_id', $tenantContext->id())
            ->where('status', 'active')
            ->firstOrFail();
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $version = $this->activeProductVersion((int) $data['product_id'], $tenantContext->id());
        $data['due_date'] = $this->finalDueDate($request, $version);
        $quote = $quotes->quote($version, $data['amount'], $data['due_date']);

        return view('portal.loan-quote', [
            'product' => $version,
            'form' => $data,
            'quote' => $quote,
        ]);
    }

    public function store(Request $request, TenantContext $tenantContext, LoanQuoteService $quotes): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $version = $this->activeProductVersion((int) $data['product_id'], $tenantContext->id());
        $data['due_date'] = $this->finalDueDate($request, $version);
        $quote = $quotes->quote($version, $data['amount'], $data['due_date']);
        $member = $request->user()->member()
            ->where('tenant_id', $tenantContext->id())
            ->where('status', 'active')
            ->firstOrFail();

        $applicationId = DB::transaction(function () use ($data, $quote, $version, $member, $request, $tenantContext): int {
            $applicationId = DB::table('loan_applications')->insertGetId([
                'tenant_id' => $tenantContext->id(),
                'member_id' => $member->id,
                'loan_product_version_id' => $version->id,
                'amount' => $data['amount'],
                'instalments' => $quote['instalments'],
                'reason' => trim($data['reason']),
                'requested_due_date' => $data['due_date'],
                'quoted_total' => $quote['total'],
                'quoted_interest' => $quote['interest'],
                'quote_schedule' => json_encode($quote['schedule'], JSON_THROW_ON_ERROR),
                'status' => 'pending_approval',
                'prepared_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            app(AuditLogger::class)->log(
                'loan.application.submitted',
                (int) $request->user()->id,
                'loan_application',
                $applicationId,
                $member->member_no,
                after: [
                    'product' => $version->product_name,
                    'amount' => $data['amount'],
                    'requested_due_date' => $data['due_date'],
                    'quoted_total' => $quote['total'],
                    'status' => 'pending_approval',
                ],
                tenantId: $tenantContext->id(),
            );

            return $applicationId;
        });

        return redirect()->route('portal.home')
            ->with('status', "Loan request #{$applicationId} submitted for SACCO review.");
    }

    public function index(TenantContext $tenantContext): View
    {
        $isDisbursementApprover = PermissionMatrix::can(
            auth()->user()?->role,
            'loans.disburse.approve',
        );
        $applicationsQuery = DB::table('loan_applications as applications')
            ->join('members', function ($join): void {
                $join->on('members.id', '=', 'applications.member_id')
                    ->on('members.tenant_id', '=', 'applications.tenant_id');
            })
            ->join('loan_product_versions as versions', function ($join): void {
                $join->on('versions.id', '=', 'applications.loan_product_version_id')
                    ->on('versions.tenant_id', '=', 'applications.tenant_id');
            })
            ->join('loan_products as products', function ($join): void {
                $join->on('products.id', '=', 'versions.loan_product_id')
                    ->on('products.tenant_id', '=', 'applications.tenant_id');
            })
            ->leftJoin('users as preparers', function ($join): void {
                $join->on('preparers.id', '=', 'applications.prepared_by')
                    ->on('preparers.tenant_id', '=', 'applications.tenant_id');
            })
            ->where('applications.tenant_id', $tenantContext->id())
            ->whereIn('applications.status', ['pending_approval', 'approved', 'rejected', 'disbursed'])
            ->leftJoin('loans', function ($join): void {
                $join->on('loans.loan_application_id', '=', 'applications.id')
                    ->on('loans.tenant_id', '=', 'applications.tenant_id');
            })
            ->orderByRaw("CASE applications.status WHEN 'pending_approval' THEN 0 ELSE 1 END")
            ->orderByDesc('applications.created_at')
            ->select([
                'applications.id',
                'applications.amount',
                'applications.instalments',
                'applications.status',
                'applications.reason',
                'applications.requested_due_date',
                'applications.quoted_total',
                'applications.quoted_interest',
                'applications.quote_schedule',
                'applications.decision_reason',
                'applications.prepared_by',
                'applications.decided_by',
                'applications.disbursement_decided_by',
                'applications.disbursement_decided_at',
                'applications.disbursement_decision_reason',
                'applications.created_at',
                'loans.loan_no',
                'loans.disbursed_on',
                'members.full_name',
                'members.member_no',
                'products.name as product_name',
                'versions.annual_rate_percent',
                'versions.interest_method',
                'versions.payment_frequency',
                'preparers.name as preparer_name',
            ])
            ->when(
                $isDisbursementApprover,
                fn ($query) => $query->where('applications.status', 'approved'),
            );
        $applications = $applicationsQuery->paginate(20);

        return view('loans.applications', compact('applications', 'isDisbursementApprover'));
    }

    public function decide(
        Request $request,
        int $application,
        TenantContext $tenantContext,
    ): RedirectResponse {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:decision,rejected'],
        ]);
        $status = DB::transaction(function () use ($application, $data, $request, $tenantContext): string {
            $record = DB::table('loan_applications')
                ->where('tenant_id', $tenantContext->id())
                ->where('id', $application)
                ->lockForUpdate()
                ->first();
            abort_unless($record, 404);
            if ($record->status !== 'pending_approval') {
                throw ValidationException::withMessages(['decision' => 'This loan request has already been reviewed.']);
            }

            $status = $data['decision'];

            DB::table('loan_applications')
                ->where('tenant_id', $tenantContext->id())
                ->where('id', $application)
                ->update([
                    'status' => $status,
                    'decided_by' => $request->user()->id,
                    'decision_reason' => $data['reason'] ?? null,
                    'updated_at' => now(),
                ]);

            app(AuditLogger::class)->log(
                'loan.application.'.$status,
                (int) $request->user()->id,
                'loan_application',
                $application,
                (string) $application,
                $data['reason'] ?? null,
                ['status' => $record->status],
                ['status' => $status],
                $tenantContext->id(),
            );

            return $status;
        });

        $message = $status === 'approved'
            ? "Loan request #{$application} approved and awaiting independent disbursement approval."
            : "Loan request #{$application} rejected.";

        return redirect()->route('loan-applications.index')
            ->with('status', $message);
    }

    public function decideDisbursement(
        Request $request,
        int $application,
        TenantContext $tenantContext,
        LoanDisbursementService $disbursements,
    ): RedirectResponse {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'disbursed_on' => ['required_if:decision,approved', 'nullable', 'date', 'before_or_equal:today'],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:decision,rejected'],
        ]);

        $result = DB::transaction(function () use ($application, $data, $request, $tenantContext, $disbursements): array {
            $record = DB::table('loan_applications')
                ->where('tenant_id', $tenantContext->id())
                ->where('id', $application)
                ->lockForUpdate()
                ->first();
            abort_unless($record, 404);
            if ($record->status !== 'approved' || $record->disbursement_decided_by !== null) {
                throw ValidationException::withMessages([
                    'decision' => 'This loan is not waiting for disbursement approval.',
                ]);
            }
            if ($record->decided_by === null
                || (int) $record->decided_by === (int) $request->user()->id
                || (int) $record->prepared_by === (int) $request->user()->id) {
                throw ValidationException::withMessages([
                    'decision' => 'A different authorized staff member must approve this disbursement.',
                ]);
            }
            if (DB::table('loans')
                ->where('tenant_id', $tenantContext->id())
                ->where('loan_application_id', $application)
                ->exists()) {
                throw ValidationException::withMessages([
                    'decision' => 'A loan record already exists for this application.',
                ]);
            }

            $actorId = (int) $request->user()->id;
            $approved = $data['decision'] === 'approved';
            $status = $approved ? 'disbursed' : 'rejected';
            $disbursement = $approved
                ? $disbursements->disburse($record, $actorId, $data['disbursed_on'])
                : null;

            DB::table('loan_applications')
                ->where('tenant_id', $tenantContext->id())
                ->where('id', $application)
                ->update([
                    'status' => $status,
                    'disbursement_decided_by' => $actorId,
                    'disbursement_decided_at' => now(),
                    'disbursement_decision_reason' => $data['reason'] ?? null,
                    'updated_at' => now(),
                ]);

            app(AuditLogger::class)->log(
                $approved ? 'loan.disbursement.approved' : 'loan.disbursement.rejected',
                $actorId,
                'loan_application',
                $application,
                (string) $application,
                $data['reason'] ?? null,
                ['status' => 'approved'],
                ['status' => $status],
                $tenantContext->id(),
            );

            if ($disbursement) {
                app(AuditLogger::class)->log(
                    'loan.disbursed',
                    $actorId,
                    'loan',
                    $disbursement['loan_id'],
                    $disbursement['loan_no'],
                    after: [
                        'application_id' => $application,
                        'principal' => $record->amount,
                        'disbursed_on' => $disbursement['disbursed_on'],
                    ],
                    tenantId: $tenantContext->id(),
                );
            }

            return ['status' => $status, 'loan' => $disbursement];
        });

        $message = $result['loan']
            ? "Loan {$result['loan']['loan_no']} independently approved and disbursed."
            : "Disbursement for loan request #{$application} rejected.";

        return redirect()->route('loan-applications.index')->with('status', $message);
    }

    private function activeProductVersion(int $versionId, int $tenantId): object
    {
        $version = DB::table('loan_product_versions as versions')
            ->join('loan_products as products', function ($join): void {
                $join->on('products.id', '=', 'versions.loan_product_id')
                    ->on('products.tenant_id', '=', 'versions.tenant_id');
            })
            ->where('versions.tenant_id', $tenantId)
            ->where('versions.id', $versionId)
            ->where('products.is_active', true)
            ->whereDate('versions.effective_from', '<=', today()->toDateString())
            ->select('versions.*', 'products.name as product_name')
            ->first();

        if (! $version) {
            throw ValidationException::withMessages(['product_id' => 'Choose an active loan product offered by your SACCO.']);
        }
        if ($version->expected_repayment_date !== null
            && $version->expected_repayment_date <= today()->toDateString()) {
            throw ValidationException::withMessages(['product_id' => 'This loan product repayment date has passed. Contact the SACCO for revised loan terms.']);
        }

        $latestVersion = DB::table('loan_product_versions')
            ->where('tenant_id', $tenantId)
            ->where('loan_product_id', $version->loan_product_id)
            ->whereDate('effective_from', '<=', today()->toDateString())
            ->max('version');
        if ((int) $latestVersion !== (int) $version->version) {
            throw ValidationException::withMessages(['product_id' => 'The loan product terms have changed. Refresh My account and calculate a new estimate.']);
        }

        return $version;
    }

    private function finalDueDate(Request $request, object $version): string
    {
        if ($version->expected_repayment_date !== null) {
            return $version->expected_repayment_date;
        }

        return $request->validate([
            'due_date' => ['required', 'date', 'after:today'],
        ])['due_date'];
    }
}
