<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\classic\Settings as ClassicSettings;
use doublesecretagency\projectmonitor\tests\unit\support\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionProperty;

/**
 * The one-package, two-layer structure: classic for Craft 4 and 5, native for Craft 6.
 *
 * Mostly source-level, since the native layer can't load without Craft 6 installed.
 * Each test guards a rule that, broken, fails on only one major and nowhere else.
 */
class DualLayerTest extends TestCase
{

    /** @var string Package root. */
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    /**
     * Every PHP file under a folder, relative to the package root.
     */
    private function phpFiles(string $folder): array
    {
        // Initialize the files
        $files = [];

        // Loop through each file
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$this->root}/{$folder}")) as $file) {
            // If it's PHP, keep it
            if ('php' === $file->getExtension()) {
                $files[] = substr($file->getPathname(), strlen($this->root) + 1);
            }
        }

        // Return them, sorted
        sort($files);
        return $files;
    }

    /**
     * Source with comments stripped, so prose can't trip a check.
     */
    private function code(string $path): string
    {
        // Initialize the code
        $code = '';

        // Keep every token except comments
        foreach (token_get_all(file_get_contents("{$this->root}/{$path}")) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= (is_array($token) ? $token[1] : $token);
        }

        // Return the code
        return $code;
    }

    // ========================================================================= //
    // The loader

    public function testTheLoaderPicksTheLayerByCraftsNativeBaseClass(): void
    {
        $source = $this->code('src/ProjectMonitor.php');

        $this->assertStringContainsString('class_exists(\CraftCms\Cms\Plugin\Plugin::class)', $source);
        $this->assertStringContainsString("require __DIR__.'/native/ProjectMonitor.php'", $source);
        $this->assertStringContainsString("require __DIR__.'/classic/ProjectMonitor.php'", $source);
    }

    public function testBothLayersDeclareTheSameClassForTheSameEntryPoint(): void
    {
        // composer.json names one class, so both files must declare it.
        $composer = json_decode(file_get_contents("{$this->root}/composer.json"), true);
        $class = $composer['extra']['class'];

        foreach (['src/classic/ProjectMonitor.php', 'src/native/ProjectMonitor.php'] as $path) {
            $source = $this->code($path);
            $this->assertStringContainsString('namespace doublesecretagency\projectmonitor;', $source, $path);
            $this->assertStringContainsString('class ProjectMonitor extends Plugin', $source, $path);
        }

        $this->assertSame('doublesecretagency\projectmonitor\ProjectMonitor', $class);
        $this->assertSame('project-monitor', $composer['extra']['handle']);
    }

    public function testBothLayerFilesStayOutOfTheClassmap(): void
    {
        // With optimize-autoloader on, Composer would see two declarations of one class.
        $composer = json_decode(file_get_contents("{$this->root}/composer.json"), true);

        $this->assertEqualsCanonicalizing(
            [
                'src/classic/ProjectMonitor.php',
                'src/native/ProjectMonitor.php',
                'src/classic/elements/Project.php',
                'src/native/Elements/Project.php',
            ],
            $composer['autoload']['exclude-from-classmap']
        );
    }

    /**
     * Both layers hand the monitor this site's own report, so a self-ping never goes over HTTP.
     */
    public function testBothLayersWireTheirOwnReportIntoTheMonitor(): void
    {
        foreach (['src/classic/ProjectMonitor.php', 'src/native/ProjectMonitor.php'] as $path) {
            $source = file_get_contents("{$this->root}/{$path}");
            // Read only getMonitor(), up to the next method
            $monitor = substr($source, strpos($source, 'function getMonitor('));
            $monitor = substr($monitor, 0, strpos($monitor, 'public function', 10));
            $this->assertStringContainsString('Health::compile()', $monitor, "{$path} must pass Health::compile() to the Monitor.");
        }
    }

    public function testTheVersionIsLeftForTagReleaseToBump(): void
    {
        $composer = json_decode(file_get_contents("{$this->root}/composer.json"), true);

        $this->assertSame('0.0.0', $composer['version']);
    }

    public function testCraftFourFiveAndSixAreAllSupported(): void
    {
        $composer = json_decode(file_get_contents("{$this->root}/composer.json"), true);

        $this->assertSame('^8.0.2', $composer['require']['php']);
        $this->assertStringContainsString('^4.0.0', $composer['require']['craftcms/cms']);
        $this->assertStringContainsString('^5.0.0', $composer['require']['craftcms/cms']);
        $this->assertStringContainsString('^6.0.0', $composer['require']['craftcms/cms']);
        $this->assertArrayNotHasKey('craftcms/yii2-adapter', $composer['require']);
    }

    // ========================================================================= //
    // No Yii on Craft 6

    public static function nativeFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [];
        foreach (['src/native', 'routes', 'database'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}")) as $file) {
                if ('php' === $file->getExtension()) {
                    $path = substr($file->getPathname(), strlen($root) + 1);
                    $files[$path] = [$path];
                }
            }
        }
        ksort($files);
        return $files;
    }

    #[DataProvider('nativeFiles')]
    public function testTheCraftSixLayerNeverTouchesYii(string $path): void
    {
        $source = $this->code($path);

        $this->assertDoesNotMatchRegularExpression('/\buse\s+(craft|yii)\\\\/', $source);
        $this->assertDoesNotMatchRegularExpression('/(?<![\w\\\\])\\\\?(craft|yii)\\\\\w/', $source);
        $this->assertStringNotContainsString('Craft::', $source);
        $this->assertStringNotContainsString('classic\\', $source);
    }

    public function testThereAreNativeFilesToCheck(): void
    {
        // Proves the data provider above isn't silently empty.
        $this->assertGreaterThanOrEqual(10, count(static::nativeFiles()));
    }

    // ========================================================================= //
    // PHP 8.0 syntax everywhere Craft 4 can load

    public static function craftFourFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $files = ['src/ProjectMonitor.php' => ['src/ProjectMonitor.php']];
        foreach (['src/core', 'src/classic', 'src/migrations'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}")) as $file) {
                if ('php' === $file->getExtension()) {
                    $path = substr($file->getPathname(), strlen($root) + 1);
                    $files[$path] = [$path];
                }
            }
        }
        ksort($files);
        return $files;
    }

    #[DataProvider('craftFourFiles')]
    public function testCraftFourFilesAvoidNewerPhpSyntax(string $path): void
    {
        $source = $this->code($path);

        // PHP 8.1+: enums, readonly, never, first-class callables, new in initializers
        $this->assertDoesNotMatchRegularExpression('/\benum\s+\w+/', $source, 'enum');
        $this->assertDoesNotMatchRegularExpression('/\breadonly\b/', $source, 'readonly');
        $this->assertDoesNotMatchRegularExpression('/\):\s*never\b/', $source, 'never');
        $this->assertDoesNotMatchRegularExpression('/\(\.\.\.\)/', $source, 'first-class callable');
        $this->assertDoesNotMatchRegularExpression('/\$\w+\s*=\s*new\s+\w+[^;]*\)\s*[,)]\s*[{:]/', $source, 'new in initializer');

        // PHP 8.3+: typed class constants
        $this->assertDoesNotMatchRegularExpression('/\bconst\s+(string|int|bool|array|float)\s+\w+\s*=/', $source, 'typed constant');

        // No Craft 6 classes outside the native layer
        $this->assertStringNotContainsString('CraftCms\Cms\\', str_replace('\CraftCms\Cms\Plugin\Plugin::class', '', $source));
    }

    public function testTheCoreNeverCallsCraft(): void
    {
        foreach ($this->phpFiles('src/core') as $path) {
            $source = $this->code($path);
            $this->assertDoesNotMatchRegularExpression('/\buse\s+(craft|yii|CraftCms|Illuminate)\\\\/', $source, $path);
            $this->assertStringNotContainsString('Craft::', $source, $path);
        }
    }

    // ========================================================================= //
    // The two layers stay in step

    public function testBothInstallMigrationsCreateTheSameColumns(): void
    {
        // Classic: 'name' => $this->string()...
        preg_match_all("/'(\w+)'\s*=>\s*\\\$this->/", $this->code('src/migrations/Install.php'), $classic);

        // Native: $table->string('name')... and $table->id()
        $native = $this->code('database/migrations/Install.php');
        preg_match_all("/\\\$table->(?!index|foreign)\w+\('(\w+)'/", $native, $nativeColumns);
        $nativeColumns = array_merge(substr_count($native, '$table->id()') ? array_fill(0, substr_count($native, '$table->id()'), 'id') : [], $nativeColumns[1]);

        $this->assertNotEmpty($classic[1]);
        $this->assertEqualsCanonicalizing($classic[1], $nativeColumns);
    }

    public function testTheElementLoaderPicksTheLayerByCraftsNativeElementClass(): void
    {
        $source = $this->code('src/elements/Project.php');

        $this->assertStringContainsString('class_exists(\CraftCms\Cms\Element\Element::class)', $source);
        $this->assertStringContainsString("require __DIR__.'/../native/Elements/Project.php'", $source);
        $this->assertStringContainsString("require __DIR__.'/../classic/elements/Project.php'", $source);
    }

    public function testBothElementsShareOneClassNameForElementsType(): void
    {
        // elements.type stores this name, so a Craft 5 to 6 upgrade must find the same one.
        foreach (['src/classic/elements/Project.php', 'src/native/Elements/Project.php'] as $path) {
            $source = $this->code($path);
            $this->assertStringContainsString('namespace doublesecretagency\projectmonitor\elements;', $source, $path);
            $this->assertMatchesRegularExpression('/class Project extends Element\b/', $source, $path);
        }
    }

    public static function sharedElementRules(): array
    {
        return [
            'shared structure' => ['Store::STRUCTURE_UID'],
            'fixed title uid' => ["Projects::LAYOUT_UIDS['title']"],
            'fixed url uid' => ["Projects::LAYOUT_UIDS['projectUrl']"],
            'fixed string uid' => ["Projects::LAYOUT_UIDS['accessKey']"],
            'url field' => ['ProjectUrlField::class'],
            'self cannot be deleted' => ['return (!$this->isSelf && static::'],
            'deleting needs delete' => ['ProjectMonitor::PERMISSION_DELETE));'],
            'viewing needs view' => ['($user, ProjectMonitor::PERMISSION_VIEW);'],
            'unsaved drafts count as new' => ['$isNew = (!$this->id || $this->getIsUnpublishedDraft() || static::'],
            'new needs create, else save' => ['($isNew ? ProjectMonitor::PERMISSION_CREATE : ProjectMonitor::PERMISSION_SAVE)'],
            'every permission needs view' => ['return ($user->can(ProjectMonitor::PERMISSION_VIEW) && $user->can($permission));'],
            'posted string needs view strings' => ["if (!static::currentUserCan(ProjectMonitor::PERMISSION_VIEW_KEYS)) {\n            unset(\$values['accessKey']);"],
            'exports need view strings' => ["if (!static::currentUserCan(ProjectMonitor::PERMISSION_VIEW_KEYS)) {\n            return [];"],
            'no drafts' => ['public function canCreateDrafts(User $user): bool'],
            'create and add another' => ["public function createAnother(): ?self\n    {\n        return new static();\n    }"],
            'edit url' => ['"project-monitor/projects/{$this->id}"'],
            'appended when new' => ['appendToRoot($this->structureId, $this)'],
            'self stores no string' => ['$this->accessKey = null;'],
        ];
    }

    #[DataProvider('sharedElementRules')]
    public function testBothElementsFollowTheSameRules(string $needle): void
    {
        $this->assertStringContainsString($needle, $this->code('src/classic/elements/Project.php'), 'classic');
        $this->assertStringContainsString($needle, $this->code('src/native/Elements/Project.php'), 'native');
    }

    /**
     * The native element class is declared as `doublesecretagency\projectmonitor\elements\Project`,
     * though its file lives in src/native/Elements/. Referencing it by the folder name makes the
     * autoloader load that file a second time, and Craft 6 dies with "Cannot redeclare class"
     * (found in the browser 2026-12-04, from AccessKeyField and MonitorController).
     */
    /**
     * The Access Key is a generated-key box with copy and regenerate buttons, not a text input
     * (Lindsey, 2026-12-04). Both layers render the same core markup.
     */
    public function testBothFieldsRenderTheSharedKeyBox(): void
    {
        $classic = Source::method($this->code('src/classic/fieldlayoutelements/AccessKeyField.php'), 'inputHtml');
        $native = Source::method($this->code('src/native/Elements/AccessKeyField.php'), 'uiNode');

        // Craft 4/5: the box, with a hidden input carrying the key, and no text input
        $this->assertStringContainsString('AccessKey::widgetHtml($key, static::labels(), Html::hiddenInput($this->attribute(), $key, [\'data-pm-key-input\' => true]))', $classic);
        $this->assertStringNotContainsString('parent::inputHtml', $classic);

        // Craft 6: Craft's own field (its input hidden by CSS) followed by the box
        $this->assertStringContainsString('Group::make(\'pm-access-key\', array_filter([$field, $box]))', $native);
        $this->assertStringContainsString('TemplateContent::make(\'pm-access-key-box\'', $native);
        $this->assertStringContainsString('#ui-accessKey craft-input', file_get_contents("{$this->root}/src/templates/_assets/access-key.css"));
    }

    public function testBothFieldsGenerateAKeyForAProjectWithoutOne(): void
    {
        $flat = static fn(string $code): string => preg_replace('/\s+/', ' ', $code);

        $this->assertStringContainsString("if ('' === \$key) { \$key = AccessKey::generate(); }", $flat(Source::method($this->code('src/classic/fieldlayoutelements/AccessKeyField.php'), 'inputHtml')));
        $this->assertStringContainsString('$element->accessKey = AccessKey::generate();', Source::method($this->code('src/native/Elements/AccessKeyField.php'), 'uiNode'));
    }

    public function testBothElementsFillInAMissingKeyOnSave(): void
    {
        $flat = static fn(string $code): string => preg_replace('/\s+/', ' ', $code);

        foreach (['src/classic/elements/Project.php', 'src/native/Elements/Project.php'] as $path) {
            $this->assertStringContainsString("if (!\$this->isSelf && '' === trim((string) \$this->accessKey)) { \$this->accessKey = AccessKey::generate(); }", $flat(Source::method($this->code($path), 'beforeSave')), $path);
        }
    }

    public function testWithoutViewAccessKeysTheBoxHasNoButtons(): void
    {
        $this->assertStringContainsString('AccessKey::widgetHtml(static::status($element), static::labels(), \'\', false, false)', Source::method($this->code('src/classic/fieldlayoutelements/AccessKeyField.php'), 'formHtml'));
    }

    public function testNoNativeFileReferencesProjectByItsFolderName(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$this->root}/src/native"));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = file_get_contents($file->getPathname());
            $this->assertStringNotContainsString('use doublesecretagency\\projectmonitor\\native\\Elements\\Project;', $code, $file->getPathname());

            // A file inside native\Elements that calls Project:: unqualified must import the real class
            if (str_contains($code, 'namespace doublesecretagency\\projectmonitor\\native\\Elements;') && preg_match('/[^\\\w]Project::/', $code)) {
                $this->assertStringContainsString('use doublesecretagency\\projectmonitor\\elements\\Project;', $code, $file->getPathname());
            }
        }
    }

    /**
     * On Craft 6, currentUser() returns the app's own user model, not Craft's User element.
     */
    public function testTheNativePermissionHelperAcceptsEitherUserClass(): void
    {
        $this->assertStringContainsString('private static function userCan(object $user, string $permission): bool', $this->code('src/native/Elements/Project.php'));
    }

    public function testTheProjectsIndexNeedsViewProjectsOnBothLayers(): void
    {
        // Exports, which include every access key, are refused separately by defineExporters().
        $this->assertStringContainsString('$this->requirePermission(ProjectMonitor::PERMISSION_VIEW);', $this->code('src/classic/controllers/ProjectsController.php'));
        $this->assertStringContainsString('abort_unless(Gate::allows(ProjectMonitor::PERMISSION_VIEW), 403);', $this->code('src/native/Http/RequirePro.php'));
    }

    public function testBothInstallMigrationsCreateTheStructure(): void
    {
        foreach (['src/migrations/Install.php', 'database/migrations/Install.php'] as $path) {
            $source = $this->code($path);
            $this->assertStringContainsString("'uid' => Store::STRUCTURE_UID", $source, $path);
            $this->assertStringContainsString("'maxLevels' => 1", $source, $path);
        }
    }

    public function testBothSettingsModelsHaveTheSameDefaults(): void
    {
        // The classic model loads without Craft booting; the native one can only be read.
        $classic = (new ReflectionClass(ClassicSettings::class))->getDefaultProperties();
        $classic = array_intersect_key($classic, array_flip(array_map(
            static fn(ReflectionProperty $p) => $p->getName(),
            (new ReflectionClass(ClassicSettings::class))->getProperties(ReflectionProperty::IS_PUBLIC)
        )));
        $classic = array_filter($classic, static fn($key) => in_array($key, ['accessKey', 'replyToProjectMonitorPings', 'pluginName'], true), ARRAY_FILTER_USE_KEY);

        $native = $this->code('src/native/Settings.php');

        $this->assertSame(['accessKey' => '$PROJECTMONITOR_ACCESSKEY', 'replyToProjectMonitorPings' => true, 'pluginName' => null], $classic);
        $this->assertStringContainsString("public ?string \$accessKey = '\$PROJECTMONITOR_ACCESSKEY';", $native);
        $this->assertStringContainsString('public bool $replyToProjectMonitorPings = true;', $native);
        $this->assertStringContainsString('public ?string $pluginName = null;', $native);
    }

    public function testBothLayersServeTheSameCpUrls(): void
    {
        $classic = $this->code('src/classic/ProjectMonitor.php');
        $native = $this->code('routes/cp.php');

        // The monitor and the project index
        foreach (['project-monitor', 'project-monitor/projects'] as $uri) {
            $this->assertStringContainsString("\$event->rules['{$uri}']", $classic, $uri);
            $this->assertStringContainsString("Route::get('{$uri}',", $native, $uri);
        }

        // Each project's editor, at the URL both elements' cpEditUrl() returns
        $this->assertStringContainsString("\$event->rules['project-monitor/projects/<elementId:\\d+>'] = 'elements/edit';", $classic);
        $this->assertStringContainsString("Route::get('project-monitor/projects/{id}', EditElementController::class)", $native);

        // Craft 6's element screens sit behind Pro
        $this->assertStringContainsString('Route::middleware(RequirePro::class)', $native);
    }

    public function testBothLayersAnswerPingsAtTheSameUrl(): void
    {
        // Classic: StatusController::actionIndex is actions/project-monitor/status
        $this->assertStringContainsString("protected array|bool|int \$allowAnonymous = ['index'];", $this->code('src/classic/controllers/StatusController.php'));
        $this->assertStringContainsString('public function actionIndex()', $this->code('src/classic/controllers/StatusController.php'));

        // Native: action routes are prefixed with actions/project-monitor/
        $this->assertStringContainsString("Route::get('status', StatusController::class);", $this->code('routes/actions.php'));
    }

    public function testOnlyTheClassicSettingsTemplateUsesFormsMacros(): void
    {
        // Craft 6 has no _includes/forms, so every shared template is plain HTML.
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$this->root}/src/templates"));
        foreach ($it as $file) {
            if ('twig' !== $file->getExtension()) {
                continue;
            }
            $path = substr($file->getPathname(), strlen($this->root) + 1);
            if (str_starts_with($path, 'src/templates/_classic/')) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/\{%-?\s*(import|from|include)\s+[\'"]_includes\/forms/', file_get_contents($file->getPathname()), $path);
        }
    }

    public function testTheClassicSettingsTemplateIsCaughtByTheFormsCheck(): void
    {
        // Proves the regex above would fire on a real import.
        $this->assertMatchesRegularExpression('/\{%-?\s*(import|from|include)\s+[\'"]_includes\/forms/', file_get_contents("{$this->root}/src/templates/_classic/settings.twig"));
    }

    public function testTheSharedScriptNeedsNoCraftFourOrFiveOnlyApis(): void
    {
        $js = file_get_contents("{$this->root}/src/templates/_assets/monitor.js");

        $this->assertStringNotContainsString('Craft.sendActionRequest', $js);
        $this->assertStringNotContainsString('Craft.getActionUrl', $js);
        $this->assertStringContainsString('window.Craft?.cp?.runQueue', $js);
    }

}
