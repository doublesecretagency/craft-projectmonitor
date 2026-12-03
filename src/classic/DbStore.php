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
use craft\base\Element;
use craft\db\Query;
use craft\helpers\Db;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\elements\Project;

/**
 * Reads and writes the plugin's tables, on Craft 4 and 5.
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
        // Get every project, in structure order
        $query = Project::find()->status($enabledOnly ? Element::STATUS_ENABLED : null);

        // Return them as plain arrays
        return array_map([$this, '_project'], $query->all());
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
        return array_map([$this, '_project'], Project::find()->id($ids)->status(null)->all());
    }

    /**
     * @inheritdoc
     */
    public function project(int $id): ?array
    {
        // Get the project
        $project = Project::find()->id($id)->status(null)->one();

        // Return it, if found
        return ($project ? $this->_project($project) : null);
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
        $this->_apply($project, $columns);

        // Save it
        Craft::$app->getElements()->saveElement($project, false);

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

        // If missing, bail
        if (!$project) {
            return;
        }

        // Update and save it
        $this->_apply($project, $columns);
        Craft::$app->getElements()->saveElement($project, false);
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
            Craft::$app->getElements()->deleteElement($project);
        }
    }

    /**
     * @inheritdoc
     */
    public function insertPing(array $columns): int
    {
        return $this->_insert(Store::PINGS, $columns);
    }

    /**
     * @inheritdoc
     */
    public function updatePing(int $id, array $columns): void
    {
        Db::update($this->_table(Store::PINGS), $columns, ['id' => $id]);
    }

    /**
     * @inheritdoc
     */
    public function ping(int $id): ?array
    {
        // Get the ping
        $row = (new Query())
            ->from($this->_table(Store::PINGS))
            ->where(['id' => $id])
            ->one();

        // Return the ping, if found
        return ($row ?: null);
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

        // Get the ID of each project's latest ping
        $query = (new Query())
            ->select(['MAX([[id]])'])
            ->from($this->_table(Store::PINGS))
            ->where(['projectId' => $projectIds])
            ->groupBy('projectId');

        // If filtering by status, add it
        if ($status) {
            $query->andWhere(['status' => $status]);
        }

        // Return the IDs
        return array_map('intval', $query->column());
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
        return (new Query())
            ->from($this->_table(Store::PINGS))
            ->where(['id' => $ids])
            ->indexBy('id')
            ->all();
    }

    /**
     * @inheritdoc
     */
    public function prunePings(int $projectId, int $keep): void
    {
        // Get the IDs of the pings to keep
        $keepIds = (new Query())
            ->select('id')
            ->from($this->_table(Store::PINGS))
            ->where(['projectId' => $projectId])
            ->orderBy(['id' => SORT_DESC])
            ->limit($keep)
            ->column();

        // Delete everything else
        Db::delete($this->_table(Store::PINGS), [
            'and',
            ['projectId' => $projectId],
            ['not', ['id' => $keepIds]],
        ]);
    }

    // ========================================================================= //

    /**
     * Get the prefixed name of a table.
     *
     * @param string $table
     * @return string
     */
    private function _table(string $table): string
    {
        return "{{%{$table}}}";
    }

    /**
     * Convert a project into the plain array the shared code expects.
     *
     * @param Project $project
     * @return array
     */
    private function _project(Project $project): array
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
     *
     * @param Project $project
     * @param array $columns
     * @return void
     */
    private function _apply(Project $project, array $columns): void
    {
        // Map each column to its attribute
        $map = ['name' => 'title', 'url' => 'projectUrl', 'securityString' => 'securityString', 'isSelf' => 'isSelf', 'enabled' => 'enabled'];

        // Loop through each column
        foreach ($map as $column => $attribute) {
            // If set, copy it over
            if (array_key_exists($column, $columns)) {
                $project->$attribute = $columns[$column];
            }
        }
    }

    /**
     * Insert a row and return its ID.
     *
     * @param string $table
     * @param array $columns
     * @return int
     */
    private function _insert(string $table, array $columns): int
    {
        // Insert the row
        Db::insert($this->_table($table), $columns);

        // Return its ID
        return (int) Craft::$app->getDb()->getLastInsertID();
    }

}
