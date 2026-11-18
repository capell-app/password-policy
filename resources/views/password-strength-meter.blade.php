@php
    $levels = __('capell-password-policy::strength.strength_levels');
@endphp

<div
    id="{{ $id }}"
    class="capell-password-strength mt-2 text-sm"
    x-data="{
        value: '',
        rules: @js($rules),
        levels: @js($levels),
        init() {
            const input = document.querySelector(@js($input));

            if (! input) {
                return;
            }

            const read = () => { this.value = input.value ?? ''; };
            input.addEventListener('input', read);
            read();
        },
        met(key) {
            const length = [...this.value].length;

            return {
                min: length >= this.rules.min,
                max: length > 0 && length <= this.rules.max,
                mixedCase: /\p{Ll}/u.test(this.value) && /\p{Lu}/u.test(this.value),
                numbers: /\p{N}/u.test(this.value),
                symbols: /\p{Z}|\p{S}|\p{P}/u.test(this.value),
            }[key] ?? false;
        },
        get score() {
            const length = [...this.value].length;

            if (length === 0) {
                return 0;
            }

            const classes = [/\p{Ll}/u, /\p{Lu}/u, /\p{N}/u, /[^\p{L}\p{N}]/u].filter((pattern) => pattern.test(this.value)).length;
            const distinct = new Set([...this.value]).size;
            let score = length >= this.rules.min ? 2 : 1;

            if (length >= Math.max(this.rules.min + 4, 16)) score++;
            if (classes >= 3 || length >= 24) score++;
            if (distinct < Math.min(length, 6)) score = Math.min(score, 1);

            return Math.min(score, 4);
        },
        get level() {
            return ['empty', 'weak', 'fair', 'good', 'strong'][this.score];
        },
    }"
>
    <div class="flex items-center gap-2">
        <div
            class="flex h-1.5 flex-1 gap-1"
            aria-hidden="true"
        >
            @foreach (range(1, 4) as $step)
                <span
                    class="h-full flex-1 rounded-full bg-gray-200 dark:bg-white/10"
                    x-bind:class="score >= {{ $step }} && (score <= 1 ? 'bg-danger-500!' : (score === 2 ? 'bg-warning-500!' : 'bg-success-500!'))"
                ></span>
            @endforeach
        </div>
        <p class="shrink-0 text-gray-600 dark:text-gray-300" aria-live="polite">
            <span
                x-text="@js(__('capell-password-policy::strength.strength', ['level' => '__LEVEL__'])).replace('__LEVEL__', levels[level])"
            ></span>
        </p>
    </div>

    <p class="mt-2 font-medium text-gray-700 dark:text-gray-200">{{ __('capell-password-policy::strength.heading') }}</p>
    <ul class="mt-1 space-y-1">
        @foreach ($requirements as $requirement)
            <li
                class="flex items-center gap-2"
                x-bind:class="met(@js($requirement['key'])) ? 'text-success-700 dark:text-success-400' : 'text-gray-600 dark:text-gray-400'"
            >
                <span
                    aria-hidden="true"
                    x-text="met(@js($requirement['key'])) ? '✓' : '•'"
                ></span>
                <span>{{ $requirement['label'] }}</span>
                <span
                    class="sr-only"
                    x-text="met(@js($requirement['key'])) ? @js(__('capell-password-policy::strength.met')) : @js(__('capell-password-policy::strength.not_met'))"
                ></span>
            </li>
        @endforeach
    </ul>

    <p class="mt-2 text-gray-500 dark:text-gray-400">{{ __('capell-password-policy::strength.strength_hint') }}</p>
</div>
