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

namespace doublesecretagency\projectmonitor;

use Craft;
use craft\base\Model;
use craft\base\Plugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\helpers\App;
use craft\helpers\Queue;
use craft\helpers\UrlHelper;
use craft\services\Elements;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use doublesecretagency\projectmonitor\classic\DbStore;
use doublesecretagency\projectmonitor\classic\FieldLayouts;
use doublesecretagency\projectmonitor\classic\Health;
use doublesecretagency\projectmonitor\classic\jobs\PingProject;
use doublesecretagency\projectmonitor\classic\Settings;
use doublesecretagency\projectmonitor\core\AccessKey;
use doublesecretagency\projectmonitor\core\Monitor;
use doublesecretagency\projectmonitor\core\Releases;
use doublesecretagency\projectmonitor\elements\Project;
use yii\base\Event;

/**
 * Project Monitor, for Craft 4 and 5.
 *
 * @since 1.0.0
 *
 * @method Settings getSettings()
 */
class ProjectMonitor extends Plugin
{

    /**
     * @var string Free edition, which answers pings.
     */
    public const EDITION_LITE = 'lite';

    /**
     * @var string Paid edition, which also monitors projects.
     */
    public const EDITION_PRO = 'pro';

    /**
     * @var string Permission to view projects.
     */
    public const PERMISSION_VIEW = 'project-monitor-viewProjects';

    /**
     * @var string Permission to see and change each project's access key.
     */
    public const PERMISSION_VIEW_KEYS = 'project-monitor-viewAccessKeys';

    /**
     * @var string Permission to create projects.
     */
    public const PERMISSION_CREATE = 'project-monitor-createProjects';

    /**
     * @var string Permission to save and reorder projects.
     */
    public const PERMISSION_SAVE = 'project-monitor-saveProjects';

    /**
     * @var string Permission to delete projects.
     */
    public const PERMISSION_DELETE = 'project-monitor-deleteProjects';

    /**
     * @inheritdoc
     */
    public string $schemaVersion = '1.0.1';

    /**
     * @inheritdoc
     */
    public bool $hasCpSettings = true;

    /**
     * @var Monitor|null The monitor service, once loaded.
     */
    private ?Monitor $_monitor = null;

    /**
     * @inheritdoc
     */
    public static function editions(): array
    {
        return [
            self::EDITION_LITE,
            self::EDITION_PRO,
        ];
    }

    /**
     * @inheritdoc
     */
    public function init(): void
    {
        // Run parent init
        parent::init();

        // Register the Project element type
        Event::on(
            Elements::class,
            Elements::EVENT_REGISTER_ELEMENT_TYPES,
            static function (RegisterComponentTypesEvent $event) {
                $event->types[] = Project::class;
            }
        );

        // Keep the projects' field layout in project config (console requests apply it too)
        FieldLayouts::register();

        // If console request, bail (there are no console commands)
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            return;
        }

        // Load the web controllers
        $this->controllerNamespace = 'doublesecretagency\\projectmonitor\\classic\\controllers';

        // Only Pro has a CP section
        $this->hasCpSection = $this->isPro();

