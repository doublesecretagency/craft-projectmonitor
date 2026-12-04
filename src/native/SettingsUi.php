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

use CraftCms\Cms\Ui\Controls\FieldLayoutDesigner;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Enums\ControlMode;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use doublesecretagency\projectmonitor\elements\Project;

use function CraftCms\Cms\t;

/**
 * Builds the plugin's settings page, on Craft 6.
 *
 * @since 1.0.0
 */
class SettingsUi
{

    /**
     * @var string Config file which can override the settings.
     */
    private const string CONFIG_FILE = 'config/craft/project-monitor.php';

    /**
     * @param Settings $settings
     * @param array|null $fieldLayout The projects' field layout, or null when projects aren't available (Lite).
     */
    public function __construct(
        private Settings $settings,
        private ?array $fieldLayout = null,
    ) {}

    /**
     * Build the settings page.
     *
     * @param UiContext $context
     * @return Ui
     */
    public function make(UiContext $context = new UiContext()): Ui
    {
        // Get anything set in the config file
        $overrides = (config('craft.project-monitor') ?? []);

        // Return the settings page
        return Ui::make([
            $this->field(
                'accessKey',
                $overrides,
                Field::make(
                    t('Access Key', category: 'project-monitor'),
                    Text::make('accessKey')->monospace()->autocomplete(false)
                )->instructions(t('Outside pings must carry this key to get an answer.', category: 'project-monitor'))
                    ->tip(t('This can be set to an environment variable.', category: 'project-monitor'))
            ),
            $this->field(
                'replyToProjectMonitorPings',
                $overrides,
                Field::make(
                    t('Answer pings', category: 'project-monitor'),
                    Lightswitch::make('replyToProjectMonitorPings')
                )->instructions(t('Respond to outside pings from Project Monitor on an authorized site.', category: 'project-monitor'))
            ),
            ...$this->fieldLayoutDesigner(),
        ]);
    }

    /**
     * Build the designer for the projects' field layout, on Pro only.
     *
     * @return Field[]
     */
    private function fieldLayoutDesigner(): array
    {
        // If projects aren't available, show nothing
        if (null === $this->fieldLayout) {
            return [];
        }

        // Return the designer, saved by ProjectMonitor::beforeSaveSettings()
        return [
            Field::make(
                t('Project Fields', category: 'project-monitor'),
                FieldLayoutDesigner::make('fieldLayout')
                    ->elementType(Project::class)
                    ->value($this->fieldLayout)
            )->instructions(t('Add your own fields to every project. Name, URL and Access Key can be moved, but not removed.', category: 'project-monitor')),
        ];
    }

    /**
     * Lock a field which the config file overrides.
     *
     * @param string $key
     * @param array $overrides
     * @param Field $field
     * @return Field
     */
    private function field(string $key, array $overrides, Field $field): Field
    {
        // If not overridden, return the field as is
        if (!array_key_exists($key, $overrides)) {
            return $field;
        }

        // Make it read-only, and say why
        $field->getControl()?->mode(ControlMode::ReadOnly);
        $field->warning(t('This value was set by the `{key}` key in `{file}`.', ['key' => $key, 'file' => self::CONFIG_FILE], 'project-monitor'));

        // Return the locked field
        return $field;
    }

}
