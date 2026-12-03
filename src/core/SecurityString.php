<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * Keep an eye on the health of your Craft projects.
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\core;

/**
 * Creates and checks security strings.
 *
 * @since 1.0.0
 */
class SecurityString
{

    /**
     * @var string Characters a generated security string may contain.
     */
    public const CHARACTERS = 'abcdefghijklmnopqrstuvwxyz0123456789';

    /**
     * @var int Length of a generated security string.
     */
    public const LENGTH = 32;

    /**
     * @var int Shortest security string allowed.
     */
    public const MIN_LENGTH = 16;

    /**
     * Generate a random security string.
     *
     * @return string
     */
    public static function generate(): string
    {
        // Initialize the string
        $string = '';

        // Get the highest index of the character list
        $max = strlen(static::CHARACTERS) - 1;

        // Loop until the string is long enough
        for ($i = 0; $i < static::LENGTH; $i++) {
            // Add a random character
            $string .= static::CHARACTERS[random_int(0, $max)];
        }

        // Return the random string
        return $string;
    }

    /**
     * Whether a security string has a valid shape.
     *
     * @param string|null $value
     * @return bool
     */
    public static function isValid(?string $value): bool
    {
        // Get the trimmed value
        $value = trim((string) $value);

        // Return whether it's long enough and only uses allowed characters
        return (strlen($value) >= static::MIN_LENGTH && strlen($value) <= 255 && (bool) preg_match('/^[a-z0-9]+$/', $value));
    }

    /**
     * Get the usable value of an env-aware security string setting.
     *
     * An unset env var comes back as its own name, like "$PROJECT_MONITOR_SECURITY_STRING".
     *
     * @param string|null $raw The setting as entered.
     * @param string|null $parsed The setting after env vars were parsed.
     * @return string|null
     */
    public static function resolve(?string $raw, ?string $parsed): ?string
    {
        // Get the trimmed value
        $value = trim((string) $parsed);

        // If it's empty, or still the name of an env var, there's no security string
        if ('' === $value || ('$' === ($value[0] ?? '') && $value === trim((string) $raw))) {
            return null;
        }

        // Return the security string
        return $value;
    }

    /**
     * Whether a provided security string matches the expected one.
     *
     * @param string|null $expected
     * @param string|null $provided
     * @return bool
     */
    public static function matches(?string $expected, ?string $provided): bool
    {
        // Get both trimmed strings
        $expected = trim((string) $expected);
        $provided = trim((string) $provided);

        // Return whether both exist and match, in constant time
        return ('' !== $expected && '' !== $provided && hash_equals($expected, $provided));
    }

}
