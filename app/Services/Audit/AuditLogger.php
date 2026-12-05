<?php

namespace App\Services\Audit;

use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Append-only audit trail. NEVER pass passwords, tokens, PINs or full ID numbers in before/after. */
class AuditLogger
{
    private const FORBIDDEN = ['password', 'pin', 'token', 'secret', 'national_id'];

    public function __construct(private TenantContext $tenantContext) {}

    public function log(string $action, ?int $userId, ?string $subjectType = null, ?int $subjectId = null,
        ?string $reference = null, ?string $reason = null, ?array $before = null, ?array $after = null,
        ?int $tenantId = null): void
    {
        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantId ?? $this->tenantContext->id(),
            'user_id' => $userId, 'action' => $action, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'reference' => $reference, 'reason' => $reason,
            'before' => $before ? json_encode($this->scrub($before)) : null,
            'after' => $after ? json_encode($this->scrub($after)) : null,
            'ip' => request()?->ip(), 'created_at' => now(),
        ]);
    }

    public function logPlatform(string $action, ?int $userId, ?string $subjectType = null, ?int $subjectId = null,
        ?string $reference = null, ?array $after = null): void
    {
        DB::table('platform_audit_logs')->insert([
            'user_id' => $userId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'reference' => $reference,
            'after' => $after ? json_encode($this->scrub($after)) : null,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }

    private function scrub(array $data): array
    {
        foreach ($data as $k => $v) {
            if (in_array(strtolower((string) $k), self::FORBIDDEN, true)) {
                $data[$k] = '[redacted]';
            } elseif (is_array($v)) {
                $data[$k] = $this->scrub($v);
            }
        }

        return $data;
    }
}
