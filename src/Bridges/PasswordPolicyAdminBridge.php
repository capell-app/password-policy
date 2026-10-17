<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Bridges;

use Capell\Admin\Contracts\Bridges\AdminBridge;
use Capell\Admin\Contracts\Bridges\UserResourceBridge;
use Capell\Admin\Contracts\Extenders\AdminPanelExtender;
use Capell\Admin\Data\AdminSurfaceContributionData;
use Capell\Admin\Data\Bridges\AdminBridgeContextData;
use Capell\Admin\Data\Extensions\ExtensionManagementSurfaceData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Support\Bridges\AdminBridgeRegistrar;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyPanelExtender;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyUserResourceBridge;
use Capell\PasswordPolicy\Filament\Pages\ForcedPasswordChangePage;
use Capell\PasswordPolicy\Filament\Pages\PasswordPolicySettingsPage;
use Filament\Support\Icons\Heroicon;
use Override;

final class PasswordPolicyAdminBridge implements AdminBridge
{
    #[Override]
    public function isEnabled(AdminBridgeContextData $context): bool
    {
        return true;
    }

    #[Override]
    public function register(AdminBridgeRegistrar $registrar, AdminBridgeContextData $context): void
    {
        $registrar->page(ForcedPasswordChangePage::class);
        $registrar->page(PasswordPolicySettingsPage::class);
        if ($this->hasPanelExtender()) {
            CapellAdmin::contributeToAdminSurface(
                AdminSurfaceContributionData::panelExtender(PasswordPolicyPanelExtender::class),
            );
        } else {
            $registrar->panelExtender(PasswordPolicyPanelExtender::class);
            app()->instance(AdminPanelExtender::TAG . ':' . PasswordPolicyPanelExtender::class, true);
        }

        $registrar->extensionManagementSurface(ExtensionManagementSurfaceData::settings(
            packageName: $context->packageName,
            label: 'capell-password-policy::settings.title',
            settingsGroup: 'password_policy',
            icon: Heroicon::OutlinedKey,
        ));
        if (! $this->hasUserResourceBridge()) {
            $registrar->userResourceBridge(PasswordPolicyUserResourceBridge::class);
            app()->instance(UserResourceBridge::TAG . ':' . PasswordPolicyUserResourceBridge::class, true);
        }
    }

    private function hasUserResourceBridge(): bool
    {
        return app()->bound(UserResourceBridge::TAG . ':' . PasswordPolicyUserResourceBridge::class);
    }

    private function hasPanelExtender(): bool
    {
        return app()->bound(AdminPanelExtender::TAG . ':' . PasswordPolicyPanelExtender::class);
    }
}
