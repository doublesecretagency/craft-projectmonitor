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
 * Creates and checks access keys.
 *
 * @since 1.0.0
 */
class AccessKey
{

    /**
     * @var string Characters a generated access key may contain.
     */
    public const CHARACTERS = 'abcdefghijklmnopqrstuvwxyz0123456789';

    /**
     * @var int Length of a generated access key.
     */
    public const LENGTH = 32;

    /**
     * @var int Shortest access key allowed.
     */
    public const MIN_LENGTH = 16;

    /**
     * @var string LEGACY: name the setting had before it was renamed to Access Key.
     */
    public const LEGACY_SETTING = 'securityString';

    /**
     * @var string LEGACY: env var the setting pointed to before the rename.
     */
    public const LEGACY_ENV = '$PROJECTMONITOR_SECURITYSTRING';

    /**
     * @var string Env var the setting points to by default.
     */
    public const DEFAULT_ENV = '$PROJECTMONITOR_ACCESSKEY';

    /**
     * Carry stored settings from before the rename over to the new name.
     *
     * A site's saved settings still use the old name until they're next saved in the control panel.
     *
     * @param array $settings Settings as stored.
     * @return array Settings using the current name.
     */
    public static function upgradeSettings(array $settings): array
    {
        // If the old name isn't there, bail
        if (!array_key_exists(static::LEGACY_SETTING, $settings)) {
            return $settings;
        }

        // Get the old value
        $old = $settings[static::LEGACY_SETTING];

        // Drop the old name
        unset($settings[static::LEGACY_SETTING]);

        // If the new name isn't set yet, use the old value, moving the old env var to the new one
        if (!array_key_exists('accessKey', $settings)) {
            $settings['accessKey'] = ($old === static::LEGACY_ENV ? static::DEFAULT_ENV : $old);
        }

        // Return the settings
        return $settings;
    }

    /**
     * Generate a random access key.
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
     * Whether an access key has a valid shape.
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
     * Get the usable value of an env-aware access key setting.
     *
     * An unset env var comes back as its own name, like "$PROJECTMONITOR_ACCESSKEY".
     *
     * @param string|null $raw The setting as entered.
     * @param string|null $parsed The setting after env vars were parsed.
     * @return string|null
     */
    public static function resolve(?string $raw, ?string $parsed): ?string
    {
        // Get the trimmed value
        $value = trim((string) $parsed);

        // If it's empty, or still the name of an env var, there's no access key
        if ('' === $value || ('$' === ($value[0] ?? '') && $value === trim((string) $raw))) {
            return null;
        }

        // Return the access key
        return $value;
    }

    /**
     * Whether a provided access key matches the expected one.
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
