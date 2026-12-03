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
 * Loads the Project element which matches the installed version of Craft.
 *
 * Both files declare `doublesecretagency\projectmonitor\elements\Project`.
 * Craft stores that class name in `elements.type`, so keeping it the same on every
 * version means an upgrade from Craft 5 to Craft 6 finds its projects unchanged.
 */

// If the native element base class exists
if (class_exists(\CraftCms\Cms\Element\Element::class)) {
    // Load the native element
    require __DIR__.'/../native/Elements/Project.php';
} else {
    // Load the classic element
    require __DIR__.'/../classic/elements/Project.php';
}
