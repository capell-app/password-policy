# Fortify Integration

Password Policy does not register Laravel Fortify actions for the host app. Host
applications own registration and password-reset workflows, so they should opt
into the package rule where they already validate passwords.

The package also sets Laravel's `Password::defaults()` to the policy's length,
character and breach rules, so Filament's password reset page and any flow that
uses `Password::default()` follow it. Turn that off with
`capell-password-policy.apply_as_default_password_rule`. A host that sets its own
defaults later in boot overrides it; use `PasswordPolicyRule` in that host's
flows to keep reuse and name checks too.

Use `Capell\PasswordPolicy\Rules\PasswordPolicyRule` in Fortify's
`CreateNewUser` and `ResetUserPassword` actions:

```php
use Capell\PasswordPolicy\Rules\PasswordPolicyRule;
use Illuminate\Support\Facades\Validator;

Validator::make($input, [
    'password' => [
        'required',
        'confirmed',
        PasswordPolicyRule::forUser(),
    ],
])->validate();
```

For password resets where the user is already known, pass the user so reuse
history is checked against the current hash and stored history rows:

```php
use Capell\PasswordPolicy\Rules\PasswordPolicyRule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/** @var Authenticatable&Model $user */
Validator::make($input, [
    'password' => [
        'required',
        'confirmed',
        PasswordPolicyRule::forUser($user),
    ],
])->validate();
```

The rule reads the package settings by default, including minimum length,
mixed-case, number, symbol, compromised-password, and history controls. Use
`withCompromisedPasswordCheck(false)` only when a host flow deliberately needs
to bypass the HIBP check while still enforcing the rest of the policy.

## Names and email addresses

When **Block names and email addresses in passwords** is on, the rule rejects a
password that contains a word of four or more characters from the person's
name, the first part of their email address, or the application name. During
registration the account does not exist yet, so pass the submitted values:

```php
PasswordPolicyRule::forUser()->withContextWords([$input['name'], $input['email']]);
```

## Strength meter

Put the meter under a new-password field and point it at the input with a CSS
selector. It lists the policy's length and character rules, ticks them off as
the person types and shows a strength estimate. The server rule stays
authoritative: breach, reuse and name checks run when the form is submitted.

```blade
<input
    id="password"
    name="password"
    type="password"
    autocomplete="new-password"
/>
<x-capell-password-policy::password-strength-meter input="#password" />
```
