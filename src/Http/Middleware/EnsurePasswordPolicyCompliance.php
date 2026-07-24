<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Http\Middleware;

use Capell\PasswordPolicy\Actions\EvaluatePasswordPolicyAction;
use Capell\PasswordPolicy\Filament\Pages\ForcedPasswordChangePage;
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
        $user = $request->user();

        $changePasswordUrl = $this->changePasswordUrl();

        if (! $user instanceof Model || $changePasswordUrl === null || $this->isAllowedRoute($request, $changePasswordUrl)) {
            return $next($request);
        }

        if (! EvaluatePasswordPolicyAction::run($user)->shouldRedirect()) {
            return $next($request);
        }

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

    private function isAllowedRoute(Request $request, string $changePasswordUrl): bool
    {
        $changePasswordPath = parse_url($changePasswordUrl, PHP_URL_PATH);

        if (is_string($changePasswordPath) && $request->is(ltrim($changePasswordPath, '/'))) {
            return true;
        }

        return $request->routeIs('filament.*.auth.logout');
    }
}
