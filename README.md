# ANKOLE WOMEN AND YOUTH ENTREPRENEURS SACCO (AWOYE)

This is an **online-only Laravel application** built around the SACCO blueprint and the draft domain code in `../sacco`. It is a development foundation, **not approved for live transactions or production member data**.

See [docs/PROJECT_AUDIT.md](./docs/PROJECT_AUDIT.md) for the current feature audit, verified gaps, deployment limitations, and recommended implementation order.

## Local setup

Requirements: PHP 8.3+ with BCMath, cURL, Fileinfo, mbstring, OpenSSL, PDO SQLite/MySQL and Zip; Composer 2; a supported database. The current workspace was set up with PHP 8.4 and SQLite.

Keep every PHP runtime on a currently supported security release. Check the PHP version serving web requests in cPanel separately from the CLI version, then restart PHP-FPM/Apache workers after upgrades. Signed-in routes validate the password hash stored in each session; password changes and resets remove other session rows when `SESSION_DRIVER=database`, so production should use the database session driver and keep its sessions table migrated. Other drivers do not support this application's explicit cross-session row deletion; hash validation rejects sessions carrying a stale password hash, but old session data without that hash and requests already in flight cannot be guaranteed to stop immediately. Sign users out during deployment when changing from a non-database driver.

Configure `APP_URL` to the site's canonical HTTPS URL and `APP_TRUSTED_HOSTS` to its comma-separated allowed hostnames before enabling password reset or member setup email in production. Those emails use the configured canonical origin rather than the incoming `Host` header. `TRUSTED_PROXIES` should contain only the exact proxy IP addresses/CIDRs used by the hosting setup; leave it empty when the application receives requests directly. Do not use `*`. If cPanel or a CDN terminates TLS, have the hosting administrator verify its proxy addresses and that it overwrites forwarded headers.

```powershell
composer install
Copy-Item .env.example .env
# For SQLite development, set DB_CONNECTION=sqlite and
# DB_DATABASE=database/database.sqlite. Create that empty file if needed.
# For local development, set APP_URL=http://127.0.0.1:8000,
# APP_TRUSTED_HOSTS=127.0.0.1, FILESYSTEM_DISK=local,
# MAIL_MAILER=log, LOG_CHANNEL=stack, and APP_ENV=local.
# Set APP_DEBUG=true and SESSION_SECURE_COOKIE=false for local HTTP only.
php artisan key:generate
php artisan migrate --seed
php artisan platform:make-admin
php artisan serve --host=127.0.0.1
```

On Windows, use the PHP/Composer paths installed for your account if they are not on `PATH`. The platform-admin command prompts for an email and a password of at least 12 characters. Sign in at `/platform/login` and provision each SACCO with a unique organization code and its first technical administrator. A tenant administrator can then use `php artisan sacco:make-admin {tenant_code}` only if the first admin needs recreation; normal staff accounts are created from that tenant's **Staff** screen. Tenant system administrators can register members, open savings accounts, post audited deposits, configure versioned loan product terms, review loan requests, record repayments, view reports, download Excel-compatible CSVs, review available audit events, and manage staff accounts. A different credit approver must separately authorize each disbursement. Creating or changing a system-admin account remains CLI-only.

The public home page (`/`) is the shared client entry point. Members sign in from the home page using their account number and PIN; first-time access starts from the emailed one-time setup link, and an email code is required on a new device. Tenant system administrators use `/system-admin/login`; ordinary staff use `/staff/login`. These routes only accept their assigned account audience. Platform administrators who provision SACCO organizations use `/platform/login` and do not have tenant financial access. Organization codes resolve an active tenant, and tenant-owned records are scoped to that tenant. Staff should still be deployed behind its own approved hostname or hosting boundary before public launch; in this development build, public, member, staff, and administrator paths run in the same Laravel application. The older `/login` URL redirects to the public member sign-in section. Email addresses may be shared across different roles, but remain unique per tenant and role. Password-reset-by-email is blocked when an address identifies multiple accounts; signed-in users can update their own password from **Password & security**.

To onboard a member, authorized tenant staff enter the member's name, email, and phone. The app generates a unique account number, creates a linked account with a cryptographically random, unusable-to-the-member password, and emails an individual, hashed, single-use setup link that expires in 48 hours. The member sets a private password of at least 12 characters before signing in. Staff can resend an unused setup link after confirming their own password; the older link is invalidated. The local demo accounts are an explicit exception configured for review only and must not be used with real member data or exposed as production credentials. Signed-in users can change their password from **Password & security**. Configure a real SMTP/provider mailer and reachable HTTPS `APP_URL` before onboarding real people. Local `MAIL_MAILER=log` only writes setup links to `storage/logs/laravel.log` and does not deliver email. Members see only their own savings balances and transaction history. When an admin has configured an active loan product, a member can request a quote with amount, final repayment date, and reason, then submit the request for SACCO review. Quotes are based on the current product version and today as the estimated start date; system-admin review does not disburse funds. A different authorized credit approver must approve the disbursement, which creates the loan schedule and accounting record. There is no member self-registration; use synthetic data only.

