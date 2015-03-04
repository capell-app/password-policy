# Password Policy

<!-- prettier-ignore-start -->

## What This Plugin Adds

Password Policy is an **Available**, **Schema-owning** Capell package in the **Capell Security & Compliance** product group. It ships as `capell-app/password-policy` and extends these surfaces: admin, console.

Password Policy adds configurable password strength, expiry, forced-change, reuse-history, and compromised-password checks for Capell accounts.

Admins configure the policy and can require a user to change their password. Users are directed through the forced-change screen when they are flagged for a change or their password has expired.

Evidence: [`src/Actions/EvaluatePasswordPolicyAction.php`](src/Actions/EvaluatePasswordPolicyAction.php), [`src/Actions/ValidatePasswordChangeAction.php`](src/Actions/ValidatePasswordChangeAction.php), [`src/Actions/RecordPasswordHistoryAction.php`](src/Actions/RecordPasswordHistoryAction.php), [`tests/Unit/PasswordPolicyActionTest.php`](tests/Unit/PasswordPolicyActionTest.php), [`src/Filament/Pages/PasswordPolicySettingsPage.php`](src/Filament/Pages/PasswordPolicySettingsPage.php), [`src/Filament/Pages/ForcedPasswordChangePage.php`](src/Filament/Pages/ForcedPasswordChangePage.php), [`src/Actions/MarkUserForPasswordChangeAction.php`](src/Actions/MarkUserForPasswordChangeAction.php), [`tests/Feature/PasswordPolicyAdminTest.php`](tests/Feature/PasswordPolicyAdminTest.php).

Status details:

- Status: Available
- Tier: premium
- Bundle: security-compliance
- Composer package: `capell-app/password-policy`
- Namespace: `Capell\PasswordPolicy`
- Theme key: not applicable

## Why It Matters

**For developers:** Policy evaluation and password updates live in typed Actions, while middleware enforces the result consistently across admin requests.

**For teams:** Operators can apply one account-password standard and identify users who need to update their credentials.

Evidence: [`src/Actions/EvaluatePasswordPolicyAction.php`](src/Actions/EvaluatePasswordPolicyAction.php), [`src/Actions/UpdatePasswordAction.php`](src/Actions/UpdatePasswordAction.php), [`tests/Feature/EnsurePasswordPolicyComplianceMiddlewareTest.php`](tests/Feature/EnsurePasswordPolicyComplianceMiddlewareTest.php), [`docs/overview.admin.md`](docs/overview.admin.md), [`src/Actions/BuildPasswordSecurityPostureReportAction.php`](src/Actions/BuildPasswordSecurityPostureReportAction.php), [`src/Actions/SendPasswordExpiryWarningNotificationsAction.php`](src/Actions/SendPasswordExpiryWarningNotificationsAction.php).

## Screens And Workflow

Screenshot contract: `docs/screenshots.json`.

![Password Policy settings page](docs/screenshots/password-policy-settings.png)

![Forced password change form](docs/screenshots/forced-password-change.png)

- Password Policy settings page (admin, required evidence).
- Forced password change form (admin, required evidence).
- User table password policy columns and filters (admin, required evidence).

## Technical Shape

### Service providers

- `Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider`

### Config files

- `packages/password-policy/config/capell-password-policy.php`

### Migrations

- `packages/password-policy/database/migrations/2026_05_10_190863_01_add_password_policy_columns_to_users_table.php`
- `packages/password-policy/database/migrations/2026_05_10_190863_02_create_password_policy_password_histories_table.php`
- `packages/password-policy/database/migrations/2026_07_08_000001_add_password_policy_notification_timestamps_to_users_table.php`

### Settings migrations

- `packages/password-policy/database/settings/2026_05_10_190864_01_create_password_policy_settings.php`
- `packages/password-policy/database/settings/2026_06_04_000001_01_add_password_complexity_settings.php`
- `packages/password-policy/database/settings/2026_06_16_000001_01_add_password_expiry_warning_settings.php`

### Settings classes

- `PasswordPolicySettings`

### Filament classes

- `PasswordPolicyPanelExtender`
- `PasswordPolicyUserResourceBridge`
- `ForcedPasswordChangePage`
- `PasswordPolicySettingsPage`
- `PasswordPolicySettingsSchema`

### Events

