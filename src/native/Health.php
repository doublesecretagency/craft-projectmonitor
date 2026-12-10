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

declare(strict_types=1);

namespace doublesecretagency\projectmonitor\native;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Support\Api;
use CraftCms\Cms\Support\Facades\Deprecator;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\Updates;
use CraftCms\Cms\Update\Data\Update;
use CraftCms\Cms\Update\Data\Updates as UpdatesData;
use doublesecretagency\projectmonitor\core\Reply;
use doublesecretagency\projectmonitor\core\Report;
use doublesecretagency\projectmonitor\ProjectMonitor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gathers this site's health report, on Craft 6.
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
            ProjectMonitor::getInstance()->version,
            [
                'craft'   => static fn () => ['version' => Cms::VERSION, 'edition' => Edition::get()->name],
                'php'     => static fn () => ['version' => PHP_VERSION],
                'db'      => static fn () => ['driver' => DB::driverLabel(), 'version' => DB::getServerVersion()],
                'plugins' => static fn () => static::plugins(),
                'updates' => static fn () => static::updates(),
                'queue'   => static fn () => static::queue(),
                'deprecations' => static fn () => ['total' => Deprecator::getTotalLogs()],
            ],
            static function (string $key, Throwable $e): void {
                Log::warning("Unable to gather the \"{$key}\" health stats: {$e->getMessage()}");
            },
        );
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
        foreach (Plugins::getAllPluginInfo() as $handle => $info) {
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
        // If nothing is cached and the check fails, bail
        if (!Updates::isUpdateInfoCached() && !static::checkForUpdates()) {
            return null;
        }

        // Get the cached update info
        $updates = Updates::getUpdates();

        // Initialize the list of plugin updates
        $plugins = [];

        // Loop through each plugin update
        foreach ($updates->plugins as $handle => $update) {

            // If no releases are available, skip
            if (!$update->hasReleases()) {
                continue;
            }

            // Add the plugin update
            $plugins[] = static::update($update) + ['handle' => $handle];

        }

        // Return the summary of available updates
        return [
            'total'    => $updates->getTotal(),
            'critical' => $updates->hasCritical(),
            'cms'      => ($updates->cms->hasReleases() ? static::update($updates->cms) : null),
            'plugins'  => $plugins,
        ];
    }

    /**
     * Check for updates and cache the result, with a short timeout.
     *
     * @return bool Whether the check succeeded.
     */
    private static function checkForUpdates(): bool
    {
        try {

            // Call the API directly, since getUpdates() can't take a timeout
            $response = app(Api::class)->request('GET', 'updates', [
                'timeout'         => Report::UPDATES_TIMEOUT,
                'connect_timeout' => Report::UPDATES_CONNECT_TIMEOUT,
            ]);

            // Laravel doesn't throw on an error status, so check it
            if (!$response->successful()) {
                Log::warning("Unable to check for updates: HTTP {$response->status()}");
                return false;
            }

            // Cache it, the same as Craft would
            Updates::cacheUpdates(UpdatesData::fromArray($response->json(), now()));

            // Success
            return true;

        } catch (Throwable $e) {

            // Log the failure, and leave the cache empty to try again next ping
            Log::warning("Unable to check for updates: {$e->getMessage()}");
            return false;

        }
    }

    /**
     * Get the number of jobs in each state of the queue.
     *
     * @return array|null The job counts, or null for a queue other than the database.
     */
    public static function queue(): ?array
    {
        // Get the default queue connection
        $connection = config('queue.default');
        $config = config("queue.connections.{$connection}");

        // If it isn't the database queue, bail
        if (($config['driver'] ?? null) !== 'database') {
            return null;
        }

        // Get the jobs table
        $jobs = DB::connection($config['connection'] ?? null)->table($config['table'] ?? 'jobs');

        // Get the current time
        $now = time();

        // Count the jobs in each state
        $waiting = (clone $jobs)->whereNull('reserved_at')->where('available_at', '<=', $now)->count();
        $delayed = (clone $jobs)->whereNull('reserved_at')->where('available_at', '>', $now)->count();
        $reserved = (clone $jobs)->whereNotNull('reserved_at')->count();

        // Count the failed jobs
        $failed = count(app('queue.failer')->all());

        // Return the number of jobs in each state
        return [
            'total'    => $waiting + $delayed + $reserved + $failed,
            'waiting'  => $waiting,
            'delayed'  => $delayed,
            'reserved' => $reserved,
            'failed'   => $failed,
        ];
    }

    /**
     * Summarize a single available update.
     *
     * @param Update $update
     * @return array
     */
    private static function update(Update $update): array
    {
        return [
            'latest'   => $update->latest()?->version,
            'critical' => $update->hasCritical(),
            'status'   => $update->status->value,
        ];
    }

}
