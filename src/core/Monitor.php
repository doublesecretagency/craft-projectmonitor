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

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Throwable;

/**
 * Queues, runs, stores and reads the pings of every project.
 *
 * Each version of Craft hands it a store, a queue, an HTTP client and its own health report.
 *
 * @since 1.0.0
 */
class Monitor
{

    /**
     * @var Store Reads and writes the plugin's tables.
     */
    private Store $_store;

    /**
     * @var callable Queues the job for a ping, given its ID.
     */
    private $_dispatch;

    /**
     * @var callable Returns the HTTP client which sends each ping.
     */
    private $_client;

    /**
     * @var Releases|null Links each version to its release on GitHub.
     */
    private ?Releases $_releases;

    /**
     * @var callable|null Returns this site's own health report.
     */
    private $_ownReport;

    /**
     * @param Store $store Reads and writes the plugin's tables.
     * @param callable $dispatch Queues the job for a ping, given its ID.
     * @param callable $client Returns the HTTP client which sends each ping.
     * @param Releases|null $releases Links each version to its release on GitHub.
     * @param callable|null $ownReport Returns this site's own health report.
     */
    public function __construct(Store $store, callable $dispatch, callable $client, ?Releases $releases = null, ?callable $ownReport = null)
    {
        $this->_store = $store;
        $this->_dispatch = $dispatch;
        $this->_client = $client;
        $this->_releases = $releases;
        $this->_ownReport = $ownReport;
    }

    /**
     * Get the store.
     *
     * @return Store
     */
    public function getStore(): Store
    {
        return $this->_store;
    }

    // ========================================================================= //

    /**
     * Get the access key a project's pings carry.
     *
     * @param array $project
     * @return string|null
     */
    public function accessKey(array $project): ?string
    {
        // Get the trimmed access key
        $value = trim((string) ($project['accessKey'] ?? null));

        // Return the access key, if there is one
        return ('' === $value ? null : $value);
    }

    /**
     * Add this site as a project, unless it's already there.
     *
     * @param string $name
     * @param string|null $url
     * @return int|null ID of the new project, or null if it already existed.
     */
    public function addSelf(string $name, ?string $url): ?int
    {
        // If this site is already a project, bail
        if ($this->_store->hasSelf()) {
            return null;
        }

        // Add this site as a project
        return $this->_store->insertProject([
            'name'           => ('' !== trim($name) ? trim($name) : 'This site'),
            'url'            => (Pings::host($url) ?? ''),
            'accessKey' => null,
            'isSelf'         => true,
            'enabled'        => true,
        ]);
    }

    /**
     * Queue a ping of a single project.
     *
     * @param array $project
     * @return int ID of the new ping.
     */
    public function queuePing(array $project): int
    {
        // Get the current time
        $now = Pings::now();

        // Get the reason this project can't be pinged, if any
        $problem = $this->_problem($project);

        // If the project can't be pinged, record the failure right away
        if ($problem) {
            return $this->_store->insertPing([
                'projectId'     => (int) $project['id'],
                'status'        => Pings::STATUS_ERROR,
                'errorCode'     => $problem,
                'dateRequested' => $now,
                'dateCompleted' => $now,
            ]);
        }

        // Record the pending ping
        $pingId = $this->_store->insertPing([
            'projectId'     => (int) $project['id'],
            'status'        => Pings::STATUS_PENDING,
            'dateRequested' => $now,
        ]);

        // If it's this site's own project
        if (!empty($project['isSelf'])) {
            // Build the report right away
            $this->_pingSelf($pingId);

            // Return the ping ID
            return $pingId;
        }

        // Queue the job which does the actual ping
        ($this->_dispatch)($pingId);

        // Return the ping ID
        return $pingId;
    }

