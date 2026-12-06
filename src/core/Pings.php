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

use DateTime;
use DateTimeZone;
use Throwable;

/**
 * Pure helpers for pings, shared by every version of Craft.
 *
 * Nothing here may call Craft, so it runs the same on Craft 4, 5 and 6.
 *
 * @since 1.0.0
 */
class Pings
{

    /**
     * @var string Path of the status endpoint on each monitored site.
     */
    public const ENDPOINT = 'actions/project-monitor/status';

    /**
     * @var string Request header which carries the access key.
     */
    public const HEADER = 'X-Project-Monitor-Access-Key';

    /**
     * @var int Number of pings to keep for each project.
     */
    public const HISTORY = 25;

    /**
     * @var string Status of a ping still waiting on its job.
     */
    public const STATUS_PENDING = 'pending';

    /**
     * @var string Status of a ping which returned a health report.
     */
    public const STATUS_SUCCESS = 'success';

    /**
     * @var string Status of a ping which failed.
     */
    public const STATUS_ERROR = 'error';

    /**
     * @var string Error code when the project has no access key.
     */
    public const ERROR_NO_ACCESS_KEY = 'no_access_key';

    /**
     * @var string Error code when the project has no usable URL.
     */
    public const ERROR_NO_URL = 'no_url';

    /**
     * @var string Error code when the site couldn't be reached.
     */
    public const ERROR_UNREACHABLE = 'unreachable';

    /**
     * @var string Error code when the site answered with something other than a report.
     */
    public const ERROR_UNEXPECTED = 'unexpected_response';

    /**
     * @var string Error code when the project no longer exists.
     */
    public const ERROR_MISSING_PROJECT = 'missing_project';

    /**
     * @var string Error code when a ping waited too long for its job.
     */
    public const ERROR_STALLED = 'stalled';

    /**
     * @var string Error code sent when the site has no access key of its own.
     */
    public const REPLY_NOT_CONFIGURED = 'access_key_not_configured';

    /**
     * @var string Error code sent when the access keys don't match.
     */
    public const REPLY_INVALID = 'invalid_access_key';

    /**
     * @var string Error code sent when the site has stopped answering pings.
     */
    public const REPLY_DISABLED = 'replies_disabled';

    /**
     * @var int Seconds a ping may stay pending before it counts as stalled.
     */
    public const STALL_AFTER = 300;

    // ========================================================================= //

