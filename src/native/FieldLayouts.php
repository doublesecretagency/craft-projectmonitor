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

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\NativeFields;
use CraftCms\Cms\ProjectConfig\Events\ConfigEvent;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\ProjectConfig\ProjectConfigHelper;
use CraftCms\Cms\Support\Facades\ElementCaches;
use CraftCms\Cms\Support\Facades\Fields;
use doublesecretagency\projectmonitor\core\Projects;
use doublesecretagency\projectmonitor\elements\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps the projects' field layout in project config, on Craft 6. Mirrors how Craft keeps the address field layout.
 *
 * @since 1.0.0
 */
class FieldLayouts
{

    /**
     * @var bool Whether the listeners are registered.
     */
    private static bool $registered = false;

    /**
     * Listen for the built-in fields, and for changes to the saved layout.
     *
     * @return void
     */
    public static function register(): void
    {
        // If already listening, bail
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        // Offer the built-in fields to the projects' layout, which can never remove them
        app(NativeFields::class)->register('project-monitor', static function (FieldLayout $fieldLayout, array $fields): array {
            if (Project::class === $fieldLayout->type) {
                array_push($fields, ...Project::nativeFields());
            }
            return $fields;
        });

        // Apply the saved layout whenever project config changes it
        app(ProjectConfig::class)
            ->onAdd(Projects::LAYOUT_CONFIG_PATH, [self::class, 'handleChanged'])
            ->onUpdate(Projects::LAYOUT_CONFIG_PATH, [self::class, 'handleChanged'])
            ->onRemove(Projects::LAYOUT_CONFIG_PATH, [self::class, 'handleChanged']);
    }

    /**
     * Save the projects' layout to project config.
     *
     * @param FieldLayout $layout
     * @return bool
     */
    public static function save(FieldLayout $layout): bool
    {
        // Keep the saved layout's ID and UID, if there is one
        $saved = Project::savedFieldLayout();
        $layout->type = Project::class;
        $layout->id = $saved?->id;
        $layout->uid = ($saved?->uid ?? $layout->uid ?? Str::uuid()->toString());

        // If invalid, bail
        if (!$layout->validate()) {
            return false;
        }

        // Save it to project config
        app(ProjectConfig::class)->set(Projects::LAYOUT_CONFIG_PATH, [
            $layout->uid => $layout->getConfig(),
        ], 'Save the Project Monitor field layout');

        // Saved
        return true;
    }

    /**
     * Apply the layout in project config to the database.
     *
     * @param ConfigEvent $event
     * @return void
     */
    public static function handleChanged(ConfigEvent $event): void
    {
        // Get the new value
        $data = $event->newValue;

        // If the layout was removed, go back to the default
        if (empty($data) || empty($config = reset($data))) {
            Fields::deleteLayoutsByType(Project::class);
            static::linkProjects(null);
            return;
        }

        // Make sure the fields it uses exist first
        ProjectConfigHelper::ensureAllFieldsProcessed();

        // Save the layout, keeping its existing ID
        $layout = FieldLayout::createFromConfig($config);
        $layout->id = Project::savedFieldLayout()?->id;
        $layout->type = Project::class;
        $layout->uid = key($data);
        Fields::saveLayout($layout);

        // Point every project at it
        static::linkProjects($layout->id);

        // Clear any cached projects
        ElementCaches::invalidateForElementType(Project::class);
    }

    /**
     * Remove the layout from project config, when the plugin is uninstalled.
     *
     * @return void
     */
    public static function remove(): void
    {
        app(ProjectConfig::class)->remove(Projects::LAYOUT_CONFIG_PATH, 'Remove the Project Monitor field layout');
    }

    /**
     * Point every project at a field layout.
     *
     * @param int|null $layoutId
     * @return void
     */
    private static function linkProjects(?int $layoutId): void
    {
        DB::table(Table::ELEMENTS)->where('type', Project::class)->update(['fieldLayoutId' => $layoutId]);
    }

}
