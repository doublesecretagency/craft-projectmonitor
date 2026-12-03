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

use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Enums\ControlMode;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;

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
     */
    public function __construct(
        private Settings $settings,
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
                'securityString',
                $overrides,
                Field::make(
                    t('Security String', category: 'project-monitor'),
                    Text::make('securityString')->monospace()->autocomplete(false)
                )->instructions(t('Pings must carry this string to get an answer. Set it to an environment variable, like `$PROJECT_MONITOR_SECURITY_STRING`, and keep the value in your .env file.', category: 'project-monitor'))
            ),
            $this->field(
                'replyToProjectMonitorPings',
                $overrides,
                Field::make(
                    t('Answer pings', category: 'project-monitor'),
                    Lightswitch::make('replyToProjectMonitorPings')
                )->instructions(t('Turn this off to stop sending this site’s health report to Project Monitor.', category: 'project-monitor'))
            ),
        ]);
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