- `PasswordChanged`
- `PasswordExpired`
- `UserMarkedForPasswordChange`

### Actions

- `BuildPasswordSecurityPostureReportAction`
- `EvaluatePasswordPolicyAction`
- `MarkUserForPasswordChangeAction`
- `NotifyPasswordPolicyLifecycleEventAction`
- `PrunePasswordHistoryAction`
- `RecordPasswordHistoryAction`
- `SendPasswordExpiryWarningNotificationsAction`
- `UpdatePasswordAction`
- `ValidatePasswordChangeAction`

### Data objects

- `PasswordChangeData`
- `PasswordPolicyStatusData`
- `PasswordSecurityPostureReportData`
- `ResolvedPasswordPolicySettingsData`

### Command signatures

- `capell:password-policy:doctor`
- `capell:password-policy:expire-stale`
- `capell:password-policy:prune-history`
- `capell:password-policy:require-change`
- `capell:password-policy:send-expiry-warnings`

### Console command classes

- `ExpireStalePasswordsCommand`
- `PasswordPolicyDoctorCommand`
- `PrunePasswordHistoryCommand`
- `RequirePasswordChangeCommand`
- `SendExpiryWarningsCommand`

### Manifest contributions

- `admin-action-extender: Capell\PasswordPolicy\Manifest\PasswordPolicyAdminExtendersContribution`
- `admin-page: Capell\PasswordPolicy\Manifest\PasswordPolicyAdminPagesContribution`
- `console-command: Capell\PasswordPolicy\Manifest\PasswordPolicyConsoleCommandsContribution`
- `health-check: Capell\PasswordPolicy\Manifest\PasswordPolicyHealthContribution`
- `setting: Capell\PasswordPolicy\Manifest\PasswordPolicySettingsContribution`

### Health checks

- `Capell\PasswordPolicy\Health\PasswordPolicyHealthCheck`

### Blade views

- `packages/password-policy/resources/views/filament/pages/forced-password-change.blade.php`


## Data Model

- Required tables: `password_policy_password_histories`.
- Core record references in migrations: `users via user_id`.
- Migration files: `2026_05_10_190863_01_add_password_policy_columns_to_users_table.php`, `2026_05_10_190863_02_create_password_policy_password_histories_table.php`, `2026_07_08_000001_add_password_policy_notification_timestamps_to_users_table.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships; no timed pruning or retention schedule is declared in `capell.json`.

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`.
- Admin navigation: declares `admin-page: PasswordPolicyAdminPagesContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: `admin-action-extender: PasswordPolicyAdminExtendersContribution`.
- Permissions: Shield-generated page permissions for `Capell\PasswordPolicy\Filament\Pages\PasswordPolicySettingsPage` (names and grants depend on host Shield configuration).
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: `config/capell-password-policy.php`.
- Settings: `Capell\PasswordPolicy\Settings\PasswordPolicySettings`.
- Queues or schedules: none declared.
- Cache tags: none declared.
- Commands: `capell:password-policy:doctor`, `capell:password-policy:expire-stale`, `capell:password-policy:prune-history`, `capell:password-policy:require-change`, `capell:password-policy:send-expiry-warnings`.

## Common Pitfalls

- Keep required Capell packages on compatible v4 releases: `capell-app/admin`, `capell-app/core`.
- Run migrations before opening package resources or public routes.
- Review package configuration before production-like verification: `config/capell-password-policy.php`, `Capell\PasswordPolicy\Settings\PasswordPolicySettings`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package health check reports a problem | Package configuration or runtime dependencies are not ready | Run `php artisan capell:password-policy:doctor` | Follow the reported checks, then rerun the doctor command |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |

## Quick Start

1. Install the package: `composer require capell-app/password-policy`.
2. Open the package admin surface at `/password-policy/settings` and confirm Password Policy is available.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-password-policy.php`](config/capell-password-policy.php).
- [Troubleshooting](#troubleshooting)
- [Screenshot contract](docs/screenshots.json)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Access Gate](../access-gate/README.md), [Diagnostics](../diagnostics/README.md), [Login Audit](../login-audit/README.md), [Privacy Center](../privacy-center/README.md).
- Focused tests: `vendor/bin/pest packages/password-policy/tests --configuration=phpunit.xml`.

<!-- prettier-ignore-end -->