The public welcome page, privacy notice, and website terms use editable settings in `.env`: `SACCO_PUBLIC_NAME`, `SACCO_PUBLIC_TAGLINE`, `SACCO_LEGAL_NAME`, `SACCO_PUBLIC_LOCATION`, `SACCO_PUBLIC_ADDRESS`, `SACCO_PUBLIC_PHONE`, `SACCO_PUBLIC_EMAIL`, and `SACCO_PRIVACY_CONTACT`. The current platform brand is **ANKOLE WOMEN AND YOUTH ENTREPRENEURS SACCO (AWOYE)**. The existing member login organization code remains `ASIFIWE`; the displayed name and sign-in code are separate. Tenant legal and contact details are stored separately. Verify the platform operator's and each SACCO's legal identity and public details before launch. Member loan requests and estimates are available when a SACCO admin configures a product. System-admin review and an independent credit-approver disbursement decision are separate steps; only the second step records the loan disbursement and schedule. System administrators and cashiers can record payments against those loans. Payments allocate scheduled interest first, then principal, post accounting entries, and update member/admin balances and statements. Arrears automation and comprehensive audit coverage remain incomplete. The privacy notice and terms are prominently marked as drafts and must be completed and reviewed by SACCO management and legal counsel; do not publish them as approved policy in their current state.

The seeder contains placeholder cash, savings, loan receivable and interest mappings, and a default processing-fee income account (4030). **An accountant must replace/approve these mappings before any ledger testing.** On existing databases, run `php artisan db:seed` to add the placeholder loan accounts, then verify configured account codes and account types before posting repayments. Savings withdrawals reduce balances only when independently approved and posted. The **Loan fees** register records cash actually received, the member, staff-entered loan reference, amount, business date, and collecting staff user; each receipt posts cash debit and processing-fee income credit and is included in audit records and the Excel-compatible processing-fee export. This receipt register is not connected to loan applications or disbursements and does not calculate or assess fees. The tenant **Reports** page shows active member count, recorded savings-account balance total, account debit/credit aggregates, posted income/expense totals by configured account type, and exports for members, savings transactions, fee receipts, loan repayments, loan balances, journal lines, and recorded audit events. CSV downloads are tenant-scoped, date-filterable, and protect text cells from spreadsheet formula injection. These are system-record summaries, not certified statements or reconciliation. For local development, password reset links use Laravel's log mailer; inspect `storage/logs/laravel.log`. Configure and test an approved mail provider before deployment.

## Docker/PWA deployment handoff

The repository includes a PHP 8.3 Apache Docker image and PWA assets. This is a deployment foundation, **not approval to handle live money or real member data**: the application still has the incomplete controls listed below, has not had an independent security review, and its PostgreSQL production path has not been validated against a managed provider. Use synthetic data for initial deployment and obtain the SACCO's technical, legal, accounting, regulatory, and security approvals before any real use.

### Prepare a private repository and managed services

1. Create a **private** GitHub repository under the SACCO's approved organization. Review `git status` and confirm `.env`, database dumps, member data, credentials, and generated local files are not staged. Do not publish this working copy unless you have checked its complete history and contents. Push only after this review; never commit `.env` or provider secrets.
2. Create a managed PostgreSQL database and record its private connection host, port, database name, username, password, and required TLS mode. The app supports PostgreSQL and MySQL, but the example below targets PostgreSQL. Do not expose the database publicly if the host offers private networking or IP allowlists.
3. Create a **private S3-compatible object-storage bucket** for member photos. The default container filesystem is ephemeral and photo paths contain sensitive member identity data. Grant only the app's credentials access to the private bucket; do not make it public. Set `FILESYSTEM_DISK=s3`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, and, when needed, `AWS_ENDPOINT`, `AWS_URL`, and `AWS_USE_PATH_STYLE_ENDPOINT` in the host's secret environment settings.
4. Configure an approved SMTP service for setup links, PIN/security messages, and password resets. Use the provider's verified sender address and credentials. Do not use Laravel's `log` mailer for real onboarding.
5. Choose a Docker-capable PHP host and create a **Web Service from the private GitHub repo**, selecting its Dockerfile. Render is one example; host free plans, supported regions, database offers, usage caps, sleep behavior, backups, and outbound-mail rules change. Verify current terms, data location, access controls, and backup/restore guarantees directly with the providers. Do not assume a free tier is durable or suitable for financial data.

### Set the web-service environment

