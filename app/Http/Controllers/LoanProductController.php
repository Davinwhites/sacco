<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditLogger;
use App\Services\Loans\RateFromPaymentService;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoanProductController extends Controller
{
    public function index(TenantContext $tenantContext): View
    {
        $tenantId = $tenantContext->id();
        $latestVersions = DB::table('loan_product_versions')
            ->select('loan_product_id', DB::raw('MAX(version) as latest_version'))
            ->where('tenant_id', $tenantId)
            ->groupBy('loan_product_id');
        $products = DB::table('loan_products as products')
            ->leftJoinSub($latestVersions, 'latest', 'latest.loan_product_id', '=', 'products.id')
            ->leftJoin('loan_product_versions as versions', function ($join): void {
                $join->on('versions.loan_product_id', '=', 'products.id')
                    ->on('versions.version', '=', 'latest.latest_version')
                    ->on('versions.tenant_id', '=', 'products.tenant_id');
            })
            ->where('products.tenant_id', $tenantId)
            ->orderBy('products.name')
            ->select([
                'products.id',
                'products.name',
                'products.is_active',
                'versions.description',
                'versions.version',
                'versions.min_amount',
                'versions.max_amount',
                'versions.annual_rate_percent',
                'versions.annual_penalty_rate_percent',
                'versions.interest_method',
                'versions.max_instalments',
                'versions.compulsory_guarantors',
                'versions.requires_crb',
                'versions.disburse_to_phone',
                'versions.expected_repayment_date',
                'versions.payment_frequency',
                'versions.pricing_principal',
                'versions.target_payment_amount',
                'versions.pricing_instalments',
                'versions.effective_from',
            ])
            ->get();

        return view('loans.products', compact('products'));
    }

    public function store(Request $request, TenantContext $tenantContext, RateFromPaymentService $rates): RedirectResponse
    {
        $request->merge([
            'rate_mode' => $request->input('rate_mode', 'annual_rate'),
            'payment_frequency' => $request->input('payment_frequency', 'monthly'),
        ]);
        $data = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'min_amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'max_amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'annual_penalty_rate_percent' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,4})?$/', 'numeric', 'between:0,999.9999'],
            'compulsory_guarantors' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'requires_crb' => ['nullable', 'boolean'],
            'disburse_to_phone' => ['nullable', 'boolean'],
            'rate_mode' => ['required', Rule::in(['annual_rate', 'target_payment'])],
            'annual_rate_percent' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,4})?$/', 'numeric', 'between:0,999.9999'],
            'rate_period' => ['nullable', Rule::in(['annual', 'monthly', 'weekly', 'daily'])],
            'interest_method' => ['required', Rule::in(['flat', 'reducing'])],
            'payment_frequency' => ['required', Rule::in(['daily', 'weekly', 'monthly'])],
            'max_instalments' => ['required', 'integer', 'between:1,3650'],
            'expected_repayment_date' => ['required', 'date', 'after:today'],
            'pricing_principal' => ['required_if:rate_mode,target_payment', 'nullable', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'target_payment_amount' => ['required_if:rate_mode,target_payment', 'nullable', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'pricing_instalments' => ['required_if:rate_mode,target_payment', 'nullable', 'integer', 'min:1'],
            'effective_from' => ['required', 'date'],
        ]);
        $periodsPerYear = match ($data['payment_frequency']) {
            'daily' => 365,
            'weekly' => 52,
            default => 12,
        };
        if ((int) $data['max_instalments'] > $periodsPerYear * 10) {
            throw ValidationException::withMessages(['max_instalments' => 'The selected payment frequency supports up to ten years of instalments.']);
        }
        $today = CarbonImmutable::today();
        $maximumRepaymentDate = match ($data['payment_frequency']) {
            'daily' => $today->addDays((int) $data['max_instalments']),
            'weekly' => $today->addWeeks((int) $data['max_instalments']),
            default => $today->addMonthsNoOverflow((int) $data['max_instalments']),
        };
        if (CarbonImmutable::parse($data['expected_repayment_date'])->greaterThan($maximumRepaymentDate)) {
            throw ValidationException::withMessages([
                'expected_repayment_date' => 'The expected payoff date exceeds the maximum instalment term for this repayment frequency.',
            ]);
        }
        if (($data['rate_mode'] ?? null) === 'target_payment'
            && (int) ($data['pricing_instalments'] ?? 0) > (int) $data['max_instalments']) {
            throw ValidationException::withMessages(['pricing_instalments' => 'The pricing term cannot exceed the product maximum term.']);
        }

        if (bccomp($data['max_amount'], $data['min_amount'], 2) < 0) {
            throw ValidationException::withMessages(['max_amount' => 'The maximum loan amount must be at least the minimum amount.']);
        }
        if ($data['rate_mode'] === 'target_payment'
            && (bccomp($data['pricing_principal'], $data['min_amount'], 2) < 0
                || bccomp($data['pricing_principal'], $data['max_amount'], 2) > 0)) {
            throw ValidationException::withMessages(['pricing_principal' => 'The pricing example principal must fall within this product’s minimum and maximum loan amounts.']);
        }
        if (empty($data['product_id']) && trim((string) ($data['name'] ?? '')) === '') {
            throw ValidationException::withMessages(['name' => 'Enter a name for the new loan product.']);
        }
        if ($data['rate_mode'] === 'annual_rate' && ! isset($data['annual_rate_percent'])) {
            throw ValidationException::withMessages(['annual_rate_percent' => 'Enter the approved rate or choose target payment pricing.']);
        }
        if ($data['rate_mode'] === 'target_payment' && $data['interest_method'] !== 'reducing') {
            throw ValidationException::withMessages(['interest_method' => 'Target repayment pricing uses reducing-balance interest.']);
        }

        $annualRate = $data['rate_mode'] === 'target_payment'
            ? $rates->annualPercent(
                $data['pricing_principal'],
                $data['target_payment_amount'],
                (int) $data['pricing_instalments'],
                $data['payment_frequency'],
            )
            : $this->annualRateFromPeriod((string) $data['annual_rate_percent'], (string) ($data['rate_period'] ?? 'annual'));
        if (bccomp($annualRate, '999.9999', 4) > 0) {
            throw ValidationException::withMessages(['annual_rate_percent' => 'The converted annual rate cannot exceed 999.9999%.']);
        }

        $tenantId = $tenantContext->id();
        $versionId = DB::transaction(function () use ($data, $annualRate, $tenantId, $request): int {
            if (! empty($data['product_id'])) {
                $product = DB::table('loan_products')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $data['product_id'])
                    ->lockForUpdate()
                    ->first();
                if (! $product) {
                    throw ValidationException::withMessages(['product_id' => 'Choose a loan product belonging to this SACCO.']);
                }
            } else {
                $productId = DB::table('loan_products')->insertGetId([
                    'tenant_id' => $tenantId,
                    'name' => trim($data['name']),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $product = (object) ['id' => $productId, 'name' => trim($data['name'])];
            }

            $version = (int) DB::table('loan_product_versions')
                ->where('tenant_id', $tenantId)
                ->where('loan_product_id', $product->id)
                ->max('version') + 1;
            $versionId = DB::table('loan_product_versions')->insertGetId([
                'tenant_id' => $tenantId,
                'loan_product_id' => $product->id,
                'version' => $version,
                'description' => isset($data['description']) && trim($data['description']) !== ''
                    ? trim($data['description'])
                    : null,
                'min_amount' => $data['min_amount'],
                'max_amount' => $data['max_amount'],
                'annual_rate_percent' => $annualRate,
                'annual_penalty_rate_percent' => $data['annual_penalty_rate_percent'] ?? null,
                'interest_method' => $data['interest_method'],
                'frequency' => in_array($data['payment_frequency'], ['monthly', 'weekly'], true) ? $data['payment_frequency'] : 'monthly',
                'payment_frequency' => $data['payment_frequency'],
                'max_instalments' => $data['max_instalments'],
                'compulsory_guarantors' => $data['compulsory_guarantors'] ?? null,
                'requires_crb' => isset($data['requires_crb']) ? (bool) $data['requires_crb'] : null,
                'disburse_to_phone' => isset($data['disburse_to_phone']) ? (bool) $data['disburse_to_phone'] : null,
                'expected_repayment_date' => $data['expected_repayment_date'],
                'pricing_principal' => $data['rate_mode'] === 'target_payment' ? $data['pricing_principal'] : null,
                'target_payment_amount' => $data['rate_mode'] === 'target_payment' ? $data['target_payment_amount'] : null,
                'pricing_instalments' => $data['rate_mode'] === 'target_payment' ? $data['pricing_instalments'] : null,
                'fee_rules' => null,
                'allocation_order' => json_encode(['fees', 'penalties', 'interest', 'principal']),
                'rounding_scale' => 2,
                'effective_from' => $data['effective_from'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            app(AuditLogger::class)->log(
                'loan.product.terms.created',
                (int) $request->user()->id,
                'loan_product_version',
                $versionId,
                $product->name,
                after: [
                    'product_id' => $product->id,
                    'version' => $version,
                    'description' => isset($data['description']) && trim($data['description']) !== ''
                        ? trim($data['description'])
                        : null,
                    'annual_rate_percent' => $annualRate,
                    'rate_mode' => $data['rate_mode'],
                    'payment_frequency' => $data['payment_frequency'],
                    'interest_method' => $data['interest_method'],
                    'annual_penalty_rate_percent' => $data['annual_penalty_rate_percent'] ?? null,
                    'max_instalments' => $data['max_instalments'],
                    'compulsory_guarantors' => $data['compulsory_guarantors'] ?? null,
                    'requires_crb' => $data['requires_crb'] ?? null,
                    'disburse_to_phone' => $data['disburse_to_phone'] ?? null,
                    'expected_repayment_date' => $data['expected_repayment_date'],
                ],
                tenantId: $tenantId,
            );

            return $versionId;
        });

        return redirect()->route('loan-products.index')
            ->with('status', 'Loan product terms saved.');
    }

    private function annualRateFromPeriod(string $rate, string $period): string
    {
        $periodsPerYear = match ($period) {
            'daily' => 365,
            'weekly' => 52,
            'monthly' => 12,
            default => 1,
        };

        return bcadd(bcmul($rate, (string) $periodsPerYear, 4), '0', 4);
    }

    public function updateStatus(Request $request, int $product, TenantContext $tenantContext): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $productRecord = DB::table('loan_products')
            ->where('tenant_id', $tenantContext->id())
            ->where('id', $product)
            ->first();
        abort_unless($productRecord, 404);

        DB::table('loan_products')
            ->where('tenant_id', $tenantContext->id())
            ->where('id', $product)
            ->update(['is_active' => (bool) $data['is_active'], 'updated_at' => now()]);

        app(AuditLogger::class)->log(
            'loan.product.status.updated',
            (int) $request->user()->id,
            'loan_product',
            $product,
            $productRecord->name,
            before: ['is_active' => (bool) $productRecord->is_active],
            after: ['is_active' => (bool) $data['is_active']],
            tenantId: $tenantContext->id(),
        );

        return redirect()->route('loan-products.index')->with('status', 'Loan product availability updated.');
    }
}
