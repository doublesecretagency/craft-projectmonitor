<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use craft\base\Plugin;
use doublesecretagency\projectmonitor\ProjectMonitor;
use doublesecretagency\projectmonitor\tests\unit\support\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

// The sandbox's autoloader doesn't include this package's autoload-dev
require_once __DIR__.'/support/Source.php';

/**
 * Both plugin classes, and everything they register.
 *
 * On Craft 5 the loader hands back the classic class, so it's checked through reflection.
 * The native class can only be read. Editions, permissions and the CP section decide what
 * a Lite site shows, so a drift between the layers changes what a customer gets.
 */
class PluginRegistrationTest extends TestCase
{

    /** @var string Classic plugin, comments stripped. */
    private string $classic;

    /** @var string Native plugin, comments stripped. */
    private string $native;

    protected function setUp(): void
    {
        $this->classic = Source::code('src/classic/ProjectMonitor.php');
        $this->native = Source::code('src/native/ProjectMonitor.php');
    }

    // ========================================================================= //
    // The classic class, through the loader

    public function testTheLoaderHandsCraftFiveTheClassicClass(): void
    {
        $file = (new ReflectionClass(ProjectMonitor::class))->getFileName();

        $this->assertStringEndsWith('/src/classic/ProjectMonitor.php', $file);
    }

    public function testTheClassicClassExtendsCraftsPlugin(): void
    {
        $this->assertTrue(is_subclass_of(ProjectMonitor::class, Plugin::class));
    }

    public function testThereAreExactlyTwoEditionsLiteFirst(): void
    {
        // The first edition is the free one, which Craft installs by default
        $this->assertSame(['lite', 'pro'], ProjectMonitor::editions());
        $this->assertSame('lite', ProjectMonitor::EDITION_LITE);
        $this->assertSame('pro', ProjectMonitor::EDITION_PRO);
    }

    public function testThePermissionHandlesArePrefixedWithThePluginHandle(): void
    {
        $this->assertSame('project-monitor-viewProjects', ProjectMonitor::PERMISSION_VIEW);
        $this->assertSame('project-monitor-viewAccessKeys', ProjectMonitor::PERMISSION_VIEW_KEYS);
        $this->assertSame('project-monitor-createProjects', ProjectMonitor::PERMISSION_CREATE);
        $this->assertSame('project-monitor-saveProjects', ProjectMonitor::PERMISSION_SAVE);
        $this->assertSame('project-monitor-deleteProjects', ProjectMonitor::PERMISSION_DELETE);
    }

    public function testTheClassicDefaults(): void
    {
        $defaults = (new ReflectionClass(ProjectMonitor::class))->getDefaultProperties();

        // Bumping the schema version without a migration desyncs installs
        $this->assertSame('1.0.1', $defaults['schemaVersion']);
        $this->assertTrue($defaults['hasCpSettings']);
    }

    // ========================================================================= //
    // Both layers agree

    public static function sharedDeclarations(): array
    {
        return [
            'lite edition' => ["EDITION_LITE = 'lite';"],
            'pro edition' => ["EDITION_PRO = 'pro';"],
            'view permission' => ["PERMISSION_VIEW = 'project-monitor-viewProjects';"],
            'view strings permission' => ["PERMISSION_VIEW_KEYS = 'project-monitor-viewAccessKeys';"],
            'create permission' => ["PERMISSION_CREATE = 'project-monitor-createProjects';"],
            'save permission' => ["PERMISSION_SAVE = 'project-monitor-saveProjects';"],
            'delete permission' => ["PERMISSION_DELETE = 'project-monitor-deleteProjects';"],
            'schema version' => ["public string \$schemaVersion = '1.0.1';"],
            'settings page' => ['public bool $hasCpSettings = true;'],
            'editions list' => ["return [\n            self::EDITION_LITE,\n            self::EDITION_PRO,\n        ];"],
            'pro check' => ['return $this->is(self::EDITION_PRO);'],
            'cp section only on pro' => ['$this->hasCpSection = $this->isPro();'],
        ];
    }

