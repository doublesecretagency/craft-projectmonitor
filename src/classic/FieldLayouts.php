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
use craft\db\Table;
use craft\events\ConfigEvent;
use craft\events\DefineFieldLayoutFieldsEvent;
use craft\helpers\Db;
use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\helpers\StringHelper;
use craft\models\FieldLayout;
use doublesecretagency\projectmonitor\core\Projects;
use doublesecretagency\projectmonitor\elements\Project;
use yii\base\Event;

/**
 * Keeps the projects' field layout in project config, on Craft 4 and 5. Mirrors how Craft keeps the address field layout.
 *
 * @since 1.0.0
 */
class FieldLayouts
{

    /**
     * Listen for the built-in fields, and for changes to the saved layout.
     *
     * @return void
     */
    public static function register(): void
    {
        // Offer the built-in fields to the projects' layout, which can never remove them
        Event::on(
            FieldLayout::class,
            FieldLayout::EVENT_DEFINE_NATIVE_FIELDS,
            static function (DefineFieldLayoutFieldsEvent $event) {
                /** @var FieldLayout $layout */
                $layout = $event->sender;
                if (Project::class === $layout->type) {
                    array_push($event->fields, ...Project::nativeFields());
                }
            }
        );

        // Apply the saved layout whenever project config changes it
        Craft::$app->getProjectConfig()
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
        $layout->uid = ($saved?->uid ?? $layout->uid ?? StringHelper::UUID());

        // If invalid, bail
        if (!$layout->validate()) {
            return false;
        }

        // Save it to project config
        Craft::$app->getProjectConfig()->set(Projects::LAYOUT_CONFIG_PATH, [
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
        // Get the fields service
        $fields = Craft::$app->getFields();

        // Get the new value
        $data = $event->newValue;

        // If the layout was removed, go back to the default
        if (empty($data) || empty($config = reset($data))) {
            $fields->deleteLayoutsByType(Project::class);
            static::_linkProjects(null);
            return;
        }

        // Make sure the fields it uses exist first
        ProjectConfigHelper::ensureAllFieldsProcessed();

        // Save the layout, keeping its existing ID
        $layout = FieldLayout::createFromConfig($config);
        $layout->id = Project::savedFieldLayout()?->id;
        $layout->type = Project::class;
        $layout->uid = key($data);
        $fields->saveLayout($layout);

        // Point every project at it
        static::_linkProjects($layout->id);

        // Clear any cached projects
        Craft::$app->getElements()->invalidateCachesForElementType(Project::class);
    }

    /**
     * Remove the layout from project config, when the plugin is uninstalled.
     *
     * @return void
     */
    public static function remove(): void
    {
        Craft::$app->getProjectConfig()->remove(Projects::LAYOUT_CONFIG_PATH, 'Remove the Project Monitor field layout');
    }

    /**
     * Point every project at a field layout.
     *
     * @param int|null $layoutId
     * @return void
     */
    private static function _linkProjects(?int $layoutId): void
    {
        Db::update(Table::ELEMENTS, ['fieldLayoutId' => $layoutId], ['type' => Project::class], [], false);
    }

}
