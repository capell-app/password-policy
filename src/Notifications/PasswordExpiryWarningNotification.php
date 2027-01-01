<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Notifications;

use Capell\Admin\Support\AdminPanelEntrypoint;
use Capell\PasswordPolicy\Filament\Pages\ForcedPasswordChangePage;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;

final class PasswordExpiryWarningNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly CarbonImmutable $expiresAt,
        private readonly int $daysRemaining,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__('capell-password-policy::notifications.expiry_warning_subject'))
            ->line(__('capell-password-policy::notifications.expiry_warning_intro', [
                'days' => $this->daysRemaining,
                'date' => $this->expiresAt->toFormattedDateString(),
            ]))
            ->line(__('capell-password-policy::notifications.expiry_warning_action'));

        // The daily run has no panel of its own, so the page is found in the panel Capell lives in.
        $panel = AdminPanelEntrypoint::panel();

        return Route::has(ForcedPasswordChangePage::getRouteName(panel: Filament::getPanel($panel)))
            ? $message->action(__('capell-password-policy::notifications.expiry_warning_button'), ForcedPasswordChangePage::getUrl(panel: $panel))
            : $message;
    }
}
