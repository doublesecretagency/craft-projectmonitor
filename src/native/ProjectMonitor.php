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

namespace doublesecretagency\projectmonitor;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Plugin\Plugin;
use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\User\Data\Permission;
use doublesecretagency\projectmonitor\core\AccessKey;
use doublesecretagency\projectmonitor\core\Monitor;
use doublesecretagency\projectmonitor\core\Releases;
use doublesecretagency\projectmonitor\elements\Project;
use doublesecretagency\projectmonitor\native\DbStore;
use doublesecretagency\projectmonitor\native\FieldLayouts;
use doublesecretagency\projectmonitor\native\Health;
use doublesecretagency\projectmonitor\native\PingProject;
use doublesecretagency\projectmonitor\native\Settings;
use doublesecretagency\projectmonitor\native\SettingsUi;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;

use function CraftCms\Cms\action_url;
use function CraftCms\Cms\cp_url;
use function CraftCms\Cms\t;

/**
 * Project Monitor, for Craft 6.
 *
 * Uses only the native Craft 6 API, never the Yii adapter.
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
    public const string EDITION_LITE = 'lite';

    /**
     * @var string Paid edition, which also monitors projects.
     */
    public const string EDITION_PRO = 'pro';

    /**
     * @var string Permission to view projects.
     */
    public const string PERMISSION_VIEW = 'project-monitor-viewProjects';

    /**
     * @var string Permission to see and change each project's access key.
     */
    public const string PERMISSION_VIEW_KEYS = 'project-monitor-viewAccessKeys';

    /**
     * @var string Permission to create projects.
     */
    public const string PERMISSION_CREATE = 'project-monitor-createProjects';

    /**
     * @var string Permission to save and reorder projects.
     */
    public const string PERMISSION_SAVE = 'project-monitor-saveProjects';

    /**
     * @var string Permission to delete projects.
     */
    public const string PERMISSION_DELETE = 'project-monitor-deleteProjects';

    /**
     * @inheritdoc
     */
    public string $schemaVersion = '1.0.1';

    /**
     * @inheritdoc
     */
    public bool $hasCpSettings = true;

    /**
     * @inheritdoc
     */
    protected array $elementTypes = [
        Project::class,
    ];

    /**
     * @inheritdoc
     */
    protected array $scripts = [
        __DIR__.'/../templates/_assets/access-key.js' => 'access-key.js',
    ];

    /**
     * @inheritdoc
     */
    protected array $styles = [
        __DIR__.'/../templates/_assets/access-key.css' => 'access-key.css',
    ];

    /**
     * @var Monitor|null The monitor service, once loaded.
     */
    private ?Monitor $monitor = null;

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
     * Point at `src/`, which holds the templates and translations.
     *
     * The class itself lives in `src/native/`. Routes and migrations resolve from the parent folder.
     *
     * @return string
     */
    public function getBasePath(): string
    {
        return dirname(__DIR__);
    }

    /**
     * @inheritdoc
     */
    public function boot(): void
    {
        // Only Pro has a CP section
        $this->hasCpSection = $this->isPro();

        // Keep the projects' field layout in project config
        FieldLayouts::register();
    }

    /**
     * @inheritdoc
     */
    public function getCpNavItem(): NavItem|array|null
    {
        // If not Pro, bail
        if (!$this->isPro()) {
            return null;
        }

        // Get the nav item, with the chosen name
        $item = (new NavItem())
            ->label($this->getDisplayName())
            ->href($this->handle)
            ->icon('tower-broadcast');

        // If the user can view projects, link both screens
        if (Project::currentUserCan(self::PERMISSION_VIEW)) {
            $item->subnav([
                'projects' => (new NavItem())->label(t('Projects', category: 'project-monitor'))->href("{$this->handle}/projects"),
                'monitor'  => (new NavItem())->label(t('Monitor', category: 'project-monitor'))->href($this->handle),
            ]);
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
        return ('' !== $name ? $name : t('Project Monitor', category: 'project-monitor'));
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
        return AccessKey::resolve($raw, Env::parse($raw));
    }

    /**
     * Get the monitor service.
     *
     * @return Monitor
     */
    public function getMonitor(): Monitor
    {
        return $this->monitor ??= new Monitor(
            new DbStore(),
            static function (int $pingId): void {
                // Queue the ping
                PingProject::dispatch($pingId);
            },
            static fn () => new Client(),
            new Releases(
                static fn () => new Client(),
                static fn (string $key) => Cache::get($key),
                static fn (string $key, array $value, int $ttl) => Cache::put($key, $value, $ttl),
            ),
            static fn () => Health::compile(),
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
            'ping'     => cp_url('project-monitor/ping'),
            'pingAll'  => cp_url('project-monitor/ping-all'),
            'status'   => cp_url('project-monitor/status'),
            'runQueue' => (Cms::config()->runQueueAutomatically ? action_url('queue/run') : null),
        ];
    }

    // ========================================================================= //

    /**
     * @inheritdoc
     */
    protected static function createSettings(): Settings
    {
        return new Settings();
    }

    /**
     * @inheritdoc
     */
    public function settingsUi(UiContext $context = new UiContext()): ?Ui
    {
        // Get the projects' field layout, on Pro only
        $layout = ($this->isPro() ? Project::fieldLayout() : null);

        // Build the settings page
        return (new SettingsUi($this->getSettings(), $layout ? ['id' => $layout->id, 'uid' => $layout->uid, ...($layout->getConfig() ?? [])] : null))->make($context);
    }

    /**
     * Save the projects' field layout along with the settings.
     *
     * @inheritdoc
     */
    public function beforeSaveSettings(): bool
    {
        // If the settings page posted a field layout, save it first
        if ($this->isPro() && !app()->runningInConsole() && request()->has('settings.fieldLayout')) {
            if (!FieldLayouts::save(Fields::assembleLayoutFromPost('settings'))) {
                return false;
            }
        }

        // Run parent method
        return parent::beforeSaveSettings();
    }

    /**
     * @inheritdoc
     */
    protected function getPermissions(): array
    {
        // If not Pro, there's nothing to manage
        if (!$this->isPro()) {
            return [];
        }

        // Return the permissions
        return [
            new Permission(
                self::PERMISSION_VIEW,
                t('View projects', category: 'project-monitor'),
                t('Allows viewing existing projects.', category: 'project-monitor'),
                nested: collect([
                    new Permission(self::PERMISSION_VIEW_KEYS, t('View access keys', category: 'project-monitor'), t('Allows seeing and changing the access key of each project.', category: 'project-monitor')),
                    new Permission(self::PERMISSION_CREATE, t('Create projects', category: 'project-monitor')),
                    new Permission(self::PERMISSION_SAVE, t('Save projects', category: 'project-monitor'), t('Allows saving and reordering existing projects.', category: 'project-monitor')),
                    new Permission(self::PERMISSION_DELETE, t('Delete projects', category: 'project-monitor')),
                ]),
            ),
        ];
    }

    /**
     * @inheritdoc
     */
    protected function afterInstall(): void
    {
        // Get the primary site
        $site = Sites::getPrimarySite();

        // Add this site as the first project
        $this->getMonitor()->addSelf(Cms::systemName(), $site->getBaseUrl());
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
