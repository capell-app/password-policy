<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Tests\Feature;

use Capell\Admin\Support\AdminRouteProvenance;
use Capell\Core\Actions\RuntimeRefresh\RefreshInstalledPackageRuntimeAction;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Settings\SettingsSchemaRegistry;
use Capell\PasswordPolicy\Filament\Pages\ForcedPasswordChangePage;
use Capell\PasswordPolicy\Http\Middleware\EnsurePasswordPolicyCompliance;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Capell\PasswordPolicy\Tests\PasswordPolicyTestCase;
use Capell\PasswordPolicy\Tests\Support\RetainedAdminAction;
use Capell\Tests\Support\Filament\RegisteredPanel;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;
use Override;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use stdClass;

final class InProcessInstallationTest extends PasswordPolicyTestCase
{
    #[Test]
    public function enforces_forced_changes_on_the_next_real_admin_request_after_in_process_installation(): void
    {
        $panel = RegisteredPanel::get('admin');
        $this->get('/admin')->assertOk();

        $this->refreshPasswordPolicyInstallation();

        $this->get('/admin')->assertRedirect();
        expect(RegisteredPanel::get('admin'))->toBe($panel)
            ->and(Route::has(ForcedPasswordChangePage::getRouteName(panel: $panel)))->toBeTrue();

        $changePasswordUrl = ForcedPasswordChangePage::getUrl(panel: 'admin');
        $this->get('/admin')->assertRedirect($changePasswordUrl);
        $this->get($changePasswordUrl)->assertOk();

        $this->refreshPasswordPolicyInstallation();
        expect(array_keys($panel->getAuthMiddleware(), EnsurePasswordPolicyCompliance::class, true))->toHaveCount(1);
        $this->get('/admin')->assertRedirect($changePasswordUrl);
        $this->get($changePasswordUrl)->assertOk();
    }

    #[Test]
    public function leaves_admin_requests_unchanged_while_uninstalled_and_denies_the_hidden_change_page(): void
    {
        $this->get('/admin')->assertOk();
        $this->get('/admin/password-policy/change-password')->assertForbidden();
    }

