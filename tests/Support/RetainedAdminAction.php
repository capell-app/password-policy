<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Tests\Support;

use Livewire\Component;

final class RetainedAdminAction extends Component
{
    public static int $mutations = 0;

    public function mutate(): void
    {
        self::$mutations++;
    }

    public function render(): string
    {
        return '<div>Retained admin action</div>';
    }
}
