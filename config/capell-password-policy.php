<?php

declare(strict_types=1);

return [
    'enabled' => true,

    // Make Laravel's Password::defaults() follow the policy (Filament password reset and host flows using it).
    'apply_as_default_password_rule' => true,
];
