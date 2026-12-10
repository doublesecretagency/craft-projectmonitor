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

namespace doublesecretagency\projectmonitor\classic;

use Craft;
use craft\helpers\Json;
use craft\models\Update;
use craft\queue\Queue;
use doublesecretagency\projectmonitor\core\Reply;
use doublesecretagency\projectmonitor\core\Report;
use doublesecretagency\projectmonitor\ProjectMonitor;
use Throwable;

/**
 * Gathers this site's health report, on Craft 4 and 5.
 *
 * @since 1.0.0
 */
class Health
{

    /**
     * Compile the full health report.
     *
     * @return array
     */
    public static function compile(): array
    {
        return Reply::report(
            ProjectMonitor::getInstance()->getVersion(),
            [
                'craft'   => static function () { return static::craft(); },
                'php'     => static function () { return ['version' => PHP_VERSION]; },
                'db'      => static function () { return static::db(); },
                'plugins' => static function () { return static::plugins(); },
                'updates' => static function () { return static::updates(); },
                'queue'   => static function () { return static::queue(); },
                'deprecations' => static function () { return ['total' => Craft::$app->getDeprecator()->getTotalLogs()]; },
            ],
            static function (string $key, Throwable $e) {
                Craft::warning("Unable to gather the \"{$key}\" health stats: {$e->getMessage()}", __METHOD__);
            }
        );
    }

    /**
     * Get the Craft version and edition.
     *
     * @return array
     */
    public static function craft(): array
    {
        return [
            'version' => Craft::$app->getVersion(),
            'edition' => Compat::editionName(),
        ];
    }

    /**
     * Get the database driver and version.
     *
     * @return array
     */
    public static function db(): array
    {
        // Get the database connection
        $db = Craft::$app->getDb();

        // Return the driver and server version
        return [
            'driver'  => $db->getDriverLabel(),
            'version' => $db->getSchema()->getServerVersion(),
        ];
    }

    /**
     * Get every plugin, with its version and status.
     *
     * @return array
     */
    public static function plugins(): array
    {
        // Initialize the list of plugins
        $plugins = [];

        // Loop through each plugin Craft knows about
        foreach (Craft::$app->getPlugins()->getAllPluginInfo() as $handle => $info) {
            // Add the plugin to the list
            $plugins[] = [
                'handle'      => $handle,
                'name'        => ($info['name'] ?? $handle),
                'packageName' => ($info['packageName'] ?? null),
                'version'     => ($info['version'] ?? null),
                'edition'     => ($info['edition'] ?? null),
                'installed'   => (bool) ($info['isInstalled'] ?? false),
                'enabled'     => (bool) ($info['isEnabled'] ?? false),
            ];
        }

        // Return the plugins, sorted by name
        return Report::sortPlugins($plugins);
    }

    /**
     * Get the available updates, checking with Craft first if nothing is cached.
     *
     * @return array|null
     */
    public static function updates(): ?array
    {
        // Get the updates service
        $service = Craft::$app->getUpdates();

        // If nothing is cached and the check fails, bail
        if (!$service->getIsUpdateInfoCached() && !static::_checkForUpdates()) {
            return null;
        }

        // Get the cached update info
        $updates = $service->getUpdates();

        // Initialize the list of plugin updates
        $plugins = [];

        // Loop through each plugin update
        foreach ($updates->plugins as $handle => $update) {

            // If no releases are available, skip
            if (!$update->getHasReleases()) {
                continue;
            }

            // Add the plugin update
            $plugins[] = static::_update($update) + ['handle' => $handle];

        }

        // Return the summary of available updates
        return [
            'total'    => $updates->getTotal(),
            'critical' => $updates->getHasCritical(),
            'cms'      => ($updates->cms->getHasReleases() ? static::_update($updates->cms) : null),
            'plugins'  => $plugins,
        ];
    }

    /**
     * Check for updates and cache the result, with a short timeout.
     *
     * @return bool Whether the check succeeded.
     */
    private static function _checkForUpdates(): bool
    {
        try {

            // Call the API directly, since getUpdates() can't take a timeout
            $response = Craft::$app->getApi()->request('GET', 'updates', [
                'timeout'         => Report::UPDATES_TIMEOUT,
                'connect_timeout' => Report::UPDATES_CONNECT_TIMEOUT,
            ]);

            // Cache it, the same as Craft would
            Craft::$app->getUpdates()->cacheUpdates(Json::decode((string) $response->getBody()));

            // Success
            return true;

        } catch (Throwable $e) {

            // Log the failure, and leave the cache empty to try again next ping
            Craft::warning("Unable to check for updates: {$e->getMessage()}", __METHOD__);
            return false;

        }
    }

    /**
     * Get the number of jobs in each state of the queue.
     *
     * @return array|null The job counts, or null for a non-standard queue driver.
     */
    public static function queue(): ?array
    {
        // Get the queue
        $queue = Craft::$app->getQueue();

        // If it isn't Craft's own database queue, bail
        if (!$queue instanceof Queue) {
            return null;
        }

        // Return the number of jobs in each state
        return [
            'total'    => $queue->getTotalJobs(),
            'waiting'  => $queue->getTotalWaiting(),
            'delayed'  => $queue->getTotalDelayed(),
            'reserved' => $queue->getTotalReserved(),
            'failed'   => $queue->getTotalFailed(),
        ];
    }

    /**
     * Summarize a single available update.
     *
     * @param Update $update
     * @return array
     */
    private static function _update(Update $update): array
    {
        // Get the latest release
        $latest = $update->getLatest();

        // Return the summary
        return [
            'latest'   => ($latest ? $latest->version : null),
            'critical' => $update->getHasCritical(),
            'status'   => $update->status,
        ];
    }

}
