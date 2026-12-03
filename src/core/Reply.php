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

namespace doublesecretagency\projectmonitor\core;

/**
 * Decides how the status endpoint answers a ping.
 *
 * @since 1.0.0
 */
class Reply
{

    /**
     * Decide whether a ping gets the health report, or which error.
     *
     * @param bool $enabled Whether the site answers pings at all.
     * @param string|null $expected The site's own security string.
     * @param string|null $provided The security string sent with the ping.
     * @return array|null The `status` and `error` to send, or null to send the report.
     */
    public static function check(bool $enabled, ?string $expected, ?string $provided): ?array
    {
        // If the site has stopped answering pings, bail
        if (!$enabled) {
            return ['status' => 403, 'error' => Pings::REPLY_DISABLED];
        }

        // If the site has no security string of its own, bail
        if ('' === trim((string) $expected)) {
            return ['status' => 503, 'error' => Pings::REPLY_NOT_CONFIGURED];
        }

        // If the security strings don't match, bail
        if (!SecurityString::matches($expected, $provided)) {
            return ['status' => 403, 'error' => Pings::REPLY_INVALID];
        }

        // Send the report
        return null;
    }

    /**
     * Compile the health report from its sections.
     *
     * Each section is gathered on its own, so one failure can't sink the whole report.
     *
     * @param string|null $version Version of Project Monitor.
     * @param callable[] $sections Callables which gather each section, keyed by name.
     * @param callable|null $onError Called with the section key and exception when one fails.
     * @return array The health report, ready to be encoded as JSON.
     */
    public static function report(?string $version, array $sections, ?callable $onError = null): array
    {
        // Initialize the list of sections which failed
        $errors = [];

        // Initialize the report
        $report = [
            'schema'         => Report::SCHEMA,
            'generatedAt'    => gmdate('c'),
            'projectMonitor' => $version,
        ];

        // Loop through each section
        foreach ($sections as $key => $gather) {

            // Attempt to gather the section
            try {
                $report[$key] = $gather();
            } catch (\Throwable $e) {
                // If watching for failures, report it
                if ($onError) {
                    $onError($key, $e);
                }
                // Leave the section empty
                $report[$key] = null;
                // Note which section failed
                $errors[] = $key;
            }

        }

        // Note any sections which failed
        $report['errors'] = $errors;

        // Return the compiled report
        return $report;
    }

}
