<?php

use App\Domain\Security\ApprovalPolicy;
use App\Domain\Security\PermissionMatrix;
use PHPUnit\Framework\TestCase;

final class SecurityPolicyTest extends TestCase
{
    public function test_deny_by_default(): void
    {
        $this->assertFalse(PermissionMatrix::can(null, 'members.view'));
        $this->assertFalse(PermissionMatrix::can('unknown_role', 'members.view'));
        $this->assertFalse(PermissionMatrix::can('cashier', 'does.not.exist'));
    }

    public function test_segregation_of_duties(): void
    {
        $this->assertFalse(PermissionMatrix::can('cashier', 'loans.approve'));
        $this->assertFalse(PermissionMatrix::can('loan_officer', 'loans.approve'));
        $this->assertTrue(PermissionMatrix::can('system_admin', 'savings.deposit'));
        $this->assertTrue(PermissionMatrix::can('system_admin', 'loans.products.manage'));
        $this->assertTrue(PermissionMatrix::can('system_admin', 'loans.applications.review'));
        $this->assertFalse(PermissionMatrix::can('auditor', 'savings.deposit'));
        $this->assertFalse(PermissionMatrix::can('registrar', 'savings.deposit'));
        $this->assertFalse(PermissionMatrix::can('registrar', 'savings.view'));
        $this->assertTrue(PermissionMatrix::can('cashier', 'savings.view'));
        $this->assertTrue(PermissionMatrix::can('credit_approver', 'loans.approve'));
        $this->assertTrue(PermissionMatrix::can('auditor', 'audit.view'));
    }

    public function test_auditor_has_no_write_permissions(): void
    {
        foreach (PermissionMatrix::MATRIX['auditor'] as $p) {
            $this->assertTrue(
                str_ends_with($p, '.view') || $p === 'reports.export',
                "{$p} is not a read-only auditor permission.",
            );
        }
    }

    public function test_only_credit_approvers_can_approve_loan_disbursement(): void
    {
        $this->assertFalse(PermissionMatrix::can('system_admin', 'loans.disburse.approve'));
        $this->assertTrue(PermissionMatrix::can('credit_approver', 'loans.disburse.approve'));
        $this->assertFalse(PermissionMatrix::can('cashier', 'loans.disburse.approve'));
        $this->assertFalse(PermissionMatrix::can('auditor', 'loans.disburse.approve'));
    }

    public function test_maker_checker(): void
    {
        $p = new ApprovalPolicy(['credit_approver' => '5000000.00', 'accountant' => null]);
        $this->assertFalse($p->check(7, 7, 'credit_approver', 'loans.approve', '100.00')['allowed']);
        $this->assertFalse($p->check(1, 2, 'cashier', 'loans.approve', '100.00')['allowed']);
        $this->assertFalse($p->check(1, 2, 'credit_approver', 'loans.approve', '5000000.01')['allowed']);
        $this->assertTrue($p->check(1, 2, 'credit_approver', 'loans.approve', '5000000.00')['allowed']);
        $this->assertFalse($p->check(1, 2, 'auditor', 'loans.approve', '1.00')['allowed']);
    }
}