    /**
     * Get the hostname from a project URL.
     *
     * Accepts a bare hostname too, like "www.example.com".
     *
     * @param string|null $url
     * @return string|null
     */
    public static function host(?string $url): ?string
    {
        // Get the first word of the URL
        $host = strtok(trim((string) $url), " \t");

        // If there's nothing there, bail
        if (!$host) {
            return null;
        }

        // Strip any scheme, path or trailing slash
        $host = preg_replace('#^[a-z]+://#i', '', $host);
        $host = explode('/', $host)[0];

        // Strip any query string or fragment
        $host = preg_split('/[?#]/', $host)[0];

        // Lowercase the hostname
        $host = strtolower($host);

        // If it isn't a valid hostname (with an optional port), bail
        if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:\d{1,5})?$/', $host)) {
            return null;
        }

        // Return the hostname
        return $host;
    }

    /**
     * Get the URL of the status endpoint on a monitored site.
     *
     * Always https, so the access key never travels in the clear.
     *
     * @param string|null $url The project URL.
     * @return string|null
     */
    public static function endpointUrl(?string $url): ?string
    {
        // Get the hostname
        $host = static::host($url);

        // Return the endpoint URL, if there is a host
        return ($host ? "https://{$host}/".static::ENDPOINT : null);
    }

    /**
     * Get the error code for a response.
     *
     * @param int $httpStatus
     * @param array|null $json The decoded response body, if it was JSON.
     * @return string|null The error code, or null if the response was a valid report.
     */
    public static function errorCode(int $httpStatus, ?array $json): ?string
    {
        // If the plugin named its own error, use it (Craft's own JSON errors are prose, not codes)
        if (is_string($json['error'] ?? null) && preg_match('/^[a-z][a-z0-9_]*$/', $json['error'])) {
            return $json['error'];
        }

        // If it's a successful health report, there's no error
        if (200 === $httpStatus && isset($json['schema'])) {
            return null;
        }

        // If a successful response isn't a health report, flag it
        if ($httpStatus >= 200 && $httpStatus < 300) {
            return static::ERROR_UNEXPECTED;
        }

        // Return the HTTP status as the error code
        return "http_{$httpStatus}";
    }

    /**
     * Get a friendly message for an error code.
     *
     * The message is untranslated, so templates can pass it through `|t('project-monitor', params)`.
     *
     * @param string|null $errorCode
     * @return array|null The `message` and its `params`, or null if no error.
     */
    public static function errorMessage(?string $errorCode): ?array
    {
        // If no error, bail
        if (!$errorCode) {
            return null;
        }

        // Get the message for each known error
        $messages = [
            static::ERROR_NO_ACCESS_KEY => 'This project has no access key yet.',
            static::ERROR_NO_URL             => 'This project has no valid URL.',
            static::REPLY_NOT_CONFIGURED     => 'The site has no access key of its own. Set one in its Project Monitor settings.',
            static::REPLY_INVALID            => 'The access key doesn\'t match the one set on the site.',
            static::REPLY_DISABLED           => 'The site has stopped answering pings.',
            'http_404'                       => 'Project Monitor isn\'t installed on the site, or isn\'t enabled.',
            static::ERROR_UNREACHABLE        => 'The site didn\'t respond.',
            static::ERROR_UNEXPECTED         => 'The site didn\'t send back a health report.',
            static::ERROR_MISSING_PROJECT    => 'This project no longer exists.',
            static::ERROR_STALLED            => 'The ping never finished. Check that the queue is running.',
        ];

        // If it's a known error, return its message
        if (isset($messages[$errorCode])) {
            return ['message' => $messages[$errorCode], 'params' => []];
        }

        // If it's any other HTTP status, name it
        if (preg_match('/^http_(\d+)$/', $errorCode, $matches)) {
            return ['message' => 'The site responded with an HTTP {status} error.', 'params' => ['status' => $matches[1]]];
        }

        // Return a generic message
        return ['message' => 'The site reported an error: {error}', 'params' => ['error' => $errorCode]];
    }

    /**
     * Copy the key values out of a health report.
     *
     * @param array $payload The health report.
     * @return array Column values, ready to save.
     */
    public static function extractColumns(array $payload): array
    {
        // Get each section of the report
        $craft   = static::_section($payload, 'craft');
        $php     = static::_section($payload, 'php');
        $db      = static::_section($payload, 'db');
        $updates = static::_section($payload, 'updates');
        $queue   = static::_section($payload, 'queue');

        // Get the list of plugins
        $plugins = (is_array($payload['plugins'] ?? null) ? $payload['plugins'] : null);

        // Return the values to store as columns
        return [
            'reportSchema'     => static::_int($payload['schema'] ?? null),
            'pluginVersion'    => static::_string($payload['projectMonitor'] ?? null),
            'craftVersion'     => static::_string($craft['version'] ?? null),
            'craftEdition'     => static::_string($craft['edition'] ?? null),
            'phpVersion'       => static::_string($php['version'] ?? null),
            'dbDriver'         => static::_string($db['driver'] ?? null),
            'dbVersion'        => static::_string($db['version'] ?? null),
            'pluginCount'      => (null === $plugins ? null : count($plugins)),
            'updatesAvailable' => ($updates ? static::_int($updates['total'] ?? null) : null),
            'criticalUpdate'   => ($updates ? (bool) ($updates['critical'] ?? false) : null),
            'queuePending'     => static::_queuePending($queue),
            'queueFailed'      => ($queue ? static::_int($queue['failed'] ?? null) : null),
        ];
    }

    /**
     * Tidy a raw ping row for templates and JSON.
     *
     * @param array $row
     * @param int|null $now Unix time to compare against, defaults to now.
     * @return array
     */
    public static function normalizeRow(array $row, ?int $now = null): array
    {
        // Cast the numeric columns
        foreach (['id', 'projectId', 'httpStatus', 'reportSchema', 'pluginCount', 'updatesAvailable', 'queuePending', 'queueFailed'] as $key) {
            $row[$key] = (isset($row[$key]) ? (int) $row[$key] : null);
        }

        // Cast the critical update flag
        $row['criticalUpdate'] = (isset($row['criticalUpdate']) ? (bool) $row['criticalUpdate'] : null);

        // Decode the health report
        $row['payload'] = static::decode($row['payload'] ?? null);

        // If the ping has been pending too long
        if (static::isStalled($row, $now)) {
            // Treat it as failed
            $row['status'] = static::STATUS_ERROR;
            $row['errorCode'] = static::ERROR_STALLED;
        }

        // Add the friendly error message
        $error = static::errorMessage($row['errorCode'] ?? null);
        $row['errorMessage'] = ($error['message'] ?? null);
        $row['errorParams'] = ($error['params'] ?? []);

        // Return the tidy row
        return $row;
    }

    /**
     * Whether a ping has been pending for too long.
     *
     * @param array $row
     * @param int|null $now Unix time to compare against, defaults to now.
     * @return bool
     */
    public static function isStalled(array $row, ?int $now = null): bool
    {
        // If the ping isn't pending, bail
        if (static::STATUS_PENDING !== ($row['status'] ?? null)) {
            return false;
        }

        // Get when the ping was requested, stored as UTC
        $requested = strtotime(($row['dateRequested'] ?? '').' UTC');

        // Return whether it has waited too long
        return ($requested && (($now ?? time()) - $requested) > static::STALL_AFTER);
    }

    /**
     * Get the current time as a UTC string for the database.
     *
     * @return string
     */
    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /**
     * Convert a UTC date string from the database into a DateTime.
     *
     * @param string|null $value
     * @param string|null $timezone Timezone to convert to, defaults to PHP's.
     * @return DateTime|null
     */
    public static function date(?string $value, ?string $timezone = null): ?DateTime
    {
        // If there's no date, bail
        if (!$value) {
            return null;
        }

        // Attempt to parse the date
        try {
            $date = new DateTime($value, new DateTimeZone('UTC'));
        } catch (Throwable $e) {
            return null;
        }

        // Return the date in the chosen timezone
        return $date->setTimezone(new DateTimeZone($timezone ?? date_default_timezone_get()));
    }

    /**
     * Encode a health report for the database.
     *
     * @param array|null $payload
     * @return string|null
     */
    public static function encode(?array $payload): ?string
    {
        // If there's no report, bail
        if (null === $payload) {
            return null;
        }

        // Return the encoded report
        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * Decode a JSON object, if it is one.
     *
     * @param mixed $value
     * @return array|null
     */
    public static function decode($value): ?array
    {
        // If it's already decoded, return it
        if (is_array($value)) {
            return $value;
        }

        // If it isn't a string, bail
        if (!is_string($value) || '' === $value) {
            return null;
        }

        // Decode the string
        $json = json_decode($value, true);

        // Return the decoded object, if it is one
        return (is_array($json) ? $json : null);
    }

    // ========================================================================= //

    /**
     * Get one section of a health report, if it's an array.
     *
     * @param array $payload
     * @param string $key
     * @return array|null
     */
    private static function _section(array $payload, string $key): ?array
    {
        return (is_array($payload[$key] ?? null) ? $payload[$key] : null);
    }

    /**
     * Get a short string value, or null.
     *
     * @param mixed $value
     * @return string|null
     */
    private static function _string($value): ?string
    {
        // If it's not a usable scalar, bail
        if (!is_scalar($value) || '' === (string) $value) {
            return null;
        }

        // Return it, trimmed to fit the column
        return mb_substr((string) $value, 0, 100);
    }

    /**
     * Get an integer value, or null.
     *
     * @param mixed $value
     * @return int|null
     */
    private static function _int($value): ?int
    {
        return (is_numeric($value) ? (int) $value : null);
    }

    /**
     * Get the number of queue jobs not yet finished or failed.
     *
     * @param array|null $queue The queue section of a health report.
     * @return int|null
     */
    private static function _queuePending(?array $queue): ?int
    {
        // If there's no queue info, bail
        if (!$queue) {
            return null;
        }

        // Initialize the count
        $pending = 0;

        // Loop through each unfinished state
        foreach (['waiting', 'delayed', 'reserved'] as $state) {
            // Add its jobs to the count
            $pending += (static::_int($queue[$state] ?? null) ?? 0);
        }

        // Return the number of pending jobs
        return $pending;
    }

}
