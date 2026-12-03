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

namespace doublesecretagency\projectmonitor\classic\elements;

use craft\elements\db\ElementQuery;
use craft\helpers\Db;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\elements\Project;

/**
 * Finds projects, on Craft 4 and 5.
 *
 * @since 1.0.0
 *
 * @method Project[]|array all($db = null)
 * @method Project|array|null one($db = null)
 */
class ProjectQuery extends ElementQuery
{

    /**
     * @var bool|null Whether to find only (or never) this site's own project.
     */
    public ?bool $isSelf = null;

    /**
     * Narrow to this site's own project, or to every other one.
     *
     * @param bool|null $value
     * @return static
     */
    public function isSelf(?bool $value = true): static
    {
        $this->isSelf = $value;
        return $this;
    }

    /**
     * @inheritdoc
     */
    protected function beforePrepare(): bool
    {
        // Get the table
        $table = Store::PROJECTS;

        // Join the projects table
        $this->joinElementTable($table);

        // Select its columns
        $this->query->select([
            "{$table}.projectUrl",
            "{$table}.securityString",
            "{$table}.isSelf",
        ]);

        // If filtering by this site's own project
        if (null !== $this->isSelf) {
            $this->subQuery->andWhere(Db::parseBooleanParam("{$table}.isSelf", $this->isSelf));
        }

        // Order by the structure, unless told otherwise
        if (!$this->structureId) {
            $this->structureId = Project::structureId();
        }

        // Run parent method
        return parent::beforePrepare();
    }

}
