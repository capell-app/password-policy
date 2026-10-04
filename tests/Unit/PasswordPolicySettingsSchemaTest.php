<?php

declare(strict_types=1);

use Capell\Core\Database\Factories\UserFactory;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Settings\SettingsSchemaRegistry;
use Capell\PasswordPolicy\Actions\EvaluatePasswordPolicyAction;
use Capell\PasswordPolicy\Actions\MarkUserForPasswordChangeAction;
use Capell\PasswordPolicy\Actions\ValidatePasswordChangeAction;
use Capell\PasswordPolicy\Data\PasswordChangeData;
use Capell\PasswordPolicy\Data\ResolvedPasswordPolicySettingsData;
use Capell\PasswordPolicy\Filament\Pages\PasswordPolicySettingsPage;
use Capell\PasswordPolicy\Filament\Settings\PasswordPolicySettingsSchema;
use Capell\PasswordPolicy\Health\PasswordPolicyHealthCheck;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Component as LivewireComponent;
use PHPUnit\Framework\Assert;

it('adds translated helper text to password policy controls', function (): void {
    $livewire = new class extends LivewireComponent implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $schema = Schema::make($livewire);
    $schema->components(PasswordPolicySettingsSchema::make($schema));

    $components = array_values(array_filter(
        $schema->getComponents(withHidden: true),
        static fn (mixed $component): bool => $component instanceof Component,
    ));
    $components = flattenPasswordPolicySettingsComponents($components);

    $helperTranslations = [
        'password_expiry_days' => __('capell-password-policy::settings.password_expiry_days_helper'),
        'password_expiry_warning_days' => __('capell-password-policy::settings.password_expiry_warning_days_helper'),
        'force_change_enabled' => __('capell-password-policy::settings.force_change_enabled_helper'),
        'minimum_password_length' => __('capell-password-policy::settings.minimum_password_length_helper'),
        'require_mixed_case' => __('capell-password-policy::settings.require_mixed_case_helper'),
        'require_numbers' => __('capell-password-policy::settings.require_numbers_helper'),
        'require_symbols' => __('capell-password-policy::settings.require_symbols_helper'),
        'compromised_password_checks_enabled' => __('capell-password-policy::settings.compromised_password_checks_enabled_helper'),
        'password_history_enabled' => __('capell-password-policy::settings.password_history_enabled_helper'),
        'password_history_count' => __('capell-password-policy::settings.password_history_count_helper'),
    ];

    foreach ($helperTranslations as $field => $translation) {
        expect($translation)
            ->toBeString()
            ->not->toBeEmpty()
            ->not->toBe("capell-password-policy::settings.{$field}_helper");

        $component = collect($components)
            ->first(fn (mixed $component): bool => $component instanceof Component
                && method_exists($component, 'getName')
                && $component->getName() === $field);

        Assert::assertInstanceOf(Component::class, $component, $field);
        expect(passwordPolicyHelperText($component))->toBe($translation);
    }
});

it('builds settings schema controls and exposes package metadata', function (): void {
    $components = PasswordPolicySettingsSchema::make(Schema::make());

    expect(PasswordPolicySettings::group())->toBe('password_policy')
        ->and(PasswordPolicySettings::schema())->toBe(PasswordPolicySettingsSchema::class)
        ->and(PasswordPolicyHealthCheck::compatibleCapellApiVersion())->toBe('^1.0')
        ->and($components)->toHaveCount(4)
        ->and($components[0])->toBeInstanceOf(Grid::class)
        ->and($components[1])->toBeInstanceOf(Grid::class)
        ->and($components[2])->toBeInstanceOf(Grid::class)
        ->and($components[3])->toBeInstanceOf(Grid::class);

    Assert::assertInstanceOf(Grid::class, $components[0]);
    Assert::assertInstanceOf(Grid::class, $components[2]);
    Assert::assertInstanceOf(Grid::class, $components[3]);

    $firstGridComponents = rawPasswordPolicySettingsChildComponents($components[0]);
    $thirdGridComponents = rawPasswordPolicySettingsChildComponents($components[2]);
    $fourthGridComponents = rawPasswordPolicySettingsChildComponents($components[3]);

    expect($firstGridComponents[0])->toBeInstanceOf(Toggle::class)
        ->and($firstGridComponents[1])->toBeInstanceOf(TextInput::class)
        ->and($thirdGridComponents[0])->toBeInstanceOf(TextInput::class)
        ->and($thirdGridComponents[1])->toBeInstanceOf(Toggle::class)
        ->and($thirdGridComponents[2])->toBeInstanceOf(Toggle::class)
        ->and($thirdGridComponents[3])->toBeInstanceOf(Toggle::class)
        ->and($fourthGridComponents[0])->toBeInstanceOf(Toggle::class)
        ->and($fourthGridComponents[1])->toBeInstanceOf(Toggle::class)
        ->and($fourthGridComponents[2])->toBeInstanceOf(TextInput::class);
});

