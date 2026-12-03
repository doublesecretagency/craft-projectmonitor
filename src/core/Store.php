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
 * Reads and writes the plugin's two tables.
 *
 * Each version of Craft has its own implementation, on its own database layer.
 * Every date in and out is a UTC string (`Y-m-d H:i:s`).
 *
 * @since 1.0.0
 */
interface Store
{

    /**
     * @var string Table which holds every project.
     */
    public const PROJECTS = 'projectmonitor_projects';

    /**
     * @var string Table which holds every ping.
     */
    public const PINGS = 'projectmonitor_pings';

    /**
     * @var string UID of the structure which orders the projects.
     */
    public const STRUCTURE_UID = '487ecf9b-a1d6-4b95-9a41-4e0e2b6c16bf';

    /**
     * Get every project, sorted by name.
     *
     * @param bool $enabledOnly Whether to skip disabled projects.
     * @return array[]
     */
    public function projects(bool $enabledOnly = false): array;

    /**
     * Get a set of projects by ID, sorted by name.
     *
     * @param int[] $ids
     * @return array[]
     */
    public function projectsById(array $ids): array;

    /**
     * Get a single project.
     *
     * @param int $id
     * @return array|null
     */
    public function project(int $id): ?array;

    /**
     * Whether a project for this site already exists.
     *
     * @return bool
     */
    public function hasSelf(): bool;

    /**
     * Add a project.
     *
     * @param array $columns
     * @return int ID of the new project.
     */
    public function insertProject(array $columns): int;

    /**
     * Update a project.
     *
     * @param int $id
     * @param array $columns
     * @return void
     */
    public function updateProject(int $id, array $columns): void;

    /**
     * Delete a project, and its pings with it.
     *
     * @param int $id
     * @return void
     */
    public function deleteProject(int $id): void;

    /**
     * Add a ping.
     *
     * @param array $columns
     * @return int ID of the new ping.
     */
    public function insertPing(array $columns): int;

    /**
     * Update a ping.
     *
     * @param int $id
     * @param array $columns
     * @return void
     */
    public function updatePing(int $id, array $columns): void;

    /**
     * Get a single raw ping.
     *
     * @param int $id
     * @return array|null
     */
    public function ping(int $id): ?array;

    /**
     * Get the ID of each project's latest ping.
     *
     * @param int[] $projectIds
     * @param string|null $status Only count pings with this status.
     * @return int[]
     */
    public function latestPingIds(array $projectIds, ?string $status = null): array;

    /**
     * Get a set of raw pings, keyed by ID.
     *
     * @param int[] $ids
     * @return array[]
     */
    public function pingsById(array $ids): array;

    /**
     * Delete all but a project's most recent pings.
     *
     * @param int $projectId
     * @param int $keep Number of pings to keep.
     * @return void
     */
    public function prunePings(int $projectId, int $keep): void;

}
