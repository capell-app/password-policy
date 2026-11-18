<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Support;

/**
 * Finds context-specific words (NIST SP 800-63B) in a candidate password: parts of the person's name, the local part
 * of their email address and the application name. Words shorter than four characters are ignored, so common
 * fragments such as "the" or initials never block a password.
 *
 * A word counts when a run of letters in the password ends with it (so the run is the word, or the word with a prefix
 * such as "my"), or when it makes up at least half the password. "lovelace2026" and "MyLovelace" are caught, while
 * "bookmarks" does not match the name "Mark" and "information" does not match the mailbox "info".
 */
final class ContextWords
{
    public const int MINIMUM_WORD_LENGTH = 4;

    /**
     * @param  iterable<mixed>  $sources
     * @return string|null The first word the password contains, or null when it contains none.
     */
    public static function containedIn(string $password, iterable $sources): ?string
    {
        $haystack = mb_strtolower($password);
        $runs = preg_split('/[^\p{L}]+/u', $haystack, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $length = mb_strlen($haystack);

        foreach (self::words($sources) as $word) {
            if (! str_contains($haystack, $word)) {
                continue;
            }

            if (mb_strlen($word) * 2 >= $length) {
                return $word;
            }

            foreach ($runs as $run) {
                if (str_ends_with($run, $word)) {
                    return $word;
                }
            }
        }

        return null;
    }

    /**
     * @param  iterable<mixed>  $sources
     * @return list<string>
     */
    public static function words(iterable $sources): array
    {
        $words = [];

        foreach ($sources as $source) {
            if (! is_string($source)) {
                continue;
            }

            $source = mb_strtolower(trim($source));

            // Only the mailbox name identifies the person; the domain is shared with everyone at that provider.
            if (str_contains($source, '@')) {
                $source = strstr($source, '@', true) ?: '';
            }

            foreach (preg_split('/[^\p{L}\p{N}]+/u', $source) ?: [] as $word) {
                if (mb_strlen($word) >= self::MINIMUM_WORD_LENGTH) {
                    $words[$word] = $word;
                }
            }
        }

        return array_values($words);
    }
}