    #[Test]
    public function blocks_a_retained_livewire_admin_action_after_in_process_installation(): void
    {
        RetainedAdminAction::$mutations = 0;
        Livewire::component('password-policy-retained-action', RetainedAdminAction::class);
        $router = resolve(Router::class);
        $dashboard = $router->getRoutes()->getByName('filament.admin.pages.capell-dashboard');

        throw_if($dashboard === null, RuntimeException::class, 'Expected the admin dashboard route.');

        // Attribute the route to the admin panel the way extension code must, so the runtime guard serves it
        // with the panel's whole stack instead of refusing it as an unattributed route running admin code.
        AdminRouteProvenance::entrypoint(static function (): void {
            Route::get('/password-policy-retained-action', static fn (): string => Livewire::mount('password-policy-retained-action'))
                ->name('filament.admin.password-policy-retained-action');
        });

        $page = $this->get('/admin/password-policy-retained-action')->assertOk();
        $snapshot = $this->snapshotFrom((string) $page->getContent(), 'password-policy-retained-action');

        $this->refreshPasswordPolicyInstallation();

        $changePasswordUrl = ForcedPasswordChangePage::getUrl(panel: 'admin');
        $this->get('/admin/password-policy-retained-action')->assertRedirect($changePasswordUrl);

        $response = $this->postJson(resolve(HandleRequests::class)->getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => new stdClass,
                'calls' => [['path' => '', 'method' => 'mutate', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true']);

        $this->assertSame(0, RetainedAdminAction::$mutations, 'The retained admin action must not execute after installation.');
        $response->assertRedirect($changePasswordUrl);

        $orderedMiddleware = $router->gatherRouteMiddleware($dashboard);
        $persistentMiddleware = resolve(PersistentMiddleware::class)->getPersistentMiddleware();
        $replayedMiddleware = array_values(array_intersect($orderedMiddleware, $persistentMiddleware));

        foreach ([$orderedMiddleware, $replayedMiddleware] as $middleware) {
            $this->assertContains(Authenticate::class, $middleware);
            $this->assertContains(EnsurePasswordPolicyCompliance::class, $middleware);
            $this->assertLessThan(
                array_search(EnsurePasswordPolicyCompliance::class, $middleware, true),
                array_search(Authenticate::class, $middleware, true),
            );
        }
    }

    #[Test]
    public function allows_the_forced_change_pages_livewire_submission_after_in_process_installation(): void
    {
        $user = $this->authenticatedUser();
        $user->forceFill(['password' => Hash::make('current-password')])->save();

        $this->refreshPasswordPolicyInstallation();

        $page = $this->get(ForcedPasswordChangePage::getUrl(panel: 'admin'))->assertOk();
        $snapshot = $this->snapshotFrom((string) $page->getContent(), Livewire::new(ForcedPasswordChangePage::class)->getName());

        $this->postJson(resolve(HandleRequests::class)->getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => [
                    'data.current_password' => 'current-password',
                    'data.password' => 'changed-password',
                    'data.password_confirmation' => 'changed-password',
                ],
                'calls' => [['path' => '', 'method' => 'updatePassword', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true'])
            ->assertOk()
            ->assertJsonPath('components.0.effects.redirect', RegisteredPanel::get('admin')->getUrl());

        $user->refresh();
        $this->assertFalse((bool) $user->getAttribute('must_change_password'));
        $passwordHash = $user->getAttribute('password');
        $this->assertIsString($passwordHash);
        $this->assertTrue(Hash::check('changed-password', $passwordHash));

        // The password update invalidates the existing session's password hash.
        $this->get('/admin')->assertRedirect(Filament::getLoginUrl());
        $this->assertGuest();
        $email = $user->getAttribute('email');
        $this->assertIsString($email);
        $this->assertTrue(auth()->attempt([
            'email' => $email,
            'password' => 'changed-password',
        ]));
        $this->get('/admin')->assertOk();
    }

    #[Test]
    public function allows_logout_but_denies_admin_access_when_the_change_route_is_missing(): void
    {
        $this->refreshPasswordPolicyInstallation();

        $routeName = ForcedPasswordChangePage::getRouteName(panel: RegisteredPanel::get('admin'));
        $routes = new RouteCollection;

        foreach (resolve(Router::class)->getRoutes()->getRoutes() as $route) {
            if ($route->getName() !== $routeName) {
                $routes->add($route);
            }
        }

        resolve(Router::class)->setRoutes($routes);
        $this->assertFalse(Route::has($routeName));
        $this->get('/admin')->assertStatus(503);
        $this->post('/admin/logout')->assertRedirect();
        $this->assertGuest();
    }

    #[Test]
    public function leaves_admin_requests_unchanged_when_the_extension_is_disabled(): void
    {
        $this->refreshPasswordPolicyInstallation();
        CapellCore::markPackageDisabled(PasswordPolicyServiceProvider::$packageName);

        expect(CapellCore::isPackageEnabled(PasswordPolicyServiceProvider::$packageName))->toBeFalse();
        $this->get('/admin')->assertOk();
        $this->get('/admin/password-policy/change-password')->assertForbidden();
    }

    #[Test]
    public function leaves_admin_requests_unchanged_while_disabled_and_enforces_them_when_enabled_in_the_same_process(): void
    {
        config(['capell-password-policy.enabled' => false]);
        $this->refreshPasswordPolicyInstallation();

        $this->get('/admin')->assertOk();
        $this->get('/admin/password-policy/change-password')->assertForbidden();

        config(['capell-password-policy.enabled' => true]);
        $this->refreshPasswordPolicyInstallation();

        $changePasswordUrl = ForcedPasswordChangePage::getUrl(panel: 'admin');
        expect(resolve(SettingsSchemaRegistry::class)->getSettingsClass('password_policy'))
            ->toBe(PasswordPolicySettings::class);
        $this->get('/admin')->assertRedirect($changePasswordUrl);
        $this->get($changePasswordUrl)->assertOk();

        config(['capell-password-policy.enabled' => false]);
        $this->get('/admin')->assertOk();
        $this->get($changePasswordUrl)->assertForbidden();
    }

    // PHPUnit's inherited setUp hook has priority 0; configure this scenario after it has prepared the application.
    #[Before(-1)]
    protected function configureInstallationScenario(): void
    {
        resolve(Kernel::class)->all();
        Filament::setCurrentPanel(RegisteredPanel::get('admin'));
        $this->assertTrue(DB::connection()->getPdo()->inTransaction(), 'Password Policy fixture migrations must preserve the test transaction.');
        $settings = PasswordPolicySettings::instance();
        $settings->force_change_enabled = true;
        $settings->save();
        $this->actingAsAdmin(['must_change_password' => true]);
    }

    /** @return list<string> */
    #[Override]
    protected function dependencyMigrationSourceFiles(): array
    {
        // Keep the runtime uninstalled while preparing its schema before the test transaction starts.
        $files = glob(dirname(__DIR__, 2) . '/database/migrations/*.php') ?: [];

        return [...parent::dependencyMigrationSourceFiles(), ...$files];
    }

    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);

        CapellCore::forcePackageInstalled(PasswordPolicyServiceProvider::$packageName, false);
    }

    private function refreshPasswordPolicyInstallation(): void
    {
        CapellCore::markPackageInstalled(PasswordPolicyServiceProvider::$packageName);
        RefreshInstalledPackageRuntimeAction::run(CapellCore::getPackage(PasswordPolicyServiceProvider::$packageName));
    }

    private function snapshotFrom(string $html, string $componentName): string
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

        foreach ($matches[1] as $encoded) {
            $snapshot = html_entity_decode($encoded, ENT_QUOTES | ENT_HTML5);
            /** @var array{memo: array{name: string}} $decoded */
            $decoded = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);

            if ($decoded['memo']['name'] === $componentName) {
                return $snapshot;
            }
        }

        throw new RuntimeException('Expected the server-signed snapshot for ' . $componentName . '.');
    }
}
