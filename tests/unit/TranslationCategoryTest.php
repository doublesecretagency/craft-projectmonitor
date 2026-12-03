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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

// The sandbox's autoloader doesn't include this package's autoload-dev
require_once __DIR__.'/support/Source.php';

/**
 * Every translated string names the plugin's category.
 *
 * There are no translation files yet, so nothing here checks wording or coverage. It only
 * makes sure that when `src/translations/` arrives, every string is already looking in it.
 * A string with no category falls back to Craft's `site` category on Craft 4 and 5, and
 * no plugin translation file would ever reach it.
 *
 * Craft's own strings deliberately use the `app` category, and are listed by message.
 */
class TranslationCategoryTest extends TestCase
{

    /**
     * @var string[] Messages deliberately left in Craft's `app` category, which Craft translates.
     */
    private const APP_MESSAGES = [
        'Title',
        'This is being overridden by the `{setting}` config setting.',
    ];

    /**
     * Every file of one extension under some folders, relative to the package root.
     */
    private static function files(array $folders, string $extension): array
    {
        // Initialize the files
        $files = [];

        // Loop through each folder
        foreach ($folders as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Source::root()."/{$folder}")) as $file) {
                if ($extension === $file->getExtension()) {
                    $path = substr($file->getPathname(), strlen(Source::root()) + 1);
                    $files[$path] = [$path];
                }
            }
        }

        // Return them, sorted
        ksort($files);
        return $files;
    }

    public static function phpFiles(): array
    {
        return static::files(['src', 'routes', 'database'], 'php');
    }

    public static function twigFiles(): array
    {
        return static::files(['src/templates'], 'twig');
    }

    /**
     * Every translation call in some PHP, as [category, message, line].
     *
     * Finds `Craft::t(category, message, ...)` and Craft 6's `t(message, params, category)`,
     * with the category named or third. Craft 6's t() defaults to `app`, verified against
     * 6.0.0-beta.2's `src/helpers.php`.
     */
    private static function phpCalls(string $php): array
    {
        // Get the tokens, minus whitespace and comments
        $tokens = array_values(array_filter(token_get_all($php), static fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));

        // Initialize the calls
        $calls = [];

        // Loop through each token
        foreach ($tokens as $i => $token) {
            // Only `t` followed by an opening paren
            if (!is_array($token) || T_STRING !== $token[0] || 't' !== $token[1] || '(' !== ($tokens[$i + 1] ?? null)) {
                continue;
            }

            // Craft::t() or a plain t(), but never some other method or a declaration
            $before = $tokens[$i - 1] ?? null;
            $isCraft = (is_array($before) && T_DOUBLE_COLON === $before[0] && in_array(ltrim($tokens[$i - 2][1] ?? '', '\\'), ['Craft'], true));
            if (!$isCraft && is_array($before) && in_array($before[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                continue;
            }

            // Split the top-level arguments
            $args = [''];
            $names = [null];
            $depth = 0;
            for ($j = $i + 2, $count = count($tokens); $j < $count; $j++) {
                $text = (is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j]);
                if (in_array($text, ['(', '[', '{'], true)) {
                    $depth++;
                } elseif (in_array($text, [')', ']', '}'], true)) {
                    if (0 === $depth--) {
                        break;
                    }
                } elseif (',' === $text && 0 === $depth) {
                    $args[] = '';
                    $names[] = null;
                    continue;
                } elseif (0 === $depth && ':' === ($tokens[$j + 1] ?? null) && is_array($tokens[$j]) && T_STRING === $tokens[$j][0] && '' === $args[count($args) - 1]) {
                    // A named argument
                    $names[count($names) - 1] = $text;
                    $j++;
                    continue;
                }
                $args[count($args) - 1] .= $text;
            }

            // Find the category and the message
            $named = array_combine(array_map(static fn($n, $k) => ($n ?? $k), $names, array_keys($names)), $args);
            if ($isCraft) {
                $category = ($named[0] ?? null);
                $message = ($named[1] ?? null);
            } else {
                // Craft 6's t(string $id, array $parameters = [], ?string $category = 'app')
                $category = ($named['category'] ?? $named[2] ?? "'app'");
                $message = ($named['id'] ?? $named[0] ?? null);
            }

            $calls[] = [
                (null === $category ? null : trim($category, "'\"")),
                (null === $message ? null : trim($message, "'\"")),
                $token[2],
            ];
        }

        // Return the calls
        return $calls;
    }

    /**
     * Every `|t` filter in some Twig, as [category, message].
     */
    private static function twigCalls(string $twig): array
    {
        // A string literal, the filter, and its optional first argument
        preg_match_all("/(?:'((?:[^'\\\\]|\\\\.)*)'\s*)?\|\s*t\b(?!\w)(?:\(\s*'([\w-]*)')?/", $twig, $matches, PREG_SET_ORDER);

        // Return the category and message of each
        return array_map(static fn($m) => [($m[2] ?? null) ?: null, ($m[1] ?? null) ?: null], $matches);
    }

    /**
     * Whether one call uses an allowed category.
     */
    private static function allowed(?string $category, ?string $message): bool
    {
        return ('project-monitor' === $category || ('app' === $category && in_array($message, static::APP_MESSAGES, true)));
    }

    // ========================================================================= //
    // PHP

    #[DataProvider('phpFiles')]
    public function testEveryPhpTranslationNamesTheCategory(string $path): void
    {
        // Collect every call outside the allowed categories
        $violations = [];
        foreach (static::phpCalls(Source::raw($path)) as [$category, $message, $line]) {
            if (!static::allowed($category, $message)) {
                $violations[] = "line {$line}: `{$message}` in `{$category}`";
            }
        }

        $this->assertSame([], $violations, $path);
    }

    public function testThePhpScanFindsTheKnownCalls(): void
    {
        // Proves the detector above isn't silently finding nothing
        $calls = 0;
        foreach (static::phpFiles() as [$path]) {
            $calls += count(static::phpCalls(Source::raw($path)));
        }

        $this->assertGreaterThanOrEqual(50, $calls);
    }

    public function testThePhpScanReadsEachCallShape(): void
    {
        $php = <<<'PHP'
        <?php
        Craft::t('project-monitor', 'One');
        \Craft::t('app', 'Two');
        t('Three', category: 'project-monitor');
        t('Four', ['a' => 1], 'project-monitor');
        t('Five');
        $this->t('Six');
        function t($x) {}
        PHP;

        $this->assertSame([
            ['project-monitor', 'One', 2],
            ['app', 'Two', 3],
            ['project-monitor', 'Three', 4],
            ['project-monitor', 'Four', 5],
            ['app', 'Five', 6],
        ], static::phpCalls($php));
    }

    public function testTheAllowListRejectsAStrayCategory(): void
    {
        $this->assertTrue(static::allowed('project-monitor', 'Anything'));
        $this->assertTrue(static::allowed('app', 'Title'));
        $this->assertFalse(static::allowed('app', 'Projects'));
        $this->assertFalse(static::allowed(null, 'Projects'));
        $this->assertFalse(static::allowed('site', 'Title'));
    }

    // ========================================================================= //
    // Twig

    #[DataProvider('twigFiles')]
    public function testEveryTwigTranslationNamesTheCategory(string $path): void
    {
        // Collect every filter outside the allowed categories (with none, Craft 4 and 5 look in `site`)
        $violations = [];
        foreach (static::twigCalls(Source::raw($path)) as [$category, $message]) {
            if (!static::allowed($category, $message)) {
                $violations[] = "`{$message}` in `".($category ?? 'site').'`';
            }
        }

        $this->assertSame([], $violations, $path);
    }

    public function testTheTwigScanFindsTheKnownCalls(): void
    {
        $calls = 0;
        foreach (static::twigFiles() as [$path]) {
            $calls += count(static::twigCalls(Source::raw($path)));
        }

        $this->assertGreaterThanOrEqual(30, $calls);
    }

    public function testTheTwigScanReadsEachFilterShape(): void
    {
        $twig = "{{ 'One'|t('project-monitor') }} {{ 'Two'|t }} {{ 'Three' | t('app') }} {{ x|trim }} {{ y|timestamp }}";

        $this->assertSame([
            ['project-monitor', 'One'],
            [null, 'Two'],
            ['app', 'Three'],
        ], static::twigCalls($twig));
    }

}