it('describes the minimum password length setting and enforces its value', function (): void {
    $components = PasswordPolicySettingsSchema::make(Schema::make());
    $complexityGridComponents = rawPasswordPolicySettingsChildComponentsForHelper($components[2]);
    $helperText = rawPasswordPolicySettingsHelperText($complexityGridComponents[0]);

    expect($helperText)->toBe('Sets the minimum number of characters required for new passwords.');

    $settings = PasswordPolicySettings::instance();
    $settings->minimum_password_length = 12;
    $settings->save();

    expect(function (): void {
        ValidatePasswordChangeAction::run(
            null,
            new PasswordChangeData(
                password: 'short-pass',
                passwordConfirmation: 'short-pass',
                requireCurrentPassword: false,
            ),
            false,
        );
    })->toThrow(ValidationException::class);

    ValidatePasswordChangeAction::run(
        null,
        new PasswordChangeData(
            password: 'long-enough-password',
            passwordConfirmation: 'long-enough-password',
            requireCurrentPassword: false,
        ),
        false,
    );
});

it('does not register settings or config while the package is uninstalled', function (): void {
    config(['settings.settings' => []]);
    app()->instance(SettingsSchemaRegistry::class, new SettingsSchemaRegistry);
    CapellCore::forcePackageInstalled(PasswordPolicyServiceProvider::$packageName, false);

    app()->register(PasswordPolicyServiceProvider::class, force: true);

    expect(resolve(SettingsSchemaRegistry::class)->getSettingsClass('password_policy'))->toBeNull()
        ->and(config('settings.settings'))->not->toContain(PasswordPolicySettings::class);
});

it('does not expire missing legacy password change timestamps when expiry is enabled', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->force_change_enabled = false;
    $settings->save();

    $user = UserFactory::new()->create([
        'password_changed_at' => null,
    ]);

    $status = EvaluatePasswordPolicyAction::run($user);

    expect($status->passwordExpired)->toBeFalse()
        ->and($status->reason)->toBeNull()
        ->and($status->shouldRedirect())->toBeFalse();
});

it('keeps password change data and resolved settings as typed boundaries', function (): void {
    $input = new PasswordChangeData(
        password: 'new-password',
        passwordConfirmation: 'new-password',
        currentPassword: 'old-password',
        requireCurrentPassword: false,
    );
    $settings = new ResolvedPasswordPolicySettingsData(
        passwordExpiryEnabled: true,
        passwordExpiryDays: 60,
        forceChangeEnabled: true,
        minimumPasswordLength: 12,
        requireMixedCase: true,
        requireNumbers: true,
        requireSymbols: true,
        compromisedPasswordChecksEnabled: false,
        passwordHistoryEnabled: true,
        passwordHistoryCount: 4,
    );

    expect($input->password)->toBe('new-password')
        ->and($input->requireCurrentPassword)->toBeFalse()
        ->and($settings->passwordExpiryDays)->toBe(60)
        ->and($settings->minimumPasswordLength)->toBe(12)
        ->and($settings->requireMixedCase)->toBeTrue()
        ->and($settings->requireNumbers)->toBeTrue()
        ->and($settings->requireSymbols)->toBeTrue()
        ->and($settings->passwordHistoryCount)->toBe(4);
});

it('validates current password when required', function (): void {
    $user = UserFactory::new()->create([
        'password' => Hash::make('old-password'),
    ]);

    expect(function () use ($user): void {
        ValidatePasswordChangeAction::run(
            $user,
            new PasswordChangeData(
                password: 'new-password',
                passwordConfirmation: 'new-password',
                currentPassword: 'wrong-password',
            ),
            false,
        );
    })->toThrow(ValidationException::class);
});

it('enforces configured password complexity rules', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->minimum_password_length = 12;
    $settings->require_mixed_case = true;
    $settings->require_numbers = true;
    $settings->require_symbols = true;
    $settings->save();

    expect(function (): void {
        ValidatePasswordChangeAction::run(
            null,
            new PasswordChangeData(
                password: 'longpassword',
                passwordConfirmation: 'longpassword',
                requireCurrentPassword: false,
            ),
            false,
        );
    })->toThrow(ValidationException::class);

    ValidatePasswordChangeAction::run(
        null,
        new PasswordChangeData(
            password: 'Longpassword1!',
            passwordConfirmation: 'Longpassword1!',
            requireCurrentPassword: false,
        ),
        false,
    );

    expect(true)->toBeTrue();
});

