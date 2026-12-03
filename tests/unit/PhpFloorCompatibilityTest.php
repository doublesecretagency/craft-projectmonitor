<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\tests\unit\support\Source;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

// The sandbox's autoloader doesn't include this package's autoload-dev
require_once __DIR__.'/support/Source.php';

/**
 * Guards every file Craft 4 can load against PHP newer than 8.0.2.
 *
 * DualLayerTest already rejects the newer SYNTAX by pattern (enums, readonly, never,
 * first-class callables, typed constants). This file adds two token-level checks it can't
 * make: a constant inside a trait (a compile error before PHP 8.2), and a call to a
 * function PHP 8.0 doesn't have (a fatal error at the first request which reaches it).
 *
 * Unlike DualLayerTest, it also scans the element loader, `src/elements/Project.php`,
 * which runs on Craft 4 too.
 */
class PhpFloorCompatibilityTest extends TestCase
{

    /**
     * @var string[] Functions added after PHP 8.0, by the version which added them.
     */
    private const NEWER_FUNCTIONS = [
        // PHP 8.1
        'array_is_list', 'enum_exists', 'fsync', 'fdatasync',
        // PHP 8.2
        'ini_parse_quantity', 'memory_reset_peak_usage', 'mysqli_execute_query', 'openssl_cipher_key_length',
        // PHP 8.3
        'json_validate', 'mb_str_pad', 'str_increment', 'str_decrement', 'stream_context_set_options',
        // PHP 8.4
        'array_find', 'array_find_key', 'array_any', 'array_all', 'mb_trim', 'mb_ltrim', 'mb_rtrim',
        'mb_ucfirst', 'mb_lcfirst', 'bcdivmod', 'request_parse_body', 'fpow',
    ];

    /**
     * @var string[] Every PHP file Craft 4 can load, relative to the package root.
     */
    private static array $files = [];

    public static function setUpBeforeClass(): void
    {
        // The two loaders
        static::$files = ['src/ProjectMonitor.php', 'src/elements/Project.php'];

        // Everything under the shared and classic folders
        foreach (['src/core', 'src/classic', 'src/migrations'] as $folder) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Source::root()."/{$folder}", FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ('php' === $file->getExtension()) {
                    static::$files[] = substr($file->getPathname(), strlen(Source::root()) + 1);
                }
            }
        }

        // Sorted, so failures read the same every run
        sort(static::$files);
    }

    /**
     * Every trait constant in a piece of PHP, as line numbers.
     */
    private static function traitConstants(string $php): array
    {
        // Initialize the state
        $lines = [];
        $depth = 0;
        $traitDepth = null;
        $pendingTrait = false;

        // Loop through each token
        foreach (token_get_all($php) as $token) {
            // Track the brace depth, to know when we're inside a trait body
            if ('{' === $token || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
                if ($pendingTrait) {
                    $traitDepth = $depth;
                    $pendingTrait = false;
                }
                continue;
            }
            if ('}' === $token) {
                if (null !== $traitDepth && $depth === $traitDepth) {
                    $traitDepth = null;
                }
                $depth--;
                continue;
            }
            if (!is_array($token)) {
                continue;
            }

            // The `trait` keyword opens a body at the next brace
            if (T_TRAIT === $token[0]) {
                $pendingTrait = true;
            }

            // A const at the trait's own level is a trait constant
            if (T_CONST === $token[0] && null !== $traitDepth && $depth === $traitDepth) {
                $lines[] = $token[2];
            }
        }

        // Return the lines
        return $lines;
    }

    /**
     * Every call to a function newer than PHP 8.0, as "name:line".
     */
    private static function newerCalls(string $php): array
    {
        // Initialize the state
        $calls = [];
        $tokens = array_values(array_filter(token_get_all($php), static fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));

        // Loop through each token
        foreach ($tokens as $i => $token) {
            if (!is_array($token) || !in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }

            // A global function name, called
            $name = ltrim($token[1], '\\');
            if (!in_array($name, static::NEWER_FUNCTIONS, true) || '(' !== ($tokens[$i + 1] ?? null)) {
                continue;
            }

            // Not a method, a static call, a declaration or a class
            $before = $tokens[$i - 1] ?? null;
            if (is_array($before) && in_array($before[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) {
                continue;
            }

            $calls[] = "{$name}:{$token[2]}";
        }

        // Return the calls
        return $calls;
    }

    // ========================================================================= //
    // The scan

    public function testTheScanFindsTheLoadersAndTheClassicLayer(): void
    {
        // An empty scan would let every check below pass
        $this->assertContains('src/ProjectMonitor.php', static::$files);
        $this->assertContains('src/elements/Project.php', static::$files);
        $this->assertContains('src/classic/ProjectMonitor.php', static::$files);
        $this->assertContains('src/migrations/Install.php', static::$files);
        $this->assertGreaterThanOrEqual(20, count(static::$files));
    }

    public function testTheScanLeavesOutTheNativeLayer(): void
    {
        // Craft 6 needs PHP 8.4+, so the native files may use anything
        foreach (static::$files as $path) {
            $this->assertStringStartsNotWith('src/native/', $path);
            $this->assertStringStartsNotWith('database/', $path);
            $this->assertStringStartsNotWith('routes/', $path);
        }
    }

    // ========================================================================= //
    // Constants inside a trait: a compile error before PHP 8.2

    public function testNoConstantsInsideTraits(): void
    {
        $violations = [];
        foreach (static::$files as $path) {
            foreach (static::traitConstants(Source::raw($path)) as $line) {
                $violations[] = "{$path}:{$line}";
            }
        }

        $this->assertSame([], $violations, "Constants inside a trait fatal on PHP < 8.2:\n".implode("\n", $violations));
    }

    public function testTheTraitCheckCatchesARealOne(): void
    {
        // A known positive, plus a class constant and a nested closure it must ignore
        $php = "<?php\nclass A { const X = 1; }\ntrait T {\n    const Y = 2;\n    public function f() { return function () { return 1; }; }\n}\n";

        $this->assertSame([4], static::traitConstants($php));
    }

    // ========================================================================= //
    // Functions PHP 8.0 doesn't have

    public function testNoCallsToFunctionsNewerThanPhpEight(): void
    {
        $violations = [];
        foreach (static::$files as $path) {
            foreach (static::newerCalls(Source::raw($path)) as $call) {
                $violations[] = "{$path} {$call}";
            }
        }

        $this->assertSame([], $violations, "Functions newer than PHP 8.0 fatal on Craft 4:\n".implode("\n", $violations));
    }

    public function testTheFunctionCheckCatchesARealOne(): void
    {
        // Known positives, and a method and a string of the same name it must ignore
        $php = "<?php\n\$a = array_is_list(\$x);\n\$b = \\json_validate(\$y);\n\$c = \$obj->array_find(\$z);\n\$d = 'array_any(1)';\n";

        $this->assertSame(['array_is_list:2', 'json_validate:3'], static::newerCalls($php));
    }

}
