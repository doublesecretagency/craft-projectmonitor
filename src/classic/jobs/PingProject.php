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

namespace doublesecretagency\projectmonitor\classic\jobs;

use craft\queue\BaseJob;
use doublesecretagency\projectmonitor\ProjectMonitor;

/**
 * Pings a project and stores the answer, on Craft 4 and 5.
 *
 * @since 1.0.0
 */
class PingProject extends BaseJob
{

    /**
     * @var int ID of the ping to send.
     */
    public int $pingId;

    /**
     * @inheritdoc
     */
    public function execute($queue): void
    {
        ProjectMonitor::getInstance()->getMonitor()->runPing($this->pingId);
    }

    /**
     * @inheritdoc
     */
    protected function defaultDescription(): ?string
    {
        return \Craft::t('project-monitor', 'Pinging a project');
    }

}
