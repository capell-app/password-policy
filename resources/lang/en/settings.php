<?php

declare(strict_types=1);

return [
    'compromised_password_checks_enabled' => 'Block compromised passwords',
    'compromised_password_checks_enabled_helper' => "Reject new and changed passwords when Laravel's uncompromised check reports a match; availability depends on the configured service and runtime connectivity.",
    'force_change_enabled' => 'Require flagged users to change password on next login',
    'force_change_enabled_helper' => 'When enabled and the package user columns are installed, users flagged by an administrator are sent to the password-change page on their next login.',
    'minimum_password_length' => 'Minimum password length',
    'minimum_password_length_helper' => 'Sets the minimum number of characters required for new passwords.',
    'password_expiry_days' => 'Expiry interval in days',
    'password_expiry_days_helper' => 'Sets the number of days used to calculate expiry from the last recorded password change when automatic expiry is enabled.',
    'password_expiry_enabled' => 'Expire passwords automatically',
    'password_expiry_warning_days' => 'Warning window in days',
    'password_expiry_warning_days_helper' => 'Sets the number of days in the expiry-warning window when automatic expiry and warning emails are enabled.',
    'password_expiry_warning_notifications_enabled' => 'Send expiry warning emails',
    'password_history_count' => 'Remembered passwords',
    'password_history_count_helper' => 'Sets how many most recent stored password histories are checked, in addition to the current password, when password reuse prevention is enabled.',
    'password_history_enabled' => 'Prevent password reuse',
    'password_history_enabled_helper' => 'Reject a new password when it matches the current password or a remembered password hash; the package history table must be installed for remembered hashes to be checked.',
    'require_mixed_case' => 'Require uppercase and lowercase letters',
    'require_mixed_case_helper' => 'Require at least one uppercase and one lowercase letter in new and changed passwords.',
    'require_numbers' => 'Require at least one number',
    'require_numbers_helper' => 'Require at least one number in new and changed passwords.',
    'require_symbols' => 'Require at least one symbol',
    'require_symbols_helper' => 'Require at least one symbol in new and changed passwords.',
    'title' => 'Password Policy',
];
