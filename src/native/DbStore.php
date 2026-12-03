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

use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Support\Facades\Elements;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\elements\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reads and writes the plugin's tables, on Craft 6.
 *
 * @since 1.0.0
 */
class DbStore implements Store
{

    /**
     * @inheritdoc
     */
    public function projects(bool $enabledOnly = false): array
    {
        return array_map(
            $this->toArray(...),
            Project::find()->status($enabledOnly ? Element::STATUS_ENABLED : null)->all(),
        );
    }

    /**
     * @inheritdoc
     */
    public function projectsById(array $ids): array
    {
        // If no IDs, bail
        if (!$ids) {
            return [];
        }

        // Return the matching projects, in structure order
        return array_map($this->toArray(...), Project::find()->id($ids)->status(null)->all());
    }

    /**
     * @inheritdoc
     */
    public function project(int $id): ?array
    {
        // Get the project
        $project = Project::find()->id($id)->status(null)->one();

        // Return it, if found
        return ($project ? $this->toArray($project) : null);
    }

    /**
     * @inheritdoc
     */
    public function hasSelf(): bool
    {
        return Project::find()->isSelf()->status(null)->exists();
    }

    /**
     * @inheritdoc
     */
    public function insertProject(array $columns): int
    {
        // Build the project
        $project = new Project();
        $this->apply($project, $columns);

        // Save it
        Elements::saveElement($project, false);

        // Return its ID
        return (int) $project->id;
    }

    /**
     * @inheritdoc
     */
    public function updateProject(int $id, array $columns): void
    {
        // Get the project
        $project = Project::find()->id($id)->status(null)->one();

        // If found, update and save it
        if ($project) {
            $this->apply($project, $columns);
            Elements::saveElement($project, false);
        }
    }

    /**
     * @inheritdoc
     */
    public function deleteProject(int $id): void
    {
        // Get the project
        $project = Project::find()->id($id)->status(null)->one();

        // If found, delete it
        if ($project) {
            Elements::deleteElement($project);
        }
    }

    /**
     * @inheritdoc
     */
    public function insertPing(array $columns): int
    {
        return $this->insert(Store::PINGS, $columns);
    }

    /**
     * @inheritdoc
     */
    public function updatePing(int $id, array $columns): void
    {
        DB::table(Store::PINGS)->where('id', $id)->update($columns + ['dateUpdated' => gmdate('Y-m-d H:i:s')]);
    }

    /**
     * @inheritdoc
     */
    public function ping(int $id): ?array
    {
        // Get the ping
        $row = DB::table(Store::PINGS)->where('id', $id)->first();

        // Return the ping, if found
        return ($row ? (array) $row : null);
    }

    /**
     * @inheritdoc
     */
    public function latestPingIds(array $projectIds, ?string $status = null): array
    {
        // If no projects, bail
        if (!$projectIds) {
            return [];
        }

        // Return the ID of each project's latest ping
        return DB::table(Store::PINGS)
            ->selectRaw('MAX(id) AS id')
            ->whereIn('projectId', $projectIds)
            ->when($status, fn ($query) => $query->where('status', $status))
            ->groupBy('projectId')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @inheritdoc
     */
    public function pingsById(array $ids): array
    {
        // If no IDs, bail
        if (!$ids) {
            return [];
        }

        // Return the pings, keyed by ID
        return DB::table(Store::PINGS)
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->id => (array) $row])
            ->all();
    }

    /**
     * @inheritdoc
     */
    public function prunePings(int $projectId, int $keep): void
    {
        // Get the IDs of the pings to keep
        $keepIds = DB::table(Store::PINGS)
            ->where('projectId', $projectId)
            ->orderByDesc('id')
            ->limit($keep)
            ->pluck('id')
            ->all();

        // Delete everything else
        DB::table(Store::PINGS)
            ->where('projectId', $projectId)
            ->whereNotIn('id', $keepIds)
            ->delete();
    }

    // ========================================================================= //

    /**
     * Convert a project into the plain array the shared code expects.
     */
    private function toArray(Project $project): array
    {
        return [
            'id' => (int) $project->id,
            'name' => (string) $project->title,
            'url' => (string) $project->projectUrl,
            'securityString' => $project->securityString,
            'isSelf' => (bool) $project->isSelf,
            'enabled' => (bool) $project->enabled,
        ];
    }

    /**
     * Copy plain columns onto a project.
     */
    private function apply(Project $project, array $columns): void
    {
        // Map each column to its attribute
        $map = ['name' => 'title', 'url' => 'projectUrl', 'securityString' => 'securityString', 'isSelf' => 'isSelf', 'enabled' => 'enabled'];

        // Copy each column which is set
        foreach ($map as $column => $attribute) {
            if (array_key_exists($column, $columns)) {
                $project->$attribute = $columns[$column];
            }
        }
    }

    /**
     * Insert a row, with its audit columns, and return its ID.
     *
     * @param string $table
     * @param array $columns
     * @return int
     */
    private function insert(string $table, array $columns): int
    {
        // Get the current time
        $now = gmdate('Y-m-d H:i:s');

        // Insert the row and return its ID
        return (int) DB::table($table)->insertGetId($columns + [
            'dateCreated' => $now,
            'dateUpdated' => $now,
            'uid'         => (string) Str::uuid(),
        ]);
    }

}