    #[DataProvider('sharedDeclarations')]
    public function testBothLayersDeclare(string $needle): void
    {
        $this->assertStringContainsString($needle, $this->classic, 'classic');
        $this->assertStringContainsString($needle, $this->native, 'native');
    }

    public function testBothLayersHaveTheSameNameFallback(): void
    {
        // A blank `pluginName` falls back to the translated default on both
        $this->assertStringContainsString("return ('' !== \$name ? \$name : Craft::t('project-monitor', 'Project Monitor'));", $this->classic);
        $this->assertStringContainsString("return ('' !== \$name ? \$name : t('Project Monitor', category: 'project-monitor'));", $this->native);
    }

    public function testBothLayersParseTheAccessKeyThroughTheSharedResolver(): void
    {
        // The env var is parsed, then the shared rules decide whether it's usable
        $this->assertStringContainsString('return AccessKey::resolve($raw, App::parseEnv($raw));', $this->classic);
        $this->assertStringContainsString('return AccessKey::resolve($raw, Env::parse($raw));', $this->native);
    }

    // ========================================================================= //
    // Element type

    public function testTheClassicLayerRegistersTheElementTypeBeforeTheConsoleBail(): void
    {
        // Console requests (installs, project config applies) need the element type too
        $init = Source::method($this->classic, 'init');

        $register = strpos($init, '$event->types[] = Project::class;');
        $bail = strpos($init, 'getIsConsoleRequest()');

        $this->assertNotFalse($register);
        $this->assertNotFalse($bail);
        $this->assertLessThan($bail, $register);
        $this->assertStringContainsString('Elements::EVENT_REGISTER_ELEMENT_TYPES', $init);
    }

    public function testTheClassicLayerRegistersTheElementTypeInEveryEdition(): void
    {
        // Lite still owns this site's project, so its elements must stay resolvable
        $init = Source::method($this->classic, 'init');

        $register = strpos($init, '$event->types[] = Project::class;');
        $proBail = strpos($init, 'if (!$this->isPro())');

        $this->assertNotFalse($register);
        $this->assertNotFalse($proBail);
        $this->assertLessThan($proBail, $register);
    }

    public function testTheNativeLayerRegistersTheElementType(): void
    {
        $this->assertMatchesRegularExpression('/protected array \$elementTypes = \[\s*Project::class,\s*\];/', $this->native);
        $this->assertStringContainsString('use doublesecretagency\projectmonitor\elements\Project;', $this->native);
    }

    // ========================================================================= //
    // Permissions

    public function testTheClassicPermissionIsRegisteredOnlyOnPro(): void
    {
        $init = Source::method($this->classic, 'init');

        $proBail = strpos($init, 'if (!$this->isPro())');
        $permissions = strpos($init, 'UserPermissions::EVENT_REGISTER_PERMISSIONS');

        $this->assertNotFalse($proBail);
        $this->assertNotFalse($permissions);
        $this->assertLessThan($permissions, $proBail);

        // View projects holds the other four, like Craft's own entry permissions
        $view = substr($init, strpos($init, 'self::PERMISSION_VIEW => ['));
        $this->assertStringContainsString("'label' => Craft::t('project-monitor', 'View projects'),", $view);
        $nested = substr($view, strpos($view, "'nested' => ["));
        foreach (['PERMISSION_VIEW_KEYS', 'PERMISSION_CREATE', 'PERMISSION_SAVE', 'PERMISSION_DELETE'] as $child) {
            $this->assertStringContainsString("self::{$child} => [", $nested, $child);
        }
    }

    public function testTheNativePermissionIsRegisteredOnlyOnPro(): void
    {
        $permissions = Source::method($this->native, 'getPermissions');

        $this->assertMatchesRegularExpression('/if \(!\$this->isPro\(\)\) \{\s*return \[\];\s*\}/', $permissions);
        $this->assertStringContainsString("self::PERMISSION_VIEW,\n                t('View projects', category: 'project-monitor'),", $permissions);

        // View projects holds the other four, like Craft's own entry permissions
        $nested = substr($permissions, strpos($permissions, 'nested: collect(['));
        foreach (['PERMISSION_VIEW_KEYS', 'PERMISSION_CREATE', 'PERMISSION_SAVE', 'PERMISSION_DELETE'] as $child) {
            $this->assertStringContainsString("new Permission(self::{$child},", $nested, $child);
        }
    }

