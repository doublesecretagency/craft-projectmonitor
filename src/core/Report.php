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
 * Describes the shape of the health report.
 *
 * @since 1.0.0
 */
class Report
{

    /**
     * @var int Version of the report's shape. Bump it when a key changes meaning.
     */
    public const SCHEMA = 1;

    /**
     * @var int Seconds to wait for Craft's update check, well inside the ping's own 15.
     */
    public const UPDATES_TIMEOUT = 5;

    /**
     * @var int Seconds to wait for a connection to Craft's update server.
     */
    public const UPDATES_CONNECT_TIMEOUT = 3;

    /**
     * Sort a list of plugins by name.
     *
     * @param array $plugins
     * @return array
     */
    public static function sortPlugins(array $plugins): array
    {
        // Sort the plugins by name
        usort($plugins, static function ($a, $b) {
            return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        // Return the sorted plugins
        return $plugins;
    }

}
