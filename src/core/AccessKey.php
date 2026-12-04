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
    public const CHARACTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    /**
     * @var int Length of a generated access key.
     */
    public const LENGTH = 32;

    /**
     * @var int Shortest older key still accepted.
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
     * Build the access key box, with its copy and regenerate buttons.
     *
     * @param string $key The project's key.
     * @param array $labels Translated `copy`, `copied`, `regenerate` and `confirm` text.
     * @param string $input Optional hidden input carrying the key, placed inside the box.
     * @param bool $copy Whether to show the copy button.
     * @param bool $regenerate Whether to show the regenerate button.
     * @return string
     */
    public static function widgetHtml(string $key, array $labels, string $input = '', bool $copy = true, bool $regenerate = true): string
    {
        // Get the escaped values
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        // Get the icons
        $copyIcon = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><rect x="9" y="9" width="11" height="11" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
        $check = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        $regenerateIcon = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M20 12a8 8 0 1 1-2.34-5.66" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M20 4v5h-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';

        // Return the box
        return '<div class="pm-key" data-pm-key data-characters="'.$e(static::CHARACTERS).'" data-length="'.static::LENGTH.'" data-confirm="'.$e($labels['confirm']).'" data-copied="'.$e($labels['copied']).'">'
            .'<code class="pm-key-value" data-pm-key-value>'.$e($key).'</code>'
            .($copy ? '<button type="button" class="pm-key-btn" data-pm-key-copy aria-label="'.$e($labels['copy']).'" title="'.$e($labels['copy']).'"><span class="pm-key-icon-copy">'.$copyIcon.'</span><span class="pm-key-icon-check">'.$check.'</span></button>' : '')
            .($regenerate ? '<button type="button" class="pm-key-btn" data-pm-key-regenerate aria-label="'.$e($labels['regenerate']).'" title="'.$e($labels['regenerate']).'">'.$regenerateIcon.'</button>' : '')
            .'<span class="pm-key-status" data-pm-key-status role="status" aria-live="polite"></span>'
            .$input
            .'</div>';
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
     * A generated key is exactly 32 letters and numbers. Older keys (at least 16 lowercase letters and numbers) still count.
     *
     * @param string|null $value
     * @return bool
     */
    public static function isValid(?string $value): bool
    {
        // Get the trimmed value
        $value = trim((string) $value);

        // If it's a generated key, it's valid
        if (strlen($value) === static::LENGTH && preg_match('/^[A-Za-z0-9]+$/', $value)) {
            return true;
        }

        // Return whether it's an older key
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
