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

use craft\helpers\UrlHelper;
use craft\web\Controller;
use doublesecretagency\projectmonitor\elements\Project;
use doublesecretagency\projectmonitor\ProjectMonitor;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

/**
 * Shows the native element index of projects, on Craft 4 and 5.
 *
 * Editing goes through Craft's own `elements/edit`.
 *
 * @since 1.0.0
 */
class ProjectsController extends Controller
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

        // Require access to the plugin, and permission to manage projects
        // (the index can export every attribute, security strings included)
        $this->requirePermission('accessPlugin-project-monitor');
        $this->requirePermission(ProjectMonitor::PERMISSION_MANAGE);

        // Run parent method
        return parent::beforeAction($action);
    }

    /**
     * List every project.
     *
     * @return Response
     */
    public function actionIndex(): Response
    {
        return $this->renderTemplate('project-monitor/_classic/projects', [
            'pluginName' => ProjectMonitor::getInstance()->getDisplayName(),
            'monitorUrl' => UrlHelper::cpUrl('project-monitor'),
            'canManage' => Project::currentUserCanManage(),
        ]);
    }

}
