# Password Policy

<!-- prettier-ignore-start -->

## What It Does

Password Policy adds configurable password strength, expiry, forced-change, reuse-history, and compromised-password checks for Capell accounts.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/extensions/password-policy).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/extensions/password-policy).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.72`, `capell-app/core ^1.0.76`, `laravel/framework ^12.61.1|^13.12.0`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-data ^4.5`, `spatie/laravel-package-tools ^1.14.1`.
- **Install:** `composer require capell-app/password-policy`.

Admins configure the policy and can require a user to change their password. Users are directed through the forced-change screen when they are flagged for a change or their password has expired.

## Who It Is For

**For developers:** Policy evaluation and password updates live in typed Actions, while middleware enforces the result consistently across admin requests.

**For teams:** Operators can apply one account-password standard and identify users who need to update their credentials.

## Quick Start

1. Install the package: `composer require capell-app/password-policy`.
2. Open the package admin surface at `/admin/password-policy/settings` and confirm Password Policy is available.

## Configure

- **Configuration files:** `config/capell-password-policy.php`.
- **Admin settings:** `Capell\PasswordPolicy\Settings\PasswordPolicySettings`.
- **Commands:** `php artisan capell:password-policy:doctor`, `php artisan capell:password-policy:expire-stale`, `php artisan capell:password-policy:prune-history`, `php artisan capell:password-policy:require-change`, `php artisan capell:password-policy:send-expiry-warnings`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.72`, `capell-app/core ^1.0.76`.
- Run migrations before opening package resources or public routes.

## Screens And Workflow

![Password Policy settings page](docs/screenshots/password-policy-settings.png)

![Forced password change form](docs/screenshots/forced-password-change.png)

- Password Policy settings page (admin).
- Forced password change form (admin).
- User table password policy columns and filters (admin).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`.
- Admin navigation: declares `admin-page: PasswordPolicyAdminPagesContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: `admin-action-extender: PasswordPolicyAdminExtendersContribution`.
- Permissions: `View:PasswordPolicySettingsPage`; Shield-generated page permissions for `Capell\PasswordPolicy\Filament\Pages\PasswordPolicySettingsPage` (names and grants depend on host Shield configuration).
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: `config/capell-password-policy.php`.
- Settings: `Capell\PasswordPolicy\Settings\PasswordPolicySettings`.
- Queues or schedules: none declared.
- Cache tags: none declared.
- Commands: `capell:password-policy:doctor`, `capell:password-policy:expire-stale`, `capell:password-policy:prune-history`, `capell:password-policy:require-change`, `capell:password-policy:send-expiry-warnings`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package health check reports a problem | Package configuration or runtime dependencies are not ready | Run `php artisan capell:password-policy:doctor` | Follow the reported checks, then rerun the doctor command |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |

## Upgrading

No manual steps between minor versions.

Read [CHANGELOG.md](CHANGELOG.md) before upgrading.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-password-policy.php`](config/capell-password-policy.php).
- [Troubleshooting](#troubleshooting)
- [Developer reference](docs/reference.md)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Access Gate](../access-gate/README.md), [Diagnostics](../diagnostics/README.md), [Login Audit](../login-audit/README.md), [Privacy Centre](../privacy-center/README.md).

<!-- prettier-ignore-end -->
