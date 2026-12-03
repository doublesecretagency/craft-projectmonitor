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

namespace doublesecretagency\projectmonitor\classic;

use Craft;

/**
 * Smooths over the differences between Craft 4 and Craft 5.
 *
 * @since 1.0.0
 */
class Compat
{

    /**
     * Whether the site is running Craft 4.
     *
     * @return bool
     */
    public static function isCraft4(): bool
    {
        // Get the current Craft version
        $version = Craft::$app->getVersion();

        // Return whether it falls within Craft 4
        return (version_compare($version, '4.0.0', '>=') && version_compare($version, '5.0.0', '<'));
    }

    /**
     * Whether the site is running Craft 5.
     *
     * @return bool
     */
    public static function isCraft5(): bool
    {
        // Get the current Craft version
        $version = Craft::$app->getVersion();

        // Return whether it falls within Craft 5
        return (version_compare($version, '5.0.0', '>=') && version_compare($version, '6.0.0', '<'));
    }

    /**
     * Get the name of the Craft edition.
     *
     * Craft 5 exposes `Craft::$app->edition->name`.
     * Craft 4 exposed `Craft::$app->getEditionName()`.
     *
     * @return string|null Name of the edition (ie: "Solo", "Pro").
     */
    public static function editionName(): ?string
    {
        // If running Craft 4, use the original method
        if (static::isCraft4()) {
            return Craft::$app->getEditionName();
        }

        // Get the edition enum
        $edition = (Craft::$app->edition ?? null);

        // Return the name of the edition
        return (is_object($edition) ? $edition->name : null);
    }

}
