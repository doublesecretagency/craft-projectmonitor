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

namespace doublesecretagency\projectmonitor\classic\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use craft\web\View;
use doublesecretagency\projectmonitor\ProjectMonitor;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

/**
 * Runs the monitor screen and its pings, on Craft 4 and 5.
 *
 * @since 1.0.0
 */
class MonitorController extends Controller
{

    /**
     * @inheritdoc
     */
    public function beforeAction($action): bool
    {
        // If not Pro, bail
        if (!ProjectMonitor::getInstance()->isPro()) {
            throw new ForbiddenHttpException('Project Monitor Pro is required.');
        }

        // Require access to the plugin
        $this->requirePermission('accessPlugin-project-monitor');

        // Run parent method
        return parent::beforeAction($action);
    }

    /**
     * Show every project and its latest health report.
     *
     * @return Response
     */
    public function actionIndex(): Response
    {
        // Get the plugin
        $plugin = ProjectMonitor::getInstance();

        // Get every enabled project
        $projects = $plugin->getMonitor()->getStore()->projects(true);

        // Return the monitor screen
        return $this->renderTemplate('project-monitor/index', [
            'pluginName'  => $plugin->getDisplayName(),
            'rows'        => $this->_rows($projects),
            'urls'        => $plugin->getMonitorUrls(),
            'canManage'   => $this->_canManage(),
            'projectsUrl' => UrlHelper::cpUrl('project-monitor/projects'),
        ]);
    }

    /**
     * Queue a ping of a single project.
     *
     * @return Response
     * @throws BadRequestHttpException
     */
    public function actionPing(): Response
    {
        // Validate the request
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        // Get the monitor
        $monitor = ProjectMonitor::getInstance()->getMonitor();

        // Get the project
        $project = $monitor->getStore()->project((int) $this->request->getRequiredBodyParam('projectId'));

        // If not found, bail
        if (!$project) {
            throw new BadRequestHttpException('Project not found.');
        }

        // If it's this site's own project, free the session while the report is built
        if (!empty($project['isSelf'])) {
            Craft::$app->getSession()->close();
        }

        // Queue the ping
        $monitor->queuePing($project);

        // Return the refreshed row
        return $this->asJson(['rows' => $this->_renderRows([$project])]);
    }

    /**
     * Queue a ping of every enabled project which can be pinged.
     *
     * @return Response
     * @throws BadRequestHttpException
     */
    public function actionPingAll(): Response
    {
        // Validate the request
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        // Get the monitor
        $monitor = ProjectMonitor::getInstance()->getMonitor();

        // Get every enabled project
        $projects = $monitor->getStore()->projects(true);

        // If this site's own project is among them, free the session while its report is built
        if (array_filter(array_column($projects, 'isSelf'))) {
            Craft::$app->getSession()->close();
        }

        // Initialize the list of pinged projects
        $pinged = [];

        // Loop through each enabled project
        foreach ($projects as $project) {

            // If it can't be pinged, skip
            if (!$monitor->canPing($project)) {
                continue;
            }

            // Queue the ping
            $monitor->queuePing($project);

            // Add it to the list
            $pinged[] = $project;

        }

        // Return the refreshed rows
        return $this->asJson(['rows' => $this->_renderRows($pinged)]);
    }

    /**
     * Get the current rows of a set of projects, while their pings run.
     *
     * @return Response
     * @throws BadRequestHttpException
     */
    public function actionStatus(): Response
    {
        // Validate the request
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        // Get the requested IDs
        $ids = array_values(array_filter(array_map('intval', (array) $this->request->getRequiredBodyParam('projectIds'))));

        // Get the matching projects
        $projects = ProjectMonitor::getInstance()->getMonitor()->getStore()->projectsById($ids);

        // Return the refreshed rows
        return $this->asJson(['rows' => $this->_renderRows($projects)]);
    }

    // ========================================================================= //

    /**
     * Whether the current user can manage projects.
     *
     * @return bool
     */
    private function _canManage(): bool
    {
        // Get the current user
        $user = Craft::$app->getUser();

        // Return whether they may manage projects
        return ($user->getIsAdmin() || $user->checkPermission(ProjectMonitor::PERMISSION_MANAGE));
    }

    /**
     * Get everything the table shows for a set of projects.
     *
     * @param array[] $projects
     * @return array
     */
    private function _rows(array $projects): array
    {
        // Whether the user can manage projects
        $canManage = $this->_canManage();

        // Return the rows
        return ProjectMonitor::getInstance()->getMonitor()->rows($projects, static function (int $id) use ($canManage) {
            return ($canManage ? UrlHelper::cpUrl("project-monitor/projects/{$id}") : null);
        });
    }

    /**
     * Render the table rows of a set of projects.
     *
     * @param array[] $projects
     * @return array Rendered HTML, keyed by project ID.
     */
    private function _renderRows(array $projects): array
    {
        // Initialize the rendered rows
        $html = [];

        // Loop through each row
        foreach ($this->_rows($projects) as $row) {
            // Render it
            $html[$row['project']['id']] = $this->getView()->renderTemplate('project-monitor/_project', ['row' => $row], View::TEMPLATE_MODE_CP);
        }

        // Return the rendered rows
        return $html;
    }

}
