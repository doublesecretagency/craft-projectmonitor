<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests about the suite itself.
 *
 * A suite that collects nothing reports green, which is a failure of the instrument rather
 * than of the code, and is invisible from every other test. So the checks which guard the
 * runner get their own file.
 */
class SuiteIntegrityTest extends TestCase
{

    /**
     * Package root.
     */
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * The package's composer.json, decoded.
     */
    private function composer(): array
    {
        return json_decode(file_get_contents($this->root().'/composer.json'), true);
    }

    /**
     * Strip comments and string literals, leaving only executable code.
     *
     * Without this, an assertion ABOUT a string is indistinguishable from code which uses it.
     */
    private function codeOnly(string $source): string
    {
        // Initialize the code
        $keep = '';

        // Keep every token except comments and strings
        foreach (token_get_all($source) as $token) {
            if (is_string($token)) {
                $keep .= $token;
                continue;
            }
            if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                continue;
            }
            $keep .= $token[1];
        }

        // Return the code
        return $keep;
    }

    // ========================================================================= //
    // Configuration

    public function testConfigBootstrapsTheSandboxAutoloader(): void
    {
        // The plugin is symlinked into the sandbox's vendor folder, so only the sandbox
        // autoloader can resolve both Craft and the plugin
        $this->assertStringContainsString('bootstrap="/var/www/html/vendor/autoload.php"', file_get_contents($this->root().'/phpunit.xml'));
    }

    public function testConfigDeclaresTheUnitSuite(): void
    {
        $config = file_get_contents($this->root().'/phpunit.xml');

        $this->assertStringContainsString('<testsuite name="unit">', $config);
        $this->assertStringContainsString('<directory>tests/unit</directory>', $config);
    }

    /**
     * The suite excludes nothing, and should stay that way.
     *
     * An exclusion is how a folder of unrunnable tests survives: the files keep their
     * `Test.php` names, the runner is told to look away, and nobody notices they're dead.
     */
    public function testTheSuiteExcludesNothing(): void
    {
        $this->assertStringNotContainsString('<exclude>', file_get_contents($this->root().'/phpunit.xml'));
    }

    public function testTheTestsFolderHoldsOnlyTheUnitSuite(): void
    {
        $this->assertSame(['unit'], array_values(array_diff(scandir($this->root().'/tests'), ['.', '..', '.DS_Store'])));
    }

    public function testTheUnitFolderHoldsOnlyTestsTheReadmeAndSupport(): void
    {
        $entries = array_values(array_diff(scandir(__DIR__), ['.', '..', '.DS_Store']));
        $unexpected = array_filter($entries, static fn(string $e) => !in_array($e, ['README.md', 'support'], true) && !str_ends_with($e, 'Test.php'));

        $this->assertSame([], array_values($unexpected));
    }

    public function testTheSupportFolderHoldsOnlyTheKnownHelpers(): void
    {
        // Helpers are require_once'd by name, since the sandbox autoloader lacks autoload-dev
        $this->assertSame(['MemoryStore.php', 'Source.php'], array_values(array_diff(scandir(__DIR__.'/support'), ['.', '..', '.DS_Store'])));
    }

    // ========================================================================= //
    // Composer wiring

    public function testPhpunitIsTheOnlyTestFramework(): void
    {
        $dev = array_keys($this->composer()['require-dev'] ?? []);

        $this->assertSame(['phpunit/phpunit'], $dev);
        $this->assertSame('^10.0', $this->composer()['require-dev']['phpunit/phpunit']);
    }

    public function testComposerAutoloadsTheTestNamespace(): void
    {
        $this->assertSame('tests/', $this->composer()['autoload-dev']['psr-4']['doublesecretagency\\projectmonitor\\tests\\']);
    }

    public function testComposerExposesATestScript(): void
    {
        $this->assertSame('phpunit', $this->composer()['scripts']['test']);
    }

    public function testThePhpunitCacheIsIgnored(): void
    {
        $this->assertStringContainsString('.phpunit.cache', file_get_contents($this->root().'/.gitignore'));
    }

    // ========================================================================= //
    // The suite collects what it should

    public static function expectedTestFiles(): array
    {
        $files = [
            'AccessKeyRenameTest.php',
            'AccessKeyTest.php',
            'ControllersTest.php',
            'DualLayerTest.php',
            'FieldLayoutTest.php',
            'InstallMigrationTest.php',
            'MonitorTest.php',
            'PhpFloorCompatibilityTest.php',
            'PingsTest.php',
            'PluginRegistrationTest.php',
            'ProjectElementTest.php',
            'ProjectsTest.php',
            'ReleasesTest.php',
            'ReplyTest.php',
            'SettingsModelTest.php',
            'SuiteIntegrityTest.php',
            'TranslationCategoryTest.php',
            'UpdateCheckTest.php',
        ];
        return array_combine($files, array_map(static fn(string $f) => [$f], $files));
    }

    #[DataProvider('expectedTestFiles')]
    public function testExpectedTestFileExists(string $file): void
    {
        // Compared with the folder listing too, since macOS resolves a wrong-case name
        $this->assertFileExists(__DIR__."/{$file}");
        $this->assertContains($file, scandir(__DIR__));
    }

    /**
     * The list above must name every file on disk.
     *
     * Otherwise a new test file escapes the per-file checks below, and a count wouldn't
     * catch one file swapped for another.
     */
    public function testTheExpectedListNamesEveryTestFileOnDisk(): void
    {
        $onDisk = array_map('basename', glob(__DIR__.'/*Test.php'));
        $listed = array_keys(static::expectedTestFiles());

        sort($onDisk);
        sort($listed);

        $this->assertSame($listed, $onDisk);
    }

    #[DataProvider('expectedTestFiles')]
    public function testEveryTestFileUsesTheSuiteNamespace(string $file): void
    {
        $this->assertStringContainsString('namespace doublesecretagency\projectmonitor\tests\unit;', file_get_contents(__DIR__."/{$file}"));
    }

    #[DataProvider('expectedTestFiles')]
    public function testEveryTestFileExtendsTheRealTestCase(string $file): void
    {
        // Through reflection, rather than searching for a parent name this file would match
        $class = __NAMESPACE__.'\\'.basename($file, '.php');

        $this->assertTrue(class_exists($class), "Could not load {$class}.");
        $this->assertSame(TestCase::class, get_parent_class($class));
    }

    #[DataProvider('expectedTestFiles')]
    public function testEveryTestFileCarriesTheHeaderDocblock(string $file): void
    {
        $this->assertStringStartsWith("<?php\n/**\n * Project Monitor plugin for Craft CMS\n", file_get_contents(__DIR__."/{$file}"));
    }

    // ========================================================================= //
    // The suite does not bootstrap Craft

    /**
     * The whole reason this suite runs in a fraction of a second.
     *
     * Booting Craft would make it slower, order-dependent, and reliant on a database. Code
     * only, with comments and strings stripped, since several tests quote `Craft::$app` while
     * asserting what a SOURCE file contains.
     */
    #[DataProvider('expectedTestFiles')]
    public function testNoTestFileBootstrapsCraft(string $file): void
    {
        $code = $this->codeOnly(file_get_contents(__DIR__."/{$file}"));

        foreach (['Craft::$app', 'CRAFT_BASE_PATH', 'bootstrap/console.php', 'bootstrap/web.php'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $code, "{$file} uses `{$forbidden}`.");
        }
    }

    public function testTheCodeStripperRemovesStringsAndComments(): void
    {
        // A known positive and a known negative, so it can't pass by returning everything or nothing
        $stripped = $this->codeOnly("<?php\n// Craft::\$app in a comment\n\$a = 'Craft::\$app in a string';\n\$b = SomeClass::method();\n");

        $this->assertStringNotContainsString('Craft::$app', $stripped);
        $this->assertStringContainsString('SomeClass::method', $stripped);
    }

    public function testCraftIsNotBootedDuringTheSuite(): void
    {
        // A positive check on the running process, rather than on the source
        $this->assertFalse(class_exists('Craft', false), 'Something in the suite loaded Craft.');
    }

    // ========================================================================= //
    // Documented limits

    public function testTheSuiteCarriesAReadme(): void
    {
        // It records the three categories, the no-Craft line, and what the suite can't see
        $readme = file_get_contents(__DIR__.'/README.md');

        foreach (['Pure unit', 'Reflection and shape', 'Source-level', 'does not catch', 'mutations'] as $section) {
            $this->assertStringContainsString($section, $readme, "The README no longer covers `{$section}`.");
        }
    }

}
