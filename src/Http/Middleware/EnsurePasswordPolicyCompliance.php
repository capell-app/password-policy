<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Http\Middleware;

use Capell\Admin\Support\Embedded\CapellScreen;
use Capell\Core\Enums\Install\InstallMode;
use Capell\Core\Facades\CapellCore;
use Capell\PasswordPolicy\Actions\EvaluatePasswordPolicyAction;
use Capell\PasswordPolicy\Filament\Pages\ForcedPasswordChangePage;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordPolicyCompliance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('capell-password-policy.enabled', true) !== true
            || ! CapellCore::isPackageEnabled(PasswordPolicyServiceProvider::$packageName)) {
            return $next($request);
        }

        $user = $request->user();

        // In an application's own panel the policy is for the people who use Capell. The page that takes a new password
        // is one of Capell's screens, so nobody else could leave it.
        if (InstallMode::isEmbedded() && ! CapellScreen::isFor($user)) {
            return $next($request);
        }

        if (! $user instanceof Model || ! EvaluatePasswordPolicyAction::run($user)->shouldRedirect()) {
            return $next($request);
        }

        $changePasswordUrl = $this->changePasswordUrl();

        if ($this->isAllowedRoute($request, $changePasswordUrl)) {
            return $next($request);
        }

        abort_if($changePasswordUrl === null, 503);

        return redirect($changePasswordUrl);
    }

    private function changePasswordUrl(): ?string
    {
        $panel = Filament::getCurrentPanel();
        $routeName = ForcedPasswordChangePage::getRouteName(panel: $panel);

        if (! Route::has($routeName)) {
            return null;
        }

        return ForcedPasswordChangePage::getUrl(panel: $panel?->getId());
    }

    private function isAllowedRoute(Request $request, ?string $changePasswordUrl): bool
    {
        if ($request->routeIs('filament.*.auth.logout')) {
            return true;
        }

        if ($changePasswordUrl === null) {
            return false;
        }

        $changePasswordPath = parse_url($changePasswordUrl, PHP_URL_PATH);

        return is_string($changePasswordPath) && $request->is(ltrim($changePasswordPath, '/'));
    }
}
