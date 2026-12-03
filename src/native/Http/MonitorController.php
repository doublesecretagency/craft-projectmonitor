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

use CraftCms\Cms\View\TemplateMode;
use doublesecretagency\projectmonitor\ProjectMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

use function CraftCms\Cms\cp_url;
use function CraftCms\Cms\pageTemplate;
use function CraftCms\Cms\template;

/**
 * Runs the monitor screen and its pings, on Craft 6.
 *
 * @since 1.0.0
 */
class MonitorController
{

    /**
     * Show every project and its latest health report.
     *
     * @return string
     */
    public function index(): string
    {
        // Check access
        $plugin = $this->plugin();

        // Return the monitor screen
        return pageTemplate('project-monitor/index', [
            'pluginName'  => $plugin->getDisplayName(),
            'rows'        => $this->rows($plugin->getMonitor()->getStore()->projects(true)),
            'urls'        => $plugin->getMonitorUrls(),
            'canManage'   => Gate::allows(ProjectMonitor::PERMISSION_MANAGE),
            'projectsUrl' => cp_url('project-monitor/projects'),
        ]);
    }

    /**
     * Queue a ping of a single project.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function ping(Request $request): JsonResponse
    {
        // Get the monitor
        $monitor = $this->plugin()->getMonitor();

        // Get the project
        $project = $monitor->getStore()->project((int) $request->input('projectId'));

        // If not found, bail
        abort_if(!$project, 400, 'Project not found.');

        // Queue the ping
        $monitor->queuePing($project);

        // Return the refreshed row
        return new JsonResponse(['rows' => $this->renderRows([$project])]);
    }

    /**
     * Queue a ping of every enabled project which can be pinged.
     *
     * @return JsonResponse
     */
    public function pingAll(): JsonResponse
    {
        // Get the monitor
        $monitor = $this->plugin()->getMonitor();

        // Get every enabled project which can be pinged
        $projects = array_values(array_filter($monitor->getStore()->projects(true), $monitor->canPing(...)));

        // Queue each ping
        array_map($monitor->queuePing(...), $projects);

        // Return the refreshed rows
        return new JsonResponse(['rows' => $this->renderRows($projects)]);
    }

    /**
     * Get the current rows of a set of projects, while their pings run.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function status(Request $request): JsonResponse
    {
        // Get the requested IDs
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('projectIds', []))));

        // Get the matching projects
        $projects = $this->plugin()->getMonitor()->getStore()->projectsById($ids);

        // Return the refreshed rows
        return new JsonResponse(['rows' => $this->renderRows($projects)]);
    }

    // ========================================================================= //

    /**
     * Get the plugin, once access is confirmed.
     *
     * @return ProjectMonitor
     */
    private function plugin(): ProjectMonitor
    {
        // Get the plugin
        $plugin = ProjectMonitor::getInstance();

        // Require Pro, and access to the plugin
        abort_unless($plugin->isPro(), 403, 'Project Monitor Pro is required.');
        abort_unless(Gate::allows('accessPlugin-project-monitor'), 403);

        // Return the plugin
        return $plugin;
    }

    /**
     * Get everything the table shows for a set of projects.
     *
     * @param array[] $projects
     * @return array
     */
    private function rows(array $projects): array
    {
        // Whether the user can manage projects
        $canManage = Gate::allows(ProjectMonitor::PERMISSION_MANAGE);

        // Return the rows
        return ProjectMonitor::getInstance()->getMonitor()->rows(
            $projects,
            static fn (int $id) => ($canManage ? cp_url("project-monitor/projects/{$id}") : null),
        );
    }

    /**
     * Render the table rows of a set of projects.
     *
     * @param array[] $projects
     * @return array Rendered HTML, keyed by project ID.
     */
    private function renderRows(array $projects): array
    {
        // Initialize the rendered rows
        $html = [];

        // Loop through each row
        foreach ($this->rows($projects) as $row) {
            // Render it
            $html[$row['project']['id']] = template('project-monitor/_project', ['row' => $row], TemplateMode::Cp);
        }

        // Return the rendered rows
        return $html;
    }

}
