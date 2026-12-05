<?php

namespace Tests\Feature;

use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_secrets_are_redacted_recursively_from_audit_data(): void
    {
        app(AuditLogger::class)->log(
            'test.redaction',
            null,
            before: [
                'password' => 'do-not-store',
                'profile' => ['national_id' => 'private-id'],
            ],
        );

        $before = json_decode((string) DB::table('audit_logs')->value('before'), true);
        $this->assertSame('[redacted]', $before['password']);
        $this->assertSame('[redacted]', $before['profile']['national_id']);
    }
}
