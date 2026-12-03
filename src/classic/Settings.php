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

use craft\base\Model;

/**
 * Settings of Project Monitor, for Craft 4 and 5.
 *
 * @since 1.0.0
 */
class Settings extends Model
{

    /**
     * @var string|null This site's security string, or the env var which holds it.
     */
    public ?string $securityString = '$PROJECT_MONITOR_SECURITY_STRING';

    /**
     * @var bool Whether this site answers pings.
     */
    public bool $replyToProjectMonitorPings = true;

    /**
     * @var string|null Name shown in the CP nav, instead of "Project Monitor".
     */
    public ?string $pluginName = null;

    /**
     * @inheritdoc
     */
    protected function defineRules(): array
    {
        return [
            [['securityString', 'pluginName'], 'trim'],
            [['securityString', 'pluginName'], 'string', 'max' => 255],
            [['replyToProjectMonitorPings'], 'boolean'],
        ];
    }

}
