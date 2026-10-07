<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Filament\Extenders;

use Capell\Admin\Contracts\Extenders\AdminPanelExtender;
use Capell\PasswordPolicy\Filament\Pages\ForcedPasswordChangePage;
use Capell\PasswordPolicy\Http\Middleware\EnsurePasswordPolicyCompliance;
use Filament\Panel;
use Override;

class PasswordPolicyPanelExtender implements AdminPanelExtender
{
    #[Override]
    public function extend(Panel $panel): void
    {
        $panel->pages([ForcedPasswordChangePage::class]);

        $panel->authMiddleware([
            EnsurePasswordPolicyCompliance::class,
        ], isPersistent: true);
    }
}
