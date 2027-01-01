# Changelog

All notable changes to `capell-app/password-policy` will be documented in this file.

## Unreleased

- While passwords expire automatically, every account without a password date starts a full term on the day the daily run first finds it. That includes people who only visit the website and never open the admin: a term later they are warned and asked for a new password too, all on the same days. Before, their passwords never expired. The settings page says so.
- The user list offers the filter **Password expired** only while passwords expire.
- Asking a group for a new password says so when nobody was changed. It offers only the sites you look after.
- The help on the settings page is in plain words.
- The warning that a password runs out has a button to the page where it is changed. The page is open to everyone for their own password, also before it runs out.
- Lists, clean-ups and links between tables find their rows through an index. Run the new migration.
- The password rule, the record of a password reset and the strength meter keep working on a server that runs only the public role, whose sign-up and reset forms need them.
- Asking several people at once for a new password skips those you may not edit, and says who was left out. Before, one such person stopped the whole request.
- An expiry warning that cannot be sent no longer stops the warnings to everyone after it. It is tried again the next day.
- Added a security weakness check with package-owned posture evidence.
- Declared the settings page permission in the security manifest.
- Inside an application's own panel, expiry warnings and the daily expiry check reach only the people who use Capell.

- Added configurable password expiry warning notifications and the `capell:password-policy:send-expiry-warnings` command for host schedulers.
- Restricted the forced password change page to users whose evaluated password policy status requires it, and redirected successful changes through the current Filament panel URL.
- Added configurable password complexity settings for minimum length, mixed case, numbers, and symbols, and wired them into the password validator.
- Moved admin user-edit password history recording to the post-save path so exactly the previous hash is stored after a successful password change.
- Removed the unimplemented console surface/capability from package metadata.
- Choosing a new password on the forced change screen takes you into the admin. Before, you were signed out straight afterwards and had to sign in again.
- Prevented expiry enablement from locking out legacy admins: install now backfills `password_changed_at`, null legacy timestamps are no longer treated as expired, and the expired-users filter excludes unknown timestamps.
- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.

## 2026-06-03

- Replaced the stub `PasswordPolicyHealthCheck` with real install-health diagnostics: each enabled control (forced change, expiry, history) now fails Diagnostics when its backing column or table is missing.
- Reconciled marketplace copy: `capell.json` `description`/`marketplace.summary` and `composer.json` `description` now share the same buyer-facing summary.
- Added a `down()` method to the password policy settings migration so rollbacks remove the `password_policy.*` settings instead of orphaning them.
