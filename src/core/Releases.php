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

use Throwable;

/**
 * Links each version in a report to its tagged release on GitHub, via Packagist.
 *
 * Each package is looked up once a day, when a ping comes back. The page only reads the cache.
 *
 * @since 1.0.0
 */
class Releases
{

    /**
     * @var string Package name of Craft itself.
     */
    public const CRAFT = 'craftcms/cms';

    /**
     * @var int Seconds before a package is looked up again.
     */
    public const REFRESH = 86400;

    /**
     * @var int Seconds a lookup stays cached, so links survive a quiet month between pings.
     */
    public const KEEP = 2592000;

    /**
     * @var callable Returns the HTTP client.
     */
    private $_client;

    /**
     * @var callable Reads a cached value, given its key.
     */
    private $_cacheGet;

    /**
     * @var callable Caches a value, given its key, value and lifetime in seconds.
     */
    private $_cacheSet;

    /**
     * @param callable $client Returns the HTTP client.
     * @param callable $cacheGet Reads a cached value, given its key.
     * @param callable $cacheSet Caches a value, given its key, value and lifetime in seconds.
     */
    public function __construct(callable $client, callable $cacheGet, callable $cacheSet)
    {
        $this->_client = $client;
        $this->_cacheGet = $cacheGet;
        $this->_cacheSet = $cacheSet;
    }

    // ========================================================================= //

    /**
     * Look up every package in a report which isn't freshly cached.
     *
     * @param array $report
     * @return void
     */
    public function warm(array $report): void
    {
        // Loop through each package in the report
        foreach (static::packages($report) as $package) {

            // Get the cached lookup
            $cached = $this->_cached($package);

            // If it's fresh, skip
            if ($cached && (time() - (int) ($cached['fetched'] ?? 0)) < static::REFRESH) {
                continue;
            }

            // Look it up
            $lookup = $this->_lookup($package);

            // If Packagist couldn't be reached, keep the old lookup and try again next ping
            if (null === $lookup) {
                continue;
            }

            // Cache the result
            ($this->_cacheSet)(static::_key($package), $lookup + ['fetched' => time()], static::KEEP);

        }
    }

    /**
     * Get the release links of a report, from the cache only.
     *
     * @param array|null $report
     * @return array Pairs of `current` and `latest` URLs, keyed by plugin handle, with Craft under `craft`.
     */
    public function links(?array $report): array
    {
        // Initialize the links
        $links = [];

        // If there's no report, bail
        if (!$report) {
            return $links;
        }

        // Get the latest version of each plugin with an update
        $latest = [];
        foreach ($report['updates']['plugins'] ?? [] as $update) {
            $latest[$update['handle'] ?? ''] = ($update['latest'] ?? null);
        }

        // Add Craft
        $craft = $this->_cached(static::CRAFT);
        $links['craft'] = [
            'current' => static::url($craft, $report['craft']['version'] ?? null),
            'latest'  => static::url($craft, $report['updates']['cms']['latest'] ?? null),
        ];

        // Loop through each plugin
        foreach ($report['plugins'] ?? [] as $plugin) {

            // If it has no package name, skip
            if (empty($plugin['packageName']) || empty($plugin['handle'])) {
                continue;
            }

            // Add its links
            $entry = $this->_cached($plugin['packageName']);
            $links[$plugin['handle']] = [
                'current' => static::url($entry, $plugin['version'] ?? null),
                'latest'  => static::url($entry, $latest[$plugin['handle']] ?? null),
            ];

        }

        // Return the links
        return $links;
    }

    // ========================================================================= //

    /**
     * Get every package name in a report, Craft included.
     *
     * @param array $report
     * @return string[]
     */
    public static function packages(array $report): array
    {
        // Start with Craft
        $packages = [static::CRAFT];

        // Add each plugin's package
        foreach ($report['plugins'] ?? [] as $plugin) {
            if (static::validPackage($plugin['packageName'] ?? null)) {
                $packages[] = $plugin['packageName'];
            }
        }

        // Return each package once
        return array_values(array_unique($packages));
    }

    /**
     * Whether a package name is safe to put in a Packagist URL.
     *
     * @param mixed $package
     * @return bool
     */
    public static function validPackage($package): bool
    {
        return is_string($package) && (bool) preg_match('#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$#', $package);
    }

