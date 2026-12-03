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

use CraftCms\Cms\Queue\Job;
use doublesecretagency\projectmonitor\ProjectMonitor;

use function CraftCms\Cms\t;

/**
 * Pings a project and stores the answer, on Craft 6.
 *
 * @since 1.0.0
 */
class PingProject extends Job
{

    /**
     * @param int $pingId ID of the ping to send.
     */
    public function __construct(
        public int $pingId,
    ) {
        parent::__construct();
    }

    /**
     * Send the ping.
     *
     * @return void
     */
    public function handle(): void
    {
        ProjectMonitor::getInstance()->getMonitor()->runPing($this->pingId);
    }

    /**
     * @inheritdoc
     */
    protected function defaultDescription(): string
    {
        return t('Pinging a project', category: 'project-monitor');
    }

}