Start with `.env.example` and set these as host environment variables/secrets (do not upload the `.env` file):

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<your-free-subdomain>`, `APP_KEY=<generated-key>`, and `APP_TRUSTED_HOSTS=<your-free-subdomain>`.
- `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, and `DB_SSLMODE=require` (or the exact TLS mode from the database provider). If using `DB_URL`, set it instead of the individual connection fields and include the provider's TLS requirement.
- `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync`, and `FILESYSTEM_DISK=s3`.
- SMTP mail settings (`MAIL_MAILER=smtp`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`) using the provider's verified configuration.
- `APP_TRUSTED_HOSTS` must contain the actual service host. Set `TRUSTED_PROXIES` only to proxy IPs/CIDRs supplied by your host; do not set it to `*`. The app forces HTTPS URL generation in production, and its session config defaults secure cookies on in production.

Generate `APP_KEY` with `php artisan key:generate --show` in a trusted local environment, then enter the value directly into the host's secret settings. Keep a protected backup of the key; replacing it invalidates encrypted application data and sessions. Never paste secrets into chat or commit them.

### Deploy and verify

1. Deploy the private repository. The container builds frontend assets and installs PHP 8.3 with `pdo_pgsql`, `pdo_mysql`, `mbstring`, `bcmath`, `gd`, and `zip`. At startup it runs `php artisan migrate --force`, then caches configuration, routes, and views before Apache starts. The root and legacy `/login` routes are controller/redirect routes so route caching is supported.
2. Confirm the host health check succeeds at `/up`, HTTPS redirects/links stay on the service hostname, security response headers are present, the login and email workflows use the configured mail provider, and an uploaded test photo remains private and survives a redeploy. Remove test data after verification.
3. Use a host-provided one-off console/command facility to create the platform administrator with `php artisan platform:make-admin`; then provision a tenant administrator through the documented CLI workflow. Public admin self-registration remains disabled. Do not rely on an ephemeral container shell for persistent setup.
4. Verify the app can be installed from the browser's install prompt or the browser menu. The service worker uses network-first navigation and only caches the explicit static-asset allowlist plus `offline.html`; it never caches navigation HTML or API responses. Test on a private device and uninstall/clear site data when finished.
5. Configure scheduled encrypted backups for the database and object bucket, test restoration, and keep a documented incident/credential-rotation process. Free providers may not include reliable backups or uptime.

To build locally, use `docker build -t sacco-web .`. For a local-only HTTP test, use a local `.env` with `APP_ENV=local`, `APP_URL=http://127.0.0.1:10000`, `APP_TRUSTED_HOSTS=127.0.0.1`, `SESSION_SECURE_COOKIE=false`, `FILESYSTEM_DISK=local`, and a test database, then run `docker run --env-file .env -e PORT=10000 -p 10000:10000 sacco-web`. Never use those local HTTP settings in production. The entrypoint runs migrations on every container start by default; for multi-instance services, use the platform's single release/migration job and set `RUN_MIGRATIONS=false` on web instances to avoid concurrent migration attempts.

Run the current suite with:

```powershell
php artisan test
composer audit --locked
npm audit
```

## Implemented in this workspace

- Laravel 13 shared web application for multiple SACCO tenants, branded ANKOLE WOMEN AND YOUTH ENTREPRENEURS SACCO (AWOYE), with organization-code member/staff sign-in, separate platform-admin provisioning, tenant-scoped records, tenant currency/account mappings, a public services home page, draft privacy/terms pages, SQLite development configuration, and rate-limited login/password-reset routes.
- Active-user and password-change/reset session revocation, role/permission middleware, no public registration.
- Global browser security headers, including anti-framing and MIME-sniffing protections; HSTS is sent only in production over HTTPS.
- Tenant-admin member registration, activity audit browser, ledger/income overview, processing-fee receipt register, and tenant-scoped Excel-compatible CSV exports for member, savings, fee receipts, journal, and available audit records.
- The staff dashboard shows tenant-scoped operational counts and, for roles with audit access, the latest recorded action names and staff actors without exposing transaction references.
- System-admin staff screen for individual account creation, role assignment, deactivation/reactivation, and audit logging.
- Member self-service portal with member-linked login, own savings balances/transaction statements, admin-configured daily/weekly/monthly loan estimates, member loan requests, and application/record status. Active members can submit withdrawal requests for their own active accounts; these remain pending until an independent staff approver posts them.
- Member lookup and creation, savings-account opening, idempotent deposits by cashiers and SACCO system administrators, withdrawals that deduct from balances after independent approval, double-entry journal checks, append-only reversal records, and audit logging.
- Member profiles with encrypted NIN, occupation, location, next-of-kin details, and private photo storage; sensitive identity and photo access is limited to members themselves, system administrators, and registrars.
- Tenant system administrators can configure optional member registration fields (short text, number, date, single-choice, or yes/no); entered values are encrypted and visible only to roles already permitted to view member identity details. Fields can be deactivated without deleting historical member values.
- Tenant-admin management of versioned loan products, including annualized rate entry by year/month/week/day or reducing-balance rate derivation from a target repayment, daily/weekly/monthly frequency, a fixed expected payoff date shared by borrowers using that product version, amount bounds, and frequency-limited maximum term. Member quotes and applications use the configured date; expired products require revised terms. System-admin review and a separate credit-approver disbursement decision precede loan creation, accounting journal posting, and repayment schedule creation.
- Tenant-scoped member statements with week/month/year/custom date ranges, savings opening/closing balances, loan balances and repayment activity, on-page preview, and HTML download/print-to-PDF.
- Audited operating-expense entry with balanced cash/expense journal posting, a posted withdrawal register, a role-filtered administration sidebar, mobile navigation, and the supplied AWOYE logo.
- Authenticated password-change screen for all signed-in roles, plus account setup, login, and password-reset workflows.
- Cashier processing-fee receipts that record the member and staff collector, post to cash and processing-fee income, and are visible to tenant admins/accountants through the receipt register and CSV export. The fee's loan reference is staff-entered and is not yet linked to a loan record.
- Admin and cashier loan repayment register for existing disbursed loans, with receipt-reference/idempotency checks, interest-first schedule allocation, double-entry journal posting, audit trail, member/admin balance views, HTML statement downloads, and loan repayment/portfolio CSV exports.
- Loan schedule and repayment-allocation domain helpers with unit tests.
- Migrations for initial users, accounting, members/savings, audit/approvals, loans/shares, expanded member profiles, repayment pricing, fixed expected product payoff dates, and operating expenses.

The code-level permission matrix is [PermissionMatrix.php](./app/Domain/Security/PermissionMatrix.php). Current assigned roles are:

| Role | Assigned permissions (handlers may not yet exist) |
|---|---|
| `platform_admin` | Platform tenant provisioning; email-code MFA required |
| `system_admin` | Tenant staff administration, member registration and identity access, savings deposits/withdrawal requests and approvals, loan product terms and first-stage request review, loan repayment posting, expenses, reports, fee register, available audit events and CSV exports; email-code MFA required |
| `registrar` | Member create/update/view and identity access, document administration, savings-account opening |
| `cashier` | Member and savings viewing, deposits, withdrawal requests, processing-fee receipt collection, loan repayment and receipt printing |
| `loan_officer` | Member viewing, loan application/preparation and schedule viewing |
| `credit_approver` | Independent loan disbursement approvals and withdrawal approvals; email-code MFA required |
| `accountant` | Ledger/reports/fee-register read access, journals, reconciliation, reversals and period close; email-code MFA required |
| `auditor` | Read-only members, savings, ledger, reports and audit trail |
| `member` | Own savings statements and loan status/schedules in the self-service portal |

## Incomplete and explicitly not production-ready

The blueprint has **not** been fully implemented. Tenant isolation currently covers the existing user, member, custom registration field, savings, fee-receipt, expense, approval, accounting, loan/share tables and the direct SQL paths used by the current application; it has not received independent security review or production database/concurrency testing. Audit visibility contains only events the application currently records and is not protected by database-level tamper evidence. The current reports do not implement every modern SACCO financial statement or reconcile cash/bank balances. Processing-fee receipts are not linked to loan applications or disbursements and fees are not assessed or calculated automatically. Member loan requests, separate first-stage review and independent disbursement approval, schedule creation and repayments are implemented in code but have not been independently reviewed or production-validated. Older approved applications without loan records must have their stored quote and schedule verified before an independent approver can disburse them; legacy schedule reconciliation/import remains outstanding. Arrears/penalties and reminders are not implemented. Email-code MFA is required in code for platform/system administrators, accountants and credit approvers, but mail delivery and the full production login flow still require validation. Statements are downloadable as HTML and can be printed/saved as PDF in the browser; the app does not generate a PDF file. Missing or unverified items include member consent capture/document management and deactivation flow, board-approved withdrawal thresholds, transfers, shares/dividends, manual journals/period-close approvals, bank and control-account reconciliation, complete financial statements, support for reusing one email across multiple tenant accounts, verified email delivery, approved privacy/legal terms and complaint handling, provider integrations, legacy-data import, backup/restore automation, performance and usability testing, separate staff hosting, and complete deployment/runbook documentation.

Every withdrawal is currently held for an independent credit-approver decision as a conservative interim control. This is not a board-approved policy and must be reviewed before production.

The migration schema alone does not implement those features. Some transaction services have only SQLite feature-test coverage; concurrency and row locking require dedicated MySQL/MariaDB tests. Role permissions and account codes are starting points. Board-approved business rules, accountant sign-off, legal/regulatory review, hosting review, independent security review, and all blueprint go-live checklist signatures remain mandatory. Do not use real member data or run this against a production ledger.
