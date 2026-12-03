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

declare(strict_types=1);

namespace doublesecretagency\projectmonitor\native;

use CraftCms\Cms\Plugin\PluginSettings;

/**
 * Settings of Project Monitor, for Craft 6.
 *
 * @since 1.0.0
 */
class Settings extends PluginSettings
{

    /**
     * @var string|null This site's security string, or the env var which holds it.
     */
    public ?string $securityString = '$PROJECT_MONITOR_SECURITY_STRING';

    /**
     * @var bool Whether this site answers pings.
     */
    public bool $replyToProjectMonitorPings = true;

    /**
     * @var string|null Name shown in the CP nav, instead of "Project Monitor".
     */
    public ?string $pluginName = null;

}
