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

namespace doublesecretagency\projectmonitor\classic\fieldlayoutelements;

use Craft;
use craft\base\ElementInterface;
use craft\fieldlayoutelements\TextField;
use craft\helpers\Cp;
use craft\helpers\Html;
use doublesecretagency\projectmonitor\core\SecurityString;
use doublesecretagency\projectmonitor\elements\Project;
use doublesecretagency\projectmonitor\ProjectMonitor;

/**
 * The security string input, with a button which generates one, on Craft 4 and 5.
 *
 * @since 1.0.0
 */
class SecurityStringField extends TextField
{

    /**
     * @inheritdoc
     */
    public function formHtml(?ElementInterface $element = null, bool $static = false): ?string
    {
        // This site's own project doesn't need a security string
        if ($element && !empty($element->isSelf)) {
            return null;
        }

        // If the user can't see security strings, only say whether one is set
        if ($element && !Project::currentUserCan(ProjectMonitor::PERMISSION_VIEW_STRINGS)) {
            return Cp::fieldHtml(Html::textInput('', static::status($element), ['class' => 'text fullwidth', 'disabled' => true]), [
                'label' => $this->label(),
            ]);
        }

        // Run parent method
        return parent::formHtml($element, $static);
    }

    /**
     * @inheritdoc
     */
    protected function inputHtml(?ElementInterface $element = null, bool $static = false): ?string
    {
        // Get the text input
        $html = parent::inputHtml($element, $static);

        // If read-only, stop there
        if ($static) {
            return $html;
        }

        // Add the button
        $html .= Html::tag('div', Html::button(Craft::t('project-monitor', 'Generate random string'), [
            'class' => 'btn small',
            'data' => [
                'pm-generate' => true,
                'characters' => SecurityString::CHARACTERS,
                'length' => SecurityString::LENGTH,
                'confirm' => Craft::t('project-monitor', 'Replace the current security string? The site will need the new one too.'),
            ],
        ]), ['style' => 'margin-top: 7px;']);

        // Listen for clicks once per page
        Craft::$app->getView()->registerJs(static::script(), \yii\web\View::POS_END, 'project-monitor-generate');

        // Return the input and button
        return $html;
    }

    /**
     * Get whether a project's security string is set, in words.
     *
     * @param ElementInterface $element
     * @return string
     */
    public static function status(ElementInterface $element): string
    {
        return (trim((string) ($element->securityString ?? '')) !== '' ? Craft::t('project-monitor', 'Set') : Craft::t('project-monitor', 'Missing'));
    }

    /**
     * The script which fills the input with a new string, shared with Craft 6.
     *
     * @return string
     */
    public static function script(): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/templates/_assets/generate.js');
    }

}
