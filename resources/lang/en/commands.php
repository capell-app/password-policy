<?php

declare(strict_types=1);

return [
    'doctor_failed' => 'failed',
    'doctor_passed' => 'passed',
    'expire_stale_complete' => 'Matched :count users with stale passwords.',
    'expire_stale_dated' => 'Matched :count users without a password date. Their password age counts from today.',
    'expire_stale_unavailable' => 'Password expiry columns are not installed.',
    'positive_integer_required' => 'Options must be positive integers.',
    'prune_history_complete' => 'Matched :count old password history rows.',
    'require_change_complete' => 'Matched :count users for password change.',
    'require_change_sites_unsupported' => 'The --site option needs Spatie permission teams, because site membership is a role on that site. Use --role instead.',
    'require_change_scope_required' => 'Pass exactly one scope: --user-id, --all, or --role and/or --site.',
    'require_change_unavailable' => 'Forced password-change column is not installed.',
    'send_expiry_warnings_complete' => 'Sent :count password expiry warning notifications.',
];
