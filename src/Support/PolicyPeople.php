<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Support;

use Capell\Admin\Support\Embedded\CapellPeople;
use Capell\Core\Enums\Install\InstallMode;
use Capell\PasswordPolicy\Actions\RequirePasswordChangeForAudienceAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The accounts the daily expiry work may write to. An application with Capell in its own panel keeps its customers in
 * the same table; the policy is for the people who use Capell, as it is when a page of the panel is opened.
 */
final class PolicyPeople
{
    /** @return Builder<Model> */
    public static function query(): Builder
    {
        $userModel = RequirePasswordChangeForAudienceAction::userModel();

        if (! InstallMode::isEmbedded()) {
            return $userModel::query();
        }

        return CapellPeople::query() ?? $userModel::query()->whereRaw('1 = 0');
    }
}
