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

use Closure;
use doublesecretagency\projectmonitor\ProjectMonitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps Craft's own element screens for projects behind Pro and Manage projects, on Craft 6.
 *
 * @since 1.0.0
 */
class RequirePro
{

    /**
     * Refuse the request unless Pro is active and the user may manage projects.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Require Pro, access to the plugin, and permission to manage projects
        // (the index can export every attribute, security strings included)
        abort_unless(ProjectMonitor::getInstance()->isPro(), 403, 'Project Monitor Pro is required.');
        abort_unless(Gate::allows('accessPlugin-project-monitor'), 403);
        abort_unless(Gate::allows(ProjectMonitor::PERMISSION_MANAGE), 403);

        // Carry on
        return $next($request);
    }

}