        // Register CP routes in every edition, so Lite gets a 403 from the controllers rather than a bare template
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            static function (RegisterUrlRulesEvent $event) {
                $event->rules['project-monitor'] = 'project-monitor/monitor/index';
                $event->rules['project-monitor/projects'] = 'project-monitor/projects/index';
                $event->rules['project-monitor/projects/<elementId:\d+>'] = 'elements/edit';
            }
        );

        // If not Pro, bail
        if (!$this->isPro()) {
            return;
        }

        // Register user permissions
        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            function (RegisterUserPermissionsEvent $event) {
                $event->permissions[] = [
                    'heading' => $this->getDisplayName(),
                    'permissions' => [
                        self::PERMISSION_VIEW => [
                            'label' => Craft::t('project-monitor', 'View projects'),
                            'info' => Craft::t('project-monitor', 'Allows viewing existing projects.'),
                            'nested' => [
                                self::PERMISSION_VIEW_KEYS => [
                                    'label' => Craft::t('project-monitor', 'View access keys'),
                                    'info' => Craft::t('project-monitor', 'Allows seeing and changing the access key of each project.'),
                                ],
                                self::PERMISSION_CREATE => [
                                    'label' => Craft::t('project-monitor', 'Create projects'),
                                ],
                                self::PERMISSION_SAVE => [
                                    'label' => Craft::t('project-monitor', 'Save projects'),
                                    'info' => Craft::t('project-monitor', 'Allows saving and reordering existing projects.'),
                                ],
                                self::PERMISSION_DELETE => [
                                    'label' => Craft::t('project-monitor', 'Delete projects'),
                                ],
                            ],
                        ],
                    ],
                ];
            }
        );
    }

    /**
     * @inheritdoc
     */
    public function getCpNavItem(): ?array
    {
        // Get the default nav item
        $item = parent::getCpNavItem();

        // If missing, bail
        if (!$item) {
            return null;
        }

        // Use the chosen name
        $item['label'] = $this->getDisplayName();

        // If the user can view projects, link both screens
        if (Project::currentUserCan(self::PERMISSION_VIEW)) {
            $item['subnav'] = [
                'projects' => ['label' => Craft::t('project-monitor', 'Projects'), 'url' => 'project-monitor/projects'],
                'monitor'  => ['label' => Craft::t('project-monitor', 'Monitor'), 'url' => 'project-monitor'],
            ];
        }

        // Return the nav item
        return $item;
    }

    // ========================================================================= //

    /**
     * Whether the Pro edition is active.
     *
     * @return bool
     */
    public function isPro(): bool
    {
        return $this->is(self::EDITION_PRO);
    }

    /**
     * Get the name shown in the CP, which may be overridden by the `pluginName` setting.
     *
     * @return string
     */
    public function getDisplayName(): string
    {
        // Get the chosen name
        $name = trim((string) $this->getSettings()->pluginName);

        // Return the chosen name, or the default
        return ('' !== $name ? $name : Craft::t('project-monitor', 'Project Monitor'));
    }

    /**
     * Settings saved before the rename to Access Key still use the old name.
     *
     * @inheritdoc
     */
    public function setSettings(array $settings): void
    {
        // Run parent method, with any old setting names carried over
        parent::setSettings(AccessKey::upgradeSettings($settings));
    }

    /**
     * Get this site's own access key, with any env var parsed.
     *
     * @return string|null
     */
    public function getOwnAccessKey(): ?string
    {
        // Get the raw setting
        $raw = $this->getSettings()->accessKey;

        // Return the usable value
        return AccessKey::resolve($raw, App::parseEnv($raw));
    }

    /**
     * Get the monitor service.
     *
     * @return Monitor
     */
    public function getMonitor(): Monitor
    {
        // If already loaded, return it
        if ($this->_monitor) {
            return $this->_monitor;
        }

        // Load the monitor service
        return $this->_monitor = new Monitor(
            new DbStore(),
            static function (int $pingId) {
                // Queue the ping, ahead of slower jobs
                Queue::push(new PingProject(['pingId' => $pingId]), 10);
            },
            static function () {
                return Craft::createGuzzleClient();
            },
            new Releases(
                static function () {
                    return Craft::createGuzzleClient();
                },
                static function (string $key) {
                    return Craft::$app->getCache()->get($key);
                },
                static function (string $key, array $value, int $ttl) {
                    Craft::$app->getCache()->set($key, $value, $ttl);
                }
            ),
            static function () {
                // Build this site's own health report
                return Health::compile();
            }
        );
    }

    /**
     * Get the CP URLs the monitor screen calls.
     *
     * @return array
     */
    public function getMonitorUrls(): array
    {
        return [
            'ping'    => UrlHelper::actionUrl('project-monitor/monitor/ping'),
            'pingAll' => UrlHelper::actionUrl('project-monitor/monitor/ping-all'),
            'status'  => UrlHelper::actionUrl('project-monitor/monitor/status'),
        ];
    }

    // ========================================================================= //

    /**
     * Save the projects' field layout along with the settings.
     *
     * @inheritdoc
     */
    public function beforeSaveSettings(): bool
    {
        // Get the request
        $request = Craft::$app->getRequest();

        // If the settings page posted a field layout, save it first
        if ($this->isPro() && !$request->getIsConsoleRequest() && null !== $request->getBodyParam('settings.fieldLayout')) {
            if (!FieldLayouts::save(Craft::$app->getFields()->assembleLayoutFromPost('settings'))) {
                return false;
            }
        }

        // Run parent method
        return parent::beforeSaveSettings();
    }

    // ========================================================================= //

    /**
     * @inheritdoc
     */
    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    /**
     * @inheritdoc
     */
    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('project-monitor/_classic/settings', [
            'settings' => $this->getSettings(),
            'overrides' => array_keys(Craft::$app->getConfig()->getConfigFromFile('project-monitor')),
            'fieldLayout' => ($this->isPro() ? Project::fieldLayout() : null),
        ]);
    }

    /**
     * @inheritdoc
     */
    protected function afterInstall(): void
    {
        // Get the primary site
        $site = Craft::$app->getSites()->getPrimarySite();

        // Add this site as the first project
        $this->getMonitor()->addSelf(Craft::$app->getSystemName(), $site->getBaseUrl());
    }

    /**
     * @inheritdoc
     */
    protected function afterUninstall(): void
    {
        // Remove the projects' field layout from project config
        FieldLayouts::remove();
    }

}
