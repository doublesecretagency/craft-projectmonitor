<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit\support;

use doublesecretagency\projectmonitor\core\Store;

/**
 * An in-memory store, so the Monitor can be tested without a database.
 *
 * Mirrors what both real stores return: projects with cast columns, pings as raw rows.
 */
class MemoryStore implements Store
{

    /** @var array[] Projects, keyed by ID. */
    public array $projects = [];

    /** @var array[] Pings, keyed by ID. */
    public array $pings = [];

    /** @var int Last ID handed out. */
    private int $_id = 0;

    public function projects(bool $enabledOnly = false): array
    {
        // Get the projects, optionally only enabled ones
        $projects = array_values(array_filter($this->projects, static fn($p) => !$enabledOnly || $p['enabled']));

        // Sort them by name
        usort($projects, static fn($a, $b) => strcmp($a['name'], $b['name']));

        // Return them
        return $projects;
    }

    public function projectsById(array $ids): array
    {
        return array_values(array_filter($this->projects(), static fn($p) => in_array($p['id'], $ids, true)));
    }

    public function project(int $id): ?array
    {
        return ($this->projects[$id] ?? null);
    }

    public function hasSelf(): bool
    {
        return (bool) array_filter($this->projects, static fn($p) => $p['isSelf']);
    }

    public function insertProject(array $columns): int
    {
        // Get a new ID
        $id = ++$this->_id;

        // Add the project, with defaults like the real tables
        $this->projects[$id] = ['id' => $id] + $columns + ['securityString' => null, 'isSelf' => false, 'enabled' => true];

        // Return the ID
        return $id;
    }

    public function updateProject(int $id, array $columns): void
    {
        $this->projects[$id] = $columns + $this->projects[$id];
    }

    public function deleteProject(int $id): void
    {
        // Delete the project and its pings
        unset($this->projects[$id]);
        $this->pings = array_filter($this->pings, static fn($p) => $p['projectId'] !== $id);
    }

    public function insertPing(array $columns): int
    {
        // Get a new ID
        $id = ++$this->_id;

        // Add the ping
        $this->pings[$id] = ['id' => $id] + $columns;

        // Return the ID
        return $id;
    }

    public function updatePing(int $id, array $columns): void
    {
        $this->pings[$id] = $columns + $this->pings[$id];
    }

    public function ping(int $id): ?array
    {
        return ($this->pings[$id] ?? null);
    }

    public function latestPingIds(array $projectIds, ?string $status = null): array
    {
        // Initialize the latest IDs
        $latest = [];

        // Loop through each ping
        foreach ($this->pings as $ping) {
            // If it doesn't match, skip
            if (!in_array($ping['projectId'], $projectIds, true) || ($status && $ping['status'] !== $status)) {
                continue;
            }
            // Keep the highest ID per project
            $latest[$ping['projectId']] = max($latest[$ping['projectId']] ?? 0, $ping['id']);
        }

        // Return the IDs
        return array_values($latest);
    }

    public function pingsById(array $ids): array
    {
        return array_intersect_key($this->pings, array_flip($ids));
    }

    public function prunePings(int $projectId, int $keep): void
    {
        // Get the project's ping IDs, newest first
        $ids = array_keys(array_filter($this->pings, static fn($p) => $p['projectId'] === $projectId));
        rsort($ids);

        // Delete all but the newest
        foreach (array_slice($ids, $keep) as $id) {
            unset($this->pings[$id]);
        }
    }

}
