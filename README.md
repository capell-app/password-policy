# Password Policy

<!-- prettier-ignore-start -->

On one settings page you choose the rules that staff passwords for the Capell admin must meet. You set a minimum length of 8 characters or more, and can ask for mixed case, numbers and symbols. Leaked passwords are refused using a check that needs your server to reach the internet, and it is skipped if it can't. You can also block recently used passwords.

The rules apply to passwords set on the Users screen and the change-password screen, including an administrator's reset for someone else, which counts as a fresh change. A password set through the forgot-password page must meet the same strength rules, and the change is recorded. Reuse checks run only on the Users and change-password screens. Signing in is not checked, and existing passwords are never re-checked.

Passwords can also expire after a number of days. Existing accounts count from the day you install Password Policy, and staff are sent to the change screen on their next admin page. There they must give their current password, and wrong guesses are limited to five every 15 minutes. Warning emails need working mail and queued jobs. To force a change, turn on the forced-change setting, then use Require password change on chosen users. The Users table marks them, with filters for who must change and who has expired.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/password-policy).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/password-policy).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.78`, `capell-app/core ^1.0.87`, `laravel/framework ^12.61.1|^13.12.0`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-data ^4.5`, `spatie/laravel-package-tools ^1.14.1`.
- **Install:** `composer require capell-app/password-policy`.

## Quick Start

1. Install the package: `composer require capell-app/password-policy`.
2. Open the package admin surface at `/admin/password-policy/settings` and confirm Password Policy is available.

## For Developers

Policy evaluation and password updates live in typed Actions, while middleware enforces the result consistently across admin requests.

## Configure

- **Configuration files:** `config/capell-password-policy.php`.
- **Admin settings:** `Capell\PasswordPolicy\Settings\PasswordPolicySettings`.
- **Commands:** `php artisan capell:password-policy:doctor`, `php artisan capell:password-policy:expire-stale`, `php artisan capell:password-policy:prune-history`, `php artisan capell:password-policy:require-change`, `php artisan capell:password-policy:send-expiry-warnings`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.78`, `capell-app/core ^1.0.87`.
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
