<?php

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoanApplicationController;
use App\Http\Controllers\LoanProductController;
use App\Http\Controllers\LoanRepaymentController;
use App\Http\Controllers\MemberAccessSetupController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberCustomFieldController;
use App\Http\Controllers\MemberPortalAccountController;
use App\Http\Controllers\MemberPortalController;
use App\Http\Controllers\MemberPinAuthController;
use App\Http\Controllers\MemberStatementController;
use App\Http\Controllers\OperatingExpenseController;
use App\Http\Controllers\PlatformAuthController;
use App\Http\Controllers\PlatformTenantController;
use App\Http\Controllers\PrivilegedLoginController;
use App\Http\Controllers\ProcessingFeeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SavingsController;
use App\Http\Controllers\StaffUserController;
use App\Http\Controllers\SharePurchaseController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\WithdrawalApprovalController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::view('/privacy', 'public.privacy')->name('privacy');
Route::view('/terms', 'public.terms')->name('terms');
Route::get('/member/setup/{token}', [MemberAccessSetupController::class, 'show'])
    ->middleware('throttle:10,1')->name('member.setup.show');
Route::post('/member/setup/{token}', [MemberAccessSetupController::class, 'store'])
    ->middleware('throttle:5,1')->name('member.setup.store');

Route::middleware('guest')->group(function (): void {
    Route::redirect('/login', '/#member-login')->name('login');
    Route::post('/member/login', [MemberPinAuthController::class, 'login'])->middleware('throttle:5,1')->name('member.login');
    Route::get('/member/login-code', [MemberPinAuthController::class, 'showCode'])->name('member.login-code.show');
    Route::post('/member/login-code', [MemberPinAuthController::class, 'verifyCode'])
        ->middleware('throttle:5,1,member-login-code-verify')->name('member.login-code.verify');
    Route::post('/member/login-code/resend', [MemberPinAuthController::class, 'resendCode'])
        ->middleware('throttle:3,15,member-login-code-resend')->name('member.login-code.resend');
    Route::get('/staff/login-code', [PrivilegedLoginController::class, 'show'])->name('privileged.login-code.show');
    Route::post('/staff/login-code', [PrivilegedLoginController::class, 'verify'])
        ->middleware('throttle:5,1,privileged-login-code-verify')->name('privileged.login-code.verify');
    Route::post('/staff/login-code/resend', [PrivilegedLoginController::class, 'resend'])
        ->middleware('throttle:3,15,privileged-login-code-resend')->name('privileged.login-code.resend');
    Route::post('/staff/login-code/cancel', [PrivilegedLoginController::class, 'cancel'])
        ->name('privileged.login-code.cancel');
    Route::get('/staff/login', [AuthController::class, 'showLogin'])->name('staff.login');
    Route::post('/staff/login', [AuthController::class, 'staffLogin'])->middleware('throttle:5,1')->name('staff.login.submit');
    Route::get('/system-admin/login', [AuthController::class, 'showSystemAdminLogin'])->name('system-admin.login');
    Route::post('/system-admin/login', [AuthController::class, 'systemAdminLogin'])
        ->middleware('throttle:5,1')->name('system-admin.login.submit');
    Route::get('/platform/login', [PlatformAuthController::class, 'showLogin'])->name('platform.login');
    Route::post('/platform/login', [PlatformAuthController::class, 'login'])->middleware('throttle:5,1')->name('platform.login.submit');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])
        ->middleware('throttle:3,1')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])
        ->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1')->name('password.update');
});

Route::middleware(['auth', 'auth.session', 'platform-admin'])->prefix('platform')->name('platform.')->group(function (): void {
    Route::get('/tenants', [PlatformTenantController::class, 'index'])->name('tenants.index');
    Route::post('/tenants', [PlatformTenantController::class, 'store'])->name('tenants.store');
});

Route::middleware(['auth', 'auth.session'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/account/security', [AccountSecurityController::class, 'edit'])->name('account.security.edit');
    Route::post('/account/security/password', [AccountSecurityController::class, 'update'])->name('account.security.update');
});