    /**
     * Queue a ping of every project which can be pinged.
     *
     * This site's own report is built last, so it doesn't hold up the others.
     *
     * @param array[] $projects
     * @return array[] The projects which were pinged, in their original order.
     */
    public function queuePings(array $projects): array
    {
        // Get the projects which can be pinged
        $pinged = array_values(array_filter($projects, [$this, 'canPing']));

        // Queue the other sites first
        foreach ($pinged as $project) {
            if (empty($project['isSelf'])) {
                $this->queuePing($project);
            }
        }

        // Then build this site's own report
        foreach ($pinged as $project) {
            if (!empty($project['isSelf'])) {
                $this->queuePing($project);
            }
        }

        // Return the pinged projects
        return $pinged;
    }

    /**
     * Whether a project is ready to be pinged.
     *
     * @param array $project
     * @return bool
     */
    public function canPing(array $project): bool
    {
        return (null === $this->_problem($project));
    }

    /**
     * Send a pending ping, and store the answer.
     *
     * Called by the queue job.
     *
     * @param int $pingId
     * @return void
     */
    public function runPing(int $pingId): void
    {
        // Get the ping
        $ping = $this->_store->ping($pingId);

        // If the ping is gone or already done, bail
        if (!$ping || Pings::STATUS_PENDING !== $ping['status']) {
            return;
        }

        // Get the project
        $project = $this->_store->project((int) $ping['projectId']);

        // If the project is gone, record the failure
        if (!$project) {
            $this->completePing($pingId, null, null, Pings::ERROR_MISSING_PROJECT);
            return;
        }

        // Get the reason this project can't be pinged, if any
        $problem = $this->_problem($project);

        // If the project can't be pinged, record the failure
        if ($problem) {
            $this->completePing($pingId, null, null, $problem);
            return;
        }

        // Attempt to ping the site
        try {
            $response = ($this->_client)()->request('GET', Pings::endpointUrl($project['url']), [
                'headers'         => [
                    Pings::HEADER => $this->accessKey($project),
                    'Accept'      => 'application/json',
                ],
                'timeout'         => 15,
                'connect_timeout' => 5,
                'http_errors'     => false,
                'allow_redirects' => [
                    'max'       => 3,
                    'strict'    => true,
                    'protocols' => ['https'],
                ],
            ]);
        } catch (GuzzleException $e) {
            // Record the failure
            $this->completePing($pingId, null, null, Pings::ERROR_UNREACHABLE, $e->getMessage());
            return;
        }

        // Get the status code
        $status = $response->getStatusCode();

        // Get the decoded response, if it's JSON
        $json = Pings::decode((string) $response->getBody());

        // Get the error code, if any
        $errorCode = Pings::errorCode($status, $json);

        // Save the outcome
        $this->completePing($pingId, $status, ($errorCode ? null : $json), $errorCode);
    }

    /**
     * Save the outcome of a ping.
     *
     * @param int $pingId
     * @param int|null $httpStatus HTTP status code, if the site answered.
     * @param array|null $payload The health report, if one came back.
     * @param string|null $errorCode Error code, if the ping failed.
     * @param string|null $errorDetail Extra detail, if the ping failed.
     * @return void
     */
    public function completePing(int $pingId, ?int $httpStatus, ?array $payload, ?string $errorCode = null, ?string $errorDetail = null): void
    {
        // Initialize the columns to update
        $columns = [
            'status'        => ($errorCode ? Pings::STATUS_ERROR : Pings::STATUS_SUCCESS),
            'httpStatus'    => $httpStatus,
            'errorCode'     => $errorCode,
            'errorDetail'   => ($errorDetail ? mb_substr($errorDetail, 0, 1000) : null),
            'dateCompleted' => Pings::now(),
        ];

        // If a report came back, copy out its key values and keep the whole thing
        if ($payload) {
            $columns += Pings::extractColumns($payload);
            $columns['payload'] = Pings::encode($payload);
        }

        // Save the outcome
        $this->_store->updatePing($pingId, $columns);

        // Get the ping
        $ping = $this->_store->ping($pingId);

        // If found, trim its project's history
        if ($ping) {
            $this->_store->prunePings((int) $ping['projectId'], Pings::HISTORY);
        }

        // If a report came back, look up its release links
        if ($payload && $this->_releases) {
            try {
                $this->_releases->warm($payload);
            } catch (Throwable $e) {
                // Links are a nicety, never a reason to fail a ping
            }
        }
    }

