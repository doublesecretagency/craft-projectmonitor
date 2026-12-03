<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit\support;

use RuntimeException;

/**
 * Reads plugin source as text, for the source-level tests.
 *
 * The native layer can't load without Craft 6, and the two layers declare the same class
 * names, so most layer files are only ever read, never autoloaded.
 */
class Source
{

    /**
     * Package root.
     */
    public static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * Raw file contents, relative to the package root.
     */
    public static function raw(string $path): string
    {
        // Get the full path
        $full = static::root().'/'.$path;

        // If missing, fail loudly rather than reading an empty string
        if (!is_file($full)) {
            throw new RuntimeException("Missing source file: {$path}");
        }

        // Return the contents
        return file_get_contents($full);
    }

    /**
     * File contents with comments stripped, so prose can't satisfy or trip a check.
     */
    public static function code(string $path): string
    {
        // Initialize the code
        $code = '';

        // Keep every token except comments
        foreach (token_get_all(static::raw($path)) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= (is_array($token) ? $token[1] : $token);
        }

        // Return the code
        return $code;
    }

    /**
     * The body of one method, braces included.
     *
     * Matched by brace depth from the method's opening brace, so a closure inside it stays
     * inside it. Fails loudly if the method is missing, rather than returning an empty
     * string every `assertStringNotContainsString` would pass.
     */
    public static function method(string $code, string $name): string
    {
        // Find the declaration
        if (!preg_match('/function\s+'.preg_quote($name, '/').'\s*\(/', $code, $match, PREG_OFFSET_CAPTURE)) {
            throw new RuntimeException("Missing method: {$name}()");
        }

        // Find its opening brace
        $start = strpos($code, '{', $match[0][1]);

        // Walk to the matching closing brace
        $depth = 0;
        $length = strlen($code);
        for ($i = $start; $i < $length; $i++) {
            if ('{' === $code[$i]) {
                $depth++;
            } elseif ('}' === $code[$i] && 0 === --$depth) {
                return substr($code, $start, $i - $start + 1);
            }
        }

        // Unbalanced, which a parseable file never is
        throw new RuntimeException("Unbalanced body: {$name}()");
    }

}
