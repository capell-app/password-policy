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

final class PasswordPolicyAdminBridge implements AdminBridge
{
    public function isEnabled(AdminBridgeContextData $context): bool
    {
        return true;
    }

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
        }

        $registrar->extensionManagementSurface(ExtensionManagementSurfaceData::settings(
            packageName: $context->packageName,
            label: 'capell-password-policy::settings.title',
            settingsGroup: 'password_policy',
            icon: Heroicon::OutlinedKey,
        ));
        if (! $this->hasUserResourceBridge()) {
            $registrar->userResourceBridge(PasswordPolicyUserResourceBridge::class);
        }
    }

    private function hasUserResourceBridge(): bool
    {
        return collect(app()->tagged(UserResourceBridge::TAG))->contains(
            static fn (object $bridge): bool => $bridge instanceof PasswordPolicyUserResourceBridge,
        );
    }

    private function hasPanelExtender(): bool
    {
        return collect(app()->tagged(AdminPanelExtender::TAG))->contains(
            static fn (object $extender): bool => $extender instanceof PasswordPolicyPanelExtender,
        );
    }
}