    public function testTheClassicPermissionsAreHeadedWithTheChosenName(): void
    {
        // Craft 6 groups them under the plugin's name on its own
        $this->assertStringContainsString("'heading' => \$this->getDisplayName(),", Source::method($this->classic, 'init'));
    }

    // ========================================================================= //
    // CP section and routes

    public function testTheClassicCpRoutesAreRegisteredBeforeTheProBail(): void
    {
        // Lite gets a 403 from the controllers rather than a bare template
        $init = Source::method($this->classic, 'init');

        $routes = strpos($init, 'UrlManager::EVENT_REGISTER_CP_URL_RULES');
        $proBail = strpos($init, 'if (!$this->isPro())');

        $this->assertNotFalse($routes);
        $this->assertNotFalse($proBail);
        $this->assertLessThan($proBail, $routes);
    }

    public function testTheClassicControllersAreLoadedFromTheClassicLayer(): void
    {
        $this->assertStringContainsString("\$this->controllerNamespace = 'doublesecretagency\\\\projectmonitor\\\\classic\\\\controllers';", $this->classic);
    }

    public function testBothNavItemsUseTheChosenName(): void
    {
        $this->assertStringContainsString("\$item['label'] = \$this->getDisplayName();", Source::method($this->classic, 'getCpNavItem'));
        $this->assertStringContainsString('->label($this->getDisplayName())', Source::method($this->native, 'getCpNavItem'));
    }

    public function testTheNativeNavItemIsHiddenOnLite(): void
    {
        $nav = Source::method($this->native, 'getCpNavItem');

        $this->assertMatchesRegularExpression('/if \(!\$this->isPro\(\)\) \{\s*return null;\s*\}/', $nav);
        $this->assertStringContainsString('->href($this->handle)', $nav);
    }

    public function testTheNativeBasePathIsTheSourceFolder(): void
    {
        // Templates resolve to src/templates, so the native class must point one folder up
        $this->assertStringContainsString('return dirname(__DIR__);', Source::method($this->native, 'getBasePath'));
    }

    public function testTheNativeLayerPublishesTheAccessKeyScriptAndStyles(): void
    {
        $this->assertStringContainsString("__DIR__.'/../templates/_assets/access-key.js' => 'access-key.js',", $this->native);
        $this->assertStringContainsString("__DIR__.'/../templates/_assets/access-key.css' => 'access-key.css',", $this->native);
        $this->assertFileExists(Source::root().'/src/templates/_assets/access-key.js');
        $this->assertFileExists(Source::root().'/src/templates/_assets/access-key.css');
    }

    // ========================================================================= //
    // Install

    public function testBothLayersAddThisSiteAsTheFirstProject(): void
    {
        $classic = Source::method($this->classic, 'afterInstall');
        $native = Source::method($this->native, 'afterInstall');

        $this->assertStringContainsString('$this->getMonitor()->addSelf(Craft::$app->getSystemName(), $site->getBaseUrl());', $classic);
        $this->assertStringContainsString('getPrimarySite()', $classic);
        $this->assertStringContainsString('$this->getMonitor()->addSelf(Cms::systemName(), $site->getBaseUrl());', $native);
        $this->assertStringContainsString('Sites::getPrimarySite()', $native);
    }

    public function testBothLayersBuildTheMonitorWithTheirOwnStoreAndJob(): void
    {
        $classic = Source::method($this->classic, 'getMonitor');
        $native = Source::method($this->native, 'getMonitor');

        $this->assertStringContainsString('new DbStore()', $classic);
        $this->assertStringContainsString('Queue::push(new PingProject([\'pingId\' => $pingId]), 10);', $classic);
        $this->assertStringContainsString('use doublesecretagency\projectmonitor\classic\DbStore;', $this->classic);

        $this->assertStringContainsString('new DbStore()', $native);
        $this->assertStringContainsString('PingProject::dispatch($pingId);', $native);
        $this->assertStringContainsString('use doublesecretagency\projectmonitor\native\DbStore;', $this->native);
    }

}