    /**
     * Get the latest ping, and the latest successful ping, of each project.
     *
     * @param int[] $projectIds
     * @return array Pairs of `latest` and `lastSuccess`, keyed by project ID.
     */
    public function getLatest(array $projectIds): array
    {
        // Initialize the results
        $results = [];

        // If no projects, bail
        if (!$projectIds) {
            return $results;
        }

        // Get the ID of each project's latest ping, and latest successful ping
        $latestIds = $this->_store->latestPingIds($projectIds);
        $successIds = $this->_store->latestPingIds($projectIds, Pings::STATUS_SUCCESS);

        // Get all of those pings at once
        $rows = $this->_store->pingsById(array_values(array_unique(array_merge($latestIds, $successIds))));

        // Loop through each pair of keys and IDs
        foreach (['latest' => $latestIds, 'lastSuccess' => $successIds] as $key => $ids) {
            // Loop through each ping
            foreach ($ids as $id) {
                // If missing, skip
                if (!isset($rows[$id])) {
                    continue;
                }
                // Add it to its project
                $row = Pings::normalizeRow($rows[$id]);
                $results[$row['projectId']][$key] = $row;
            }
        }

        // Return the pings of each project
        return $results;
    }

    /**
     * Get everything the monitor table shows for a set of projects.
     *
     * @param array[] $projects
     * @return array
     */
    public function rows(array $projects): array
    {
        // Get the latest pings of each project
        $latest = $this->getLatest(array_map(static function ($project) {
            return (int) $project['id'];
        }, $projects));

        // Initialize the rows
        $rows = [];

        // Loop through each project
        foreach ($projects as $project) {

            // Get the project's latest ping, and latest successful ping
            $ping = ($latest[$project['id']]['latest'] ?? null);
            $success = ($latest[$project['id']]['lastSuccess'] ?? null);

            // Add the row
            $rows[] = [
                'project'       => $project,
                'host'          => Pings::host($project['url'] ?? null),
                'canPing'       => $this->canPing($project),
                'problem'       => Pings::errorMessage($this->_problem($project)),
                'ping'          => $ping,
                'success'       => $success,
                'report'        => ($success['payload'] ?? null),
                'releases'      => ($this->_releases ? $this->_releases->links($success['payload'] ?? null) : []),
                'pending'       => (Pings::STATUS_PENDING === ($ping['status'] ?? null)),
                'dateRequested' => Pings::date($ping['dateRequested'] ?? null),
                'dateSucceeded' => Pings::date($success['dateCompleted'] ?? null),
            ];

        }

        // Return the rows
        return $rows;
    }

    // ========================================================================= //

    /**
     * Ping this site's own project without leaving the site.
     *
     * Skips HTTP, the access key and the reply setting, since nothing is being answered.
     *
     * @param int $pingId
     * @return void
     */
    private function _pingSelf(int $pingId): void
    {
        // Attempt to build the report
        try {
            // If there's no way to build it, bail
            if (!$this->_ownReport) {
                $this->completePing($pingId, null, null, Pings::ERROR_UNEXPECTED);
                return;
            }

            // Get this site's health report
            $report = ($this->_ownReport)();
        } catch (Throwable $e) {
            // Record the failure
            $this->completePing($pingId, null, null, Pings::ERROR_UNEXPECTED, $e->getMessage());
            return;
        }

        // Save the report
        $this->completePing($pingId, null, $report);
    }

    /**
     * Get the reason a project can't be pinged.
     *
     * @param array $project
     * @return string|null Error code, or null if it can be pinged.
     */
    private function _problem(array $project): ?string
    {
        // If it's this site's own project, it's always ready
        if (!empty($project['isSelf'])) {
            return null;
        }

        // If there's no usable URL, flag it
        if (!Pings::endpointUrl($project['url'] ?? null)) {
            return Pings::ERROR_NO_URL;
        }

        // If there's no access key, flag it
        if (!$this->accessKey($project)) {
            return Pings::ERROR_NO_ACCESS_KEY;
        }

        // It's ready
        return null;
    }

}
