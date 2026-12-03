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

namespace doublesecretagency\projectmonitor\native\Elements;

use CraftCms\Cms\Element\Queries\ElementQuery;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\elements\Project;

/**
 * Finds projects, on Craft 6.
 *
 * @since 1.0.0
 */
class ProjectQuery extends ElementQuery
{

    /**
     * @inheritdoc
     */
    protected string $table = Store::PROJECTS;

    /**
     * @param array $config
     */
    public function __construct(array $config = [])
    {
        // Run parent constructor
        parent::__construct(Project::class, $config);

        // Select the projects table's own columns, which the defaults leave out
        $table = Store::PROJECTS;
        $this->query->addSelect([
            "{$table}.projectUrl as projectUrl",
            "{$table}.securityString as securityString",
            "{$table}.isSelf as isSelf",
        ]);

        // Order by the structure
        $this->structureId(Project::structureId());
    }

    /**
     * Narrow to this site's own project, or to every other one.
     *
     * @param bool|null $value
     * @return static
     */
    public function isSelf(?bool $value = true): static
    {
        // If not filtering, bail
        if (null === $value) {
            return $this;
        }

        // Filter by the column
        $this->query->where(Store::PROJECTS.'.isSelf', $value);

        // Return the query
        return $this;
    }

}
