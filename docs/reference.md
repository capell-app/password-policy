# Password Policy reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/password-policy`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Password Policy is an **Available** Capell package in the **Capell Security & Compliance** product group. It ships as `capell-app/password-policy` and extends these surfaces: admin, console.

- Status: Available
- Tier: free
- Bundle: security-compliance
- Composer package: `capell-app/password-policy`
- Namespace: `Capell\PasswordPolicy`
- Theme key: not applicable

## Technical Shape

### Service providers

- `Capell\PasswordPolicy\Providers\MigrationMetadataServiceProvider`
- `Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider`

### Config files

- `packages/password-policy/config/capell-password-policy.php`

### Migrations

- `packages/password-policy/database/migrations/2026_05_10_190863_01_add_password_policy_columns_to_users_table.php`
- `packages/password-policy/database/migrations/2026_05_10_190863_02_create_password_policy_password_histories_table.php`
- `packages/password-policy/database/migrations/2026_07_08_000001_add_password_policy_notification_timestamps_to_users_table.php`
- `packages/password-policy/database/migrations/2026_12_30_000010_index_the_columns_password_policy_looks_up.php`

### Settings migrations

- `packages/password-policy/database/settings/2026_05_10_190864_01_create_password_policy_settings.php`
- `packages/password-policy/database/settings/2026_06_04_000001_01_add_password_complexity_settings.php`
- `packages/password-policy/database/settings/2026_06_16_000001_01_add_password_expiry_warning_settings.php`
- `packages/password-policy/database/settings/2026_11_16_000001_01_add_nist_password_settings.php`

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

- `BuildPasswordHistoryPrivacyExportAction`
- `BuildPasswordSecurityPostureReportAction`
- `ErasePasswordHistoryAction`
- `EvaluatePasswordPolicyAction`
- `MarkUserForPasswordChangeAction`
- `NotifyPasswordPolicyLifecycleEventAction`
- `PrunePasswordHistoryAction`
- `RecordPasswordHistoryAction`
- `RecordPasswordResetAction`
- `RequirePasswordChangeForAudienceAction`
- `RevokeOtherSessionsAction`
- `RotateRememberTokenAction`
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
- `packages/password-policy/resources/views/password-strength-meter.blade.php`


## Data Model

- Required tables: `password_policy_password_histories`.
- Core record references in migrations: `users via user_id`.
- Migration files: `2026_05_10_190863_01_add_password_policy_columns_to_users_table.php`, `2026_05_10_190863_02_create_password_policy_password_histories_table.php`, `2026_07_08_000001_add_password_policy_notification_timestamps_to_users_table.php`, `2026_12_30_000010_index_the_columns_password_policy_looks_up.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships; no timed pruning or retention schedule is declared in `capell.json`.

<!-- prettier-ignore-end -->
