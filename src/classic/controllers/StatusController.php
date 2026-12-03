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

use craft\web\Controller;
use doublesecretagency\projectmonitor\classic\Health;
use doublesecretagency\projectmonitor\core\Pings;
use doublesecretagency\projectmonitor\core\Reply;
use doublesecretagency\projectmonitor\ProjectMonitor;
use yii\web\Response;

/**
 * Answers pings with this site's health report, on Craft 4 and 5.
 *
 * @since 1.0.0
 */
class StatusController extends Controller
{

    /**
     * @inheritdoc
     */
    protected array|bool|int $allowAnonymous = ['index'];

    /**
     * @inheritdoc
     */
    public $enableCsrfValidation = false;

    /**
     * Report this site's health as JSON.
     *
     * @return Response
     */
    public function actionIndex(): Response
    {
        // Get the plugin
        $plugin = ProjectMonitor::getInstance();

        // Check whether the ping gets an answer
        $refusal = Reply::check(
            $plugin->getSettings()->replyToProjectMonitorPings,
            $plugin->getOwnSecurityString(),
            $this->request->getHeaders()->get(Pings::HEADER)
        );

        // Get the error or the health report
        $response = $this->asJson($refusal ? ['error' => $refusal['error']] : Health::compile());

        // If refused, set the status code
        if ($refusal) {
            $response->setStatusCode($refusal['status']);
        }

        // Never cache the answer
        $response->getHeaders()->set('Cache-Control', 'no-store');

        // Return the answer
        return $response;
    }

}
