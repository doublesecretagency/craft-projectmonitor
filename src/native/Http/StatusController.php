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

namespace doublesecretagency\projectmonitor\native\Http;

use doublesecretagency\projectmonitor\core\Pings;
use doublesecretagency\projectmonitor\core\Reply;
use doublesecretagency\projectmonitor\native\Health;
use doublesecretagency\projectmonitor\ProjectMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Answers pings with this site's health report, on Craft 6.
 *
 * @since 1.0.0
 */
class StatusController
{

    /**
     * Report this site's health as JSON.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function __invoke(Request $request): JsonResponse
    {
        // Get the plugin
        $plugin = ProjectMonitor::getInstance();

        // Check whether the ping gets an answer
        $refusal = Reply::check(
            $plugin->getSettings()->replyToProjectMonitorPings,
            $plugin->getOwnSecurityString(),
            $request->header(Pings::HEADER)
        );

        // Return the error or the health report, never cached
        return new JsonResponse(
            ($refusal ? ['error' => $refusal['error']] : Health::compile()),
            ($refusal['status'] ?? 200),
            ['Cache-Control' => 'no-store'],
            JSON_UNESCAPED_SLASHES
        );
    }

}
