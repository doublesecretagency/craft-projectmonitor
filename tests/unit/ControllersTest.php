<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use craft\web\Controller;
use doublesecretagency\projectmonitor\classic\controllers\MonitorController;
use doublesecretagency\projectmonitor\classic\controllers\ProjectsController;
use doublesecretagency\projectmonitor\classic\controllers\StatusController;
use doublesecretagency\projectmonitor\tests\unit\support\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

// The sandbox's autoloader doesn't include this package's autoload-dev
require_once __DIR__.'/support/Source.php';

/**
 * Who may call what: the controllers and routes of both layers.
 *
 * The status endpoint answers anyone (the access key is its lock). Everything else
 * needs Pro and access to the plugin, and anything that changes state needs a POST. A
 * check dropped from one layer leaves that layer open while the other still looks right.
 *
 * DualLayerTest already holds the CP URLs, the status URL and the Manage projects check on
 * the project index. This file covers the rest of each controller.
 */
class ControllersTest extends TestCase
{

    /** @var string Classic monitor controller, comments stripped. */
    private string $classicMonitor;

    /** @var string Native monitor controller, comments stripped. */
    private string $nativeMonitor;

    /** @var string Native CP routes, comments stripped. */
    private string $cpRoutes;

    protected function setUp(): void
    {
        $this->classicMonitor = Source::code('src/classic/controllers/MonitorController.php');
        $this->nativeMonitor = Source::code('src/native/Http/MonitorController.php');
        $this->cpRoutes = Source::code('routes/cp.php');
    }

