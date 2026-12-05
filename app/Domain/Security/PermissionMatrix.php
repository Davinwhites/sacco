<?php

namespace App\Domain\Security;

/** Deny-by-default role/permission matrix from blueprint section 4. Enforce server-side on EVERY protected action. */
final class PermissionMatrix
{
    public const MATRIX = [
        'system_admin' => [
            'users.manage', 'settings.manage', 'audit.view', 'reports.view', 'reports.export', 'ledger.view',
            'members.create', 'members.update', 'members.view', 'members.identity.view', 'savings.view', 'savings.deposit', 'savings.account.open',
            'fees.view', 'loans.products.manage', 'loans.applications.view', 'loans.applications.review', 'loans.repay', 'savings.withdraw.approve', 'expenses.manage',
            'shares.manage', 'shares.purchase.post',
        ],
        'registrar' => ['members.create', 'members.update', 'members.view', 'members.identity.view', 'documents.manage', 'savings.account.open'],
        'cashier' => ['members.view', 'savings.view', 'savings.deposit', 'savings.withdraw.request', 'loans.repay', 'receipts.print', 'fees.view', 'fees.collect', 'shares.purchase.post'],
        'loan_officer' => ['members.view', 'loans.apply', 'loans.schedule.view', 'loans.prepare'],
        'credit_approver' => ['members.view', 'loans.applications.view', 'loans.approve', 'loans.reject', 'savings.withdraw.approve', 'loans.disburse.approve'],
        'accountant' => ['members.view', 'savings.view', 'ledger.view', 'journals.manual', 'reconciliation.manage', 'reports.view', 'reports.export', 'reversals.approve', 'periods.close', 'audit.view', 'fees.view'],
        'auditor' => ['members.view', 'savings.view', 'ledger.view', 'reports.view', 'reports.export', 'audit.view'],
        'member' => ['own.statement.view', 'own.loan.status.view', 'own.withdrawal.request', 'own.shares.view', 'own.shares.request'],
    ];

    public static function can(?string $role, string $permission): bool
    {
        return $role !== null && in_array($permission, self::MATRIX[$role] ?? [], true);
    }
}