    /**
     * Get a package's GitHub repo and versions from its Packagist metadata.
     *
     * Packagist drops any leading "v" from tag names, so the tag style is found separately.
     *
     * @param array $json Decoded response from `repo.packagist.org/p2/<package>.json`.
     * @param string $package
     * @return array `repo` (owner/name, or null if not on GitHub), `versions` (keyed by version) and `newest`.
     */
    public static function parse(array $json, string $package): array
    {
        // Initialize the repo and versions
        $repo = null;
        $versions = [];

        // Loop through each version, newest first
        foreach (($json['packages'][$package] ?? []) as $version) {

            // Add the version
            if (is_string($version['version'] ?? null) && '' !== $version['version']) {
                $versions[static::_bare($version['version'])] = true;
            }

            // Get the repo from the newest version which names one
            if (null === $repo && preg_match('#^https://github\.com/([\w.-]+/[\w.-]+?)(?:\.git)?/?$#', (string) ($version['source']['url'] ?? ''), $match)) {
                $repo = $match[1];
            }

        }

        // Return the repo and versions
        return [
            'repo'     => $repo,
            'versions' => ($repo ? $versions : []),
            'newest'   => ($repo ? (array_key_first($versions) ?? null) : null),
        ];
    }

    /**
     * Get the URL of a version's tagged release.
     *
     * @param array|null $entry A cached lookup.
     * @param string|null $version
     * @return string|null
     */
    public static function url(?array $entry, ?string $version): ?string
    {
        // If there's no repo, tag style or version, bail
        if (empty($entry['repo']) || !isset($entry['prefix']) || null === $version || '' === $version) {
            return null;
        }

        // Get the version without a "v"
        $bare = static::_bare($version);

        // If the version was never published, bail
        if (!isset($entry['versions'][$bare])) {
            return null;
        }

        // Return the release URL
        return "https://github.com/{$entry['repo']}/releases/tag/".rawurlencode($entry['prefix'].$bare);
    }

    // ========================================================================= //

    /**
     * Ask Packagist about a package, then GitHub how its tags are named.
     *
     * @param string $package
     * @return array|null The lookup, or null if either couldn't be reached.
     */
    private function _lookup(string $package): ?array
    {
        // Initialize an empty lookup
        $none = ['repo' => null, 'versions' => [], 'newest' => null, 'prefix' => null];

        // If the name isn't safe for a URL, bail
        if (!static::validPackage($package)) {
            return $none;
        }

        try {

            // Get the package's metadata
            $response = $this->_request('GET', "https://repo.packagist.org/p2/{$package}.json");

            // If it's not on Packagist, there's nothing to link
            if (200 !== $response->getStatusCode()) {
                return $none;
            }

            // Get the repo and versions
            $lookup = static::parse((array) json_decode((string) $response->getBody(), true), $package);

            // If it's not on GitHub, there's nothing to link
            if (!$lookup['repo'] || null === $lookup['newest']) {
                return $none;
            }

            // Find whether the newest version is tagged with a "v" or without
            $lookup['prefix'] = null;
            foreach (['', 'v'] as $prefix) {
                $tag = rawurlencode($prefix.$lookup['newest']);
                if (200 === $this->_request('HEAD', "https://github.com/{$lookup['repo']}/releases/tag/{$tag}")->getStatusCode()) {
                    $lookup['prefix'] = $prefix;
                    break;
                }
            }

            // Return the lookup
            return $lookup;

        } catch (Throwable $e) {

            // Couldn't reach Packagist or GitHub
            return null;

        }
    }

    /**
     * Send a quick request, without throwing on an error status.
     *
     * @param string $method
     * @param string $url
     * @return \Psr\Http\Message\ResponseInterface
     */
    private function _request(string $method, string $url)
    {
        return ($this->_client)()->request($method, $url, [
            'headers'         => ['User-Agent' => 'Project Monitor (Craft CMS plugin)'],
            'timeout'         => 5,
            'connect_timeout' => 3,
            'http_errors'     => false,
        ]);
    }

    /**
     * Get a package's cached lookup.
     *
     * @param string $package
     * @return array|null
     */
    private function _cached(string $package): ?array
    {
        // Get the cached value
        $value = ($this->_cacheGet)(static::_key($package));

        // Return it, if it's a lookup
        return (is_array($value) ? $value : null);
    }

    /**
     * Get the cache key of a package.
     *
     * @param string $package
     * @return string
     */
    private static function _key(string $package): string
    {
        return 'projectmonitor.releases.v2.'.md5($package);
    }

    /**
     * Get a version without its leading "v".
     *
     * @param string $version
     * @return string
     */
    private static function _bare(string $version): string
    {
        return ltrim($version, 'vV');
    }

}