    /**
     * Every `actionX` method a classic controller declares itself, as action IDs.
     */
    private function actions(string $class): array
    {
        // Initialize the actions
        $actions = [];

        // Loop through each public method declared on the controller
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($class === $method->getDeclaringClass()->getName() && preg_match('/^action([A-Z]\w*)$/', $method->getName(), $match)) {
                // Convert PingAll to ping-all
                $actions[] = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $match[1]));
            }
        }

        // Return them, sorted
        sort($actions);
        return $actions;
    }

    // ========================================================================= //
    // Classic controllers

    public static function classicControllers(): array
    {
        return [
            'monitor' => [MonitorController::class],
            'projects' => [ProjectsController::class],
            'status' => [StatusController::class],
        ];
    }

    #[DataProvider('classicControllers')]
    public function testEachClassicControllerIsACraftWebController(string $class): void
    {
        $this->assertTrue(is_subclass_of($class, Controller::class));
    }

    public function testTheClassicControllersHaveExactlyTheKnownActions(): void
    {
        // A new action has to be added here, which is the moment to decide its checks
        $this->assertSame(['index', 'ping', 'ping-all', 'status'], $this->actions(MonitorController::class));
        $this->assertSame(['index'], $this->actions(ProjectsController::class));
        $this->assertSame(['index'], $this->actions(StatusController::class));
    }

    public function testOnlyTheStatusEndpointIsAnonymous(): void
    {
        $this->assertSame(['index'], (new ReflectionClass(StatusController::class))->getDefaultProperties()['allowAnonymous']);

        foreach ([MonitorController::class, ProjectsController::class] as $class) {
            $this->assertStringNotContainsString('allowAnonymous', file_get_contents((new ReflectionClass($class))->getFileName()), $class);
        }
    }

    public function testTheStatusEndpointSkipsCsrf(): void
    {
        // Pings come from another server, which has no CSRF token
        $this->assertFalse((new ReflectionClass(StatusController::class))->getDefaultProperties()['enableCsrfValidation']);
    }

    public static function proControllers(): array
    {
        return [
            'monitor' => ['src/classic/controllers/MonitorController.php'],
            'projects' => ['src/classic/controllers/ProjectsController.php'],
        ];
    }

    #[DataProvider('proControllers')]
    public function testEveryClassicCpControllerNeedsProAndPluginAccessFirst(string $path): void
    {
        $before = Source::method(Source::code($path), 'beforeAction');

        $this->assertMatchesRegularExpression("/if \(!ProjectMonitor::getInstance\(\)->isPro\(\)\) \{\s*throw new ForbiddenHttpException\('Project Monitor Pro is required\.'\);\s*\}/", $before);
        $this->assertStringContainsString("\$this->requirePermission('accessPlugin-project-monitor');", $before);

        // Checked before the parent runs the action
        $parent = strpos($before, 'return parent::beforeAction($action);');
        $this->assertNotFalse($parent);
        $this->assertLessThan($parent, strpos($before, "requirePermission('accessPlugin-project-monitor')"));
    }

    public static function classicJsonActions(): array
    {
        return [
            'ping' => ['actionPing'],
            'ping all' => ['actionPingAll'],
            'status' => ['actionStatus'],
        ];
    }

    #[DataProvider('classicJsonActions')]
    public function testEachClassicMonitorCallIsPostAndJsonOnly(string $action): void
    {
        $body = Source::method($this->classicMonitor, $action);

        $this->assertStringContainsString('$this->requirePostRequest();', $body);
        $this->assertStringContainsString('$this->requireAcceptsJson();', $body);
        $this->assertStringContainsString('return $this->asJson(', $body);
    }

    public function testTheClassicStatusEndpointIsNeverCached(): void
    {
        $status = Source::method(Source::code('src/classic/controllers/StatusController.php'), 'actionIndex');

        $this->assertStringContainsString("\$response->getHeaders()->set('Cache-Control', 'no-store');", $status);
        $this->assertStringContainsString('$this->request->getHeaders()->get(Pings::HEADER)', $status);
        $this->assertStringContainsString('$response->setStatusCode($refusal[\'status\']);', $status);
    }

    // ========================================================================= //
    // Native controllers and routes

    public static function nativeRoutes(): array
    {
        return [
            'monitor screen' => ["Route::get('project-monitor', [MonitorController::class, 'index']);"],
            'ping' => ["Route::post('project-monitor/ping', [MonitorController::class, 'ping']);"],
            'ping all' => ["Route::post('project-monitor/ping-all', [MonitorController::class, 'pingAll']);"],
            'status' => ["Route::post('project-monitor/status', [MonitorController::class, 'status']);"],
        ];
    }

    #[DataProvider('nativeRoutes')]
    public function testEachNativeMonitorRoute(string $route): void
    {
        $this->assertStringContainsString($route, $this->cpRoutes);
    }

    public function testTheNativeMonitorRoutesAreTheOnlyOnesOutsideRequirePro(): void
    {
        // Anything else outside the group would skip the Pro and Manage projects checks
        $outside = preg_replace('/Route::middleware\(RequirePro::class\)->group\(function \(\) \{.*?\n\}\);/s', '', $this->cpRoutes);

        preg_match_all('/Route::(get|post|put|patch|delete|any)\(/', $outside, $matches);
        $this->assertCount(4, $matches[0]);

        preg_match_all('/Route::(get|post|put|patch|delete|any)\(/', $this->cpRoutes, $all);
        $this->assertCount(7, $all[0]);
    }

    public static function nativeActions(): array
    {
        return [
            'index' => ['index'],
            'ping' => ['ping'],
            'pingAll' => ['pingAll'],
            'status' => ['status'],
        ];
    }

    #[DataProvider('nativeActions')]
    public function testEachNativeMonitorActionChecksAccessThroughPlugin(string $action): void
    {
        // plugin() is where Pro and plugin access are checked
        $this->assertStringContainsString('$this->plugin()', Source::method($this->nativeMonitor, $action));
    }

    public function testTheNativeAccessCheckNeedsProAndPluginAccess(): void
    {
        $plugin = Source::method($this->nativeMonitor, 'plugin');

        $this->assertStringContainsString("abort_unless(\$plugin->isPro(), 403, 'Project Monitor Pro is required.');", $plugin);
        $this->assertStringContainsString("abort_unless(Gate::allows('accessPlugin-project-monitor'), 403);", $plugin);
    }

    public function testRequireProAlsoNeedsProAndPluginAccess(): void
    {
        $handle = Source::method(Source::code('src/native/Http/RequirePro.php'), 'handle');

        $this->assertStringContainsString("abort_unless(ProjectMonitor::getInstance()->isPro(), 403, 'Project Monitor Pro is required.');", $handle);
        $this->assertStringContainsString("abort_unless(Gate::allows('accessPlugin-project-monitor'), 403);", $handle);
        $this->assertStringContainsString('return $next($request);', $handle);
    }

    public function testTheNativeStatusEndpointIsNeverCached(): void
    {
        $status = Source::method(Source::code('src/native/Http/StatusController.php'), '__invoke');

        $this->assertStringContainsString("['Cache-Control' => 'no-store']", $status);
        $this->assertStringContainsString('$request->header(Pings::HEADER)', $status);
        $this->assertStringContainsString("(\$refusal['status'] ?? 200)", $status);
    }

    // ========================================================================= //
    // Both layers agree

    public function testBothStatusEndpointsAskTheSharedReplyRules(): void
    {
        foreach (['src/classic/controllers/StatusController.php', 'src/native/Http/StatusController.php'] as $path) {
            $code = Source::code($path);

            $this->assertStringContainsString('Reply::check(', $code, $path);
            $this->assertStringContainsString('$plugin->getSettings()->replyToProjectMonitorPings,', $code, $path);
            $this->assertStringContainsString('$plugin->getOwnAccessKey(),', $code, $path);
            $this->assertStringContainsString("['error' => \$refusal['error']] : Health::compile()", $code, $path);
        }
    }

    public function testBothMonitorScreensGetTheSameVariables(): void
    {
        $pattern = "/'(\w+)'\s*=>/";

        preg_match_all($pattern, Source::method($this->classicMonitor, 'actionIndex'), $classic);
        preg_match_all($pattern, Source::method($this->nativeMonitor, 'index'), $native);

        $this->assertSame(['pluginName', 'rows', 'urls', 'canCreate', 'projectsUrl'], $classic[1]);
        $this->assertSame($classic[1], $native[1]);
    }

    /**
     * Skipping and ordering (self report last) live in Monitor::queuePings(), tested in MonitorTest.
     */
    public function testBothPingAllCallsGoThroughQueuePings(): void
    {
        $this->assertStringContainsString('$monitor->queuePings($projects)', Source::method($this->classicMonitor, 'actionPingAll'));
        $this->assertStringContainsString('$monitor->queuePings($monitor->getStore()->projects(true))', Source::method($this->nativeMonitor, 'pingAll'));
        $this->assertStringNotContainsString('->queuePing(', Source::method($this->classicMonitor, 'actionPingAll'));
        $this->assertStringNotContainsString('->queuePing(', Source::method($this->nativeMonitor, 'pingAll'));
    }

    /**
     * Project names on the monitor are plain text (2026-12-04), so neither layer builds edit links.
     */
    public function testMonitorNamesArePlainText(): void
    {
        $this->assertStringContainsString('->rows($projects);', Source::method($this->classicMonitor, '_rows'));
        $this->assertStringContainsString('->rows($projects);', Source::method($this->nativeMonitor, 'rows'));
        $this->assertStringContainsString('<div class="pm-name">{{ project.name }}</div>', Source::code('src/templates/_project.twig'));
    }

    public function testTheClassicMonitorUrlsPointAtRealActions(): void
    {
        preg_match_all("/UrlHelper::actionUrl\('project-monitor\/monitor\/([\w-]+)'\)/", Source::method(Source::code('src/classic/ProjectMonitor.php'), 'getMonitorUrls'), $urls);

        $this->assertSame(['ping', 'ping-all', 'status'], $urls[1]);
        $this->assertSame([], array_diff($urls[1], $this->actions(MonitorController::class)));
    }

    public function testTheNativeMonitorUrlsPointAtRealRoutes(): void
    {
        preg_match_all("/cp_url\('(project-monitor\/[\w-]+)'\)/", Source::method(Source::code('src/native/ProjectMonitor.php'), 'getMonitorUrls'), $urls);

        $this->assertSame(['project-monitor/ping', 'project-monitor/ping-all', 'project-monitor/status'], $urls[1]);
        foreach ($urls[1] as $uri) {
            $this->assertStringContainsString("Route::post('{$uri}',", $this->cpRoutes, $uri);
        }
    }

    public function testBothLayersGiveTheMonitorScreenTheSameUrlKeys(): void
    {
        $pattern = "/'(\w+)'\s*=>/";

        preg_match_all($pattern, Source::method(Source::code('src/classic/ProjectMonitor.php'), 'getMonitorUrls'), $classic);
        preg_match_all($pattern, Source::method(Source::code('src/native/ProjectMonitor.php'), 'getMonitorUrls'), $native);

        // Craft 6 adds runQueue, since Craft.cp doesn't exist on its bridged screens
        $this->assertSame(['ping', 'pingAll', 'status'], $classic[1]);
        $this->assertSame(['ping', 'pingAll', 'status', 'runQueue'], $native[1]);
    }

}