it('checks compromised passwords through a faked hibp range request', function (): void {
    Http::preventStrayRequests();

    $password = 'KnownCompromised1!';
    $passwordHash = strtoupper(sha1($password));
    $hashPrefix = substr($passwordHash, 0, 5);
    $hashSuffix = substr($passwordHash, 5);

    Http::fake([
        'https://api.pwnedpasswords.com/range/' . $hashPrefix => Http::response($hashSuffix . ':12'),
    ]);

    expect(function () use ($password): void {
        ValidatePasswordChangeAction::run(
            null,
            new PasswordChangeData(
                password: $password,
                passwordConfirmation: $password,
                requireCurrentPassword: false,
            ),
            true,
        );
    })->toThrow(ValidationException::class);

    Http::assertSentCount(1);
});

it('marks users for password changes when the backing column exists', function (): void {
    $user = UserFactory::new()->create([
        'must_change_password' => false,
    ]);

    MarkUserForPasswordChangeAction::run($user);
    $user->refresh();

    expect((bool) $user->getAttribute('must_change_password'))->toBeTrue();
});

it('exposes password policy settings page labels and form schema', function (): void {
    $page = new PasswordPolicySettingsPage;
    $schema = $page->form(Schema::make());

    expect(PasswordPolicySettingsPage::getNavigationLabel())->toBeString()
        ->and(PasswordPolicySettingsPage::getNavigationGroup())->toBeString()
        ->and($page->getTitle())->toBeString()
        ->and($schema)->toBeInstanceOf(Schema::class);
});

/**
 * @return array<int, object>
 */
function rawPasswordPolicySettingsChildComponents(Grid $grid): array
{
    $reflectionProperty = new ReflectionProperty($grid, 'childComponents');
    $childComponents = $reflectionProperty->getValue($grid);

    return $childComponents['default'] ?? [];
}

function rawPasswordPolicySettingsHelperText(mixed $field): string
{
    if (! $field instanceof TextInput) {
        throw new RuntimeException('Expected a password policy text input.');
    }

    $reflectionProperty = new ReflectionProperty($field, 'childComponents');
    $childComponents = $reflectionProperty->getValue($field);

    if (! is_array($childComponents)) {
        throw new RuntimeException('Expected password policy child components.');
    }

    $helperTextFactory = $childComponents['below_content'] ?? null;

    if (! is_callable($helperTextFactory)) {
        throw new RuntimeException('Expected a helper text factory.');
    }

    $helperText = $helperTextFactory($field);

    if (! $helperText instanceof Text) {
        throw new RuntimeException('Expected helper text content.');
    }

    $content = $helperText->getContent();

    if (! is_string($content)) {
        throw new RuntimeException('Expected string helper text content.');
    }

    return $content;
}

/**
 * @return array<int, object>
 */
function rawPasswordPolicySettingsChildComponentsForHelper(mixed $component): array
{
    if (! $component instanceof Grid) {
        throw new RuntimeException('Expected a password policy settings grid.');
    }

    $reflectionProperty = new ReflectionProperty($component, 'childComponents');
    $childComponents = $reflectionProperty->getValue($component);
    $defaultComponents = is_array($childComponents) ? ($childComponents['default'] ?? []) : null;

    if (! is_array($defaultComponents)) {
        throw new RuntimeException('Expected password policy grid components.');
    }

    $components = [];

    foreach ($defaultComponents as $childComponent) {
        if (! is_object($childComponent)) {
            throw new RuntimeException('Expected object grid components.');
        }

        $components[] = $childComponent;
    }

    return $components;
}

function passwordPolicyHelperText(Component $component): string
{
    $belowContent = $component->getChildComponents('below_content');

    Assert::assertCount(1, $belowContent);
    Assert::assertInstanceOf(Text::class, $belowContent[0]);

    $content = $belowContent[0]->getContent();
    Assert::assertIsString($content);

    return $content;
}

/**
 * @param  array<array-key, Component>  $components
 * @return list<Component>
 */
function flattenPasswordPolicySettingsComponents(array $components): array
{
    /** @var list<Component> $flattenedComponents */
    $flattenedComponents = [];

    foreach ($components as $component) {
        $flattenedComponents[] = $component;
        foreach ($component->getChildSchemas(withHidden: true) as $childSchema) {
            $childComponents = array_values(array_filter(
                $childSchema->getComponents(withHidden: true),
                static fn (mixed $childComponent): bool => $childComponent instanceof Component,
            ));

            array_push($flattenedComponents, ...flattenPasswordPolicySettingsComponents($childComponents));
        }
    }

    return $flattenedComponents;
}
