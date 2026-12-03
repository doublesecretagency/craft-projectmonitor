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

/**
 * Loads the plugin class which matches the installed version of Craft.
 *
 * Both files declare `doublesecretagency\projectmonitor\ProjectMonitor`.
 * Only one is ever loaded, so the native file may use syntax older PHP can't parse.
 */

// If the native plugin base class exists
if (class_exists(\CraftCms\Cms\Plugin\Plugin::class)) {
    // Load the native plugin
    require __DIR__.'/native/ProjectMonitor.php';
} else {
    // Load the classic plugin
    require __DIR__.'/classic/ProjectMonitor.php';
}
