<?php

namespace App\Services\Accounting;

use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class JournalService
{
    public function __construct(private TenantContext $tenantContext) {}

    /** @param array<int,array{account_code:string,debit?:string,credit?:string}> $lines */
    public function post(string $reference, string $date, string $description, array $lines, ?int $userId = null, ?int $reversesId = null): int
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('A journal needs at least two lines.');
        }
        $debits = '0.00';
        $credits = '0.00';
        foreach ($lines as $l) {
            $d = $l['debit'] ?? '0';
            $c = $l['credit'] ?? '0';
            if (bccomp($d, '0', 2) < 0 || bccomp($c, '0', 2) < 0) {
                throw new InvalidArgumentException('Negative amounts are not allowed.');
            }
            if (bccomp($d, '0', 2) > 0 && bccomp($c, '0', 2) > 0) {
                throw new InvalidArgumentException('A line cannot be both debit and credit.');
            }
            $debits = bcadd($debits, $d, 2);
            $credits = bcadd($credits, $c, 2);
        }
        if (bccomp($debits, $credits, 2) !== 0 || bccomp($debits, '0', 2) === 0) {
            throw new InvalidArgumentException('Journal is unbalanced or empty.');
        }

        return DB::transaction(function () use ($reference, $date, $description, $lines, $userId, $reversesId) {
            $tenantId = $this->tenantContext->id();
            $tenant = DB::table('tenants')->where('id', $tenantId)->firstOrFail();
            $closed = DB::table('fiscal_periods')->where('tenant_id', $tenantId)->where('status', 'closed')
                ->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->exists();
            if ($closed) {
                throw new InvalidArgumentException('The fiscal period is closed.');
            }

            $id = DB::table('journal_entries')->insertGetId([
                'tenant_id' => $tenantId,
                'reference' => $reference, 'business_date' => $date, 'description' => $description,
                'created_by' => $userId, 'reverses_id' => $reversesId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($lines as $l) {
                $accountId = DB::table('chart_of_accounts')->where('tenant_id', $tenantId)
                    ->where('code', $l['account_code'])->where('is_active', true)->value('id');
                if (! $accountId) {
                    throw new InvalidArgumentException("Unknown account {$l['account_code']}.");
                }
                DB::table('journal_lines')->insert([
                    'tenant_id' => $tenantId,
                    'journal_entry_id' => $id, 'account_id' => $accountId,
                    'debit' => $l['debit'] ?? 0, 'credit' => $l['credit'] ?? 0,
                    'currency' => $tenant->currency,
                ]);
            }

            return $id;
        });
    }
}