Route::middleware(['auth', 'auth.session', 'tenant'])->group(function (): void {
    Route::get('/settings/member-fields', [MemberCustomFieldController::class, 'index'])
        ->middleware('permission:settings.manage')->name('settings.member-fields.index');
    Route::post('/settings/member-fields', [MemberCustomFieldController::class, 'store'])
        ->middleware('permission:settings.manage')->name('settings.member-fields.store');
    Route::patch('/settings/member-fields/{field}/status', [MemberCustomFieldController::class, 'updateStatus'])
        ->middleware('permission:settings.manage')->name('settings.member-fields.status');
    Route::get('/settings/shares', [SharePurchaseController::class, 'settings'])
        ->middleware('permission:shares.manage')->name('shares.settings');
    Route::patch('/settings/shares', [SharePurchaseController::class, 'updateSettings'])
        ->middleware('permission:shares.manage')->name('shares.settings.update');
    Route::get('/share-purchases', [SharePurchaseController::class, 'staffIndex'])
        ->middleware('permission:shares.purchase.post')->name('shares.purchases.index');
    Route::post('/share-purchases/{purchaseId}/post', [SharePurchaseController::class, 'post'])
        ->middleware('permission:shares.purchase.post')->whereNumber('purchaseId')->name('shares.purchases.post');
    Route::post('/share-purchases/{purchaseId}/reject', [SharePurchaseController::class, 'reject'])
        ->middleware('permission:shares.purchase.post')->whereNumber('purchaseId')->name('shares.purchases.reject');

    Route::get('/loan-products', [LoanProductController::class, 'index'])
        ->middleware('permission:loans.products.manage')->name('loan-products.index');
    Route::post('/loan-products', [LoanProductController::class, 'store'])
        ->middleware('permission:loans.products.manage')->name('loan-products.store');
    Route::patch('/loan-products/{product}/status', [LoanProductController::class, 'updateStatus'])
        ->middleware('permission:loans.products.manage')->name('loan-products.status');
    Route::get('/loan-applications', [LoanApplicationController::class, 'index'])
        ->middleware('permission:loans.applications.view')->name('loan-applications.index');
    Route::post('/loan-applications/{application}/decision', [LoanApplicationController::class, 'decide'])
        ->middleware('permission:loans.applications.review')->name('loan-applications.decision');
    Route::post('/loan-applications/{application}/disbursement-decision', [LoanApplicationController::class, 'decideDisbursement'])
        ->middleware('permission:loans.disburse.approve')->name('loan-applications.disbursement-decision');
    Route::get('/loan-repayments', [LoanRepaymentController::class, 'index'])
        ->middleware('permission:loans.repay')->name('loan-repayments.index');
    Route::post('/loan-repayments/{loan}', [LoanRepaymentController::class, 'store'])
        ->middleware('permission:loans.repay')->name('loan-repayments.store');

    Route::get('/audit', [AuditLogController::class, 'index'])
        ->middleware('permission:audit.view')->name('audit.index');
    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('permission:reports.view')->name('reports.index');
    Route::get('/reports/export/{dataset}', [ReportController::class, 'export'])
        ->middleware('permission:reports.export')->name('reports.export');
    Route::get('/processing-fees', [ProcessingFeeController::class, 'index'])
        ->middleware('permission:fees.view')->name('processing-fees.index');
    Route::post('/processing-fees', [ProcessingFeeController::class, 'store'])
        ->middleware('permission:fees.collect')->name('processing-fees.store');
    Route::get('/expenses', [OperatingExpenseController::class, 'index'])
        ->middleware('permission:expenses.manage')->name('expenses.index');
    Route::post('/expenses', [OperatingExpenseController::class, 'store'])
        ->middleware('permission:expenses.manage')->name('expenses.store');

    Route::get('/staff', [StaffUserController::class, 'index'])
        ->middleware('permission:users.manage')->name('staff.index');
    Route::post('/staff', [StaffUserController::class, 'store'])
        ->middleware('permission:users.manage')->name('staff.store');
    Route::patch('/staff/{staff}', [StaffUserController::class, 'update'])
        ->middleware('permission:users.manage')->name('staff.update');
    Route::get('/support-tickets', [SupportTicketController::class, 'index'])
        ->middleware('permission:members.view')->name('support-tickets.index');
    Route::patch('/support-tickets/{ticket}', [SupportTicketController::class, 'update'])
        ->middleware('permission:members.view')->name('support-tickets.update');

    Route::get('/my-account', [MemberPortalController::class, 'index'])
        ->middleware('permission:own.statement.view')->name('portal.home');
    Route::get('/my-account/loans', [MemberPortalController::class, 'index'])
        ->middleware('permission:own.loan.status.view')->name('portal.loans');
    Route::get('/my-account/profile', [MemberPortalController::class, 'profile'])
        ->middleware('permission:own.statement.view')->name('portal.profile');
    Route::get('/my-account/shares', [SharePurchaseController::class, 'memberIndex'])
        ->middleware('permission:own.shares.view')->name('portal.shares.index');
    Route::post('/my-account/shares', [SharePurchaseController::class, 'store'])
        ->middleware('permission:own.shares.request')->name('portal.shares.store');
    Route::post('/my-account/support-tickets', [SupportTicketController::class, 'store'])
        ->middleware('permission:own.statement.view')->name('portal.support.store');
    Route::post('/my-account/loans/quote', [LoanApplicationController::class, 'quote'])
        ->middleware('permission:own.loan.status.view')->name('portal.loan.quote');
    Route::post('/my-account/loans', [LoanApplicationController::class, 'store'])
        ->middleware('permission:own.loan.status.view')->name('portal.loan.store');
    Route::post('/my-account/savings/{account}/withdrawal-requests', [WithdrawalApprovalController::class, 'requestFromMember'])
        ->middleware('permission:own.withdrawal.request')->name('portal.withdrawal.request');
    Route::get('/my-account/savings/{account}', [MemberPortalController::class, 'statement'])
        ->middleware('permission:own.statement.view')->name('portal.statement');
    Route::get('/my-account/statement', [MemberStatementController::class, 'own'])
        ->middleware('permission:own.statement.view')->name('portal.statement.full');
    Route::get('/my-account/statement/download', [MemberStatementController::class, 'downloadOwn'])
        ->middleware('permission:own.statement.view')->name('portal.statement.full.download');
    Route::get('/members/{member}/statement', [MemberStatementController::class, 'show'])
        ->middleware('permission:members.view')->name('members.statement');
    Route::get('/members/{member}/statement/download', [MemberStatementController::class, 'download'])
        ->middleware('permission:members.view')->name('members.statement.download');
    Route::get('/members/{member}/photo', [MemberController::class, 'photo'])
        ->name('members.photo');

    Route::post('/members/{member}/portal-account', [MemberPortalAccountController::class, 'store'])
        ->middleware('permission:members.update')->name('members.portal-account.store');
    Route::patch('/members/{member}/portal-account', [MemberPortalAccountController::class, 'update'])
        ->middleware('permission:members.update')->name('members.portal-account.update');
    Route::post('/members/{member}/portal-account/setup-link', [MemberPortalAccountController::class, 'resendSetupLink'])
        ->middleware('permission:members.update')->name('members.portal-account.setup-link');

    Route::get('/members', [MemberController::class, 'index'])
        ->middleware('permission:members.view')->name('members.index');
    Route::get('/members/create', [MemberController::class, 'create'])
        ->middleware('permission:members.create')->name('members.create');
    Route::post('/members', [MemberController::class, 'store'])
        ->middleware('permission:members.create')->name('members.store');
    Route::get('/members/{member}', [MemberController::class, 'show'])
        ->middleware('permission:members.view')->name('members.show');

    Route::get('/members/{member}/savings/create', [SavingsController::class, 'create'])
        ->middleware('permission:savings.account.open')->name('savings.create');
    Route::post('/members/{member}/savings', [SavingsController::class, 'store'])
        ->middleware('permission:savings.account.open')->name('savings.store');
    Route::get('/savings', [SavingsController::class, 'index'])
        ->middleware('permission:savings.view')->name('savings.index');
    Route::get('/deposits', [SavingsController::class, 'deposits'])
        ->middleware('permission:savings.view')->name('deposits.index');
    Route::get('/savings/{account}', [SavingsController::class, 'show'])
        ->middleware('permission:savings.view')->name('savings.show');
    Route::post('/savings/{account}/deposits', [SavingsController::class, 'deposit'])
        ->middleware('permission:savings.deposit')->name('savings.deposit');
    Route::post('/savings/{account}/withdrawal-requests', [WithdrawalApprovalController::class, 'request'])
        ->middleware('permission:savings.withdraw.request')->name('withdrawals.request');
    Route::get('/withdrawal-approvals', [WithdrawalApprovalController::class, 'index'])
        ->middleware('permission:savings.withdraw.approve')->name('withdrawals.index');
    Route::post('/withdrawal-approvals/{approval}/approve', [WithdrawalApprovalController::class, 'approve'])
        ->middleware('permission:savings.withdraw.approve')->name('withdrawals.approve');
    Route::post('/withdrawal-approvals/{approval}/reject', [WithdrawalApprovalController::class, 'reject'])
        ->middleware('permission:savings.withdraw.approve')->name('withdrawals.reject');
});
