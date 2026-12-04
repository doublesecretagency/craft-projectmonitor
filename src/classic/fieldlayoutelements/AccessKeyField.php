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
use doublesecretagency\projectmonitor\core\AccessKey;
use doublesecretagency\projectmonitor\elements\Project;
use doublesecretagency\projectmonitor\ProjectMonitor;

/**
 * The access key input, with a button which generates one, on Craft 4 and 5.
 *
 * @since 1.0.0
 */
class AccessKeyField extends TextField
{

    /**
     * @inheritdoc
     */
    public function formHtml(?ElementInterface $element = null, bool $static = false): ?string
    {
        // This site's own project doesn't need an access key
        if ($element && !empty($element->isSelf)) {
            return null;
        }

        // If the user can't see access keys, only say whether one is set
        if ($element && !Project::currentUserCan(ProjectMonitor::PERMISSION_VIEW_KEYS)) {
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
        $html .= Html::tag('div', Html::button(Craft::t('project-monitor', 'Generate random key'), [
            'class' => 'btn small',
            'data' => [
                'pm-generate' => true,
                'characters' => AccessKey::CHARACTERS,
                'length' => AccessKey::LENGTH,
                'confirm' => Craft::t('project-monitor', 'Replace the current access key? The site will need the new one too.'),
            ],
        ]), ['style' => 'margin-top: 7px;']);

        // Listen for clicks once per page
        Craft::$app->getView()->registerJs(static::script(), \yii\web\View::POS_END, 'project-monitor-generate');

        // Return the input and button
        return $html;
    }

    /**
     * Get whether a project's access key is set, in words.
     *
     * @param ElementInterface $element
     * @return string
     */
    public static function status(ElementInterface $element): string
    {
        return (trim((string) ($element->accessKey ?? '')) !== '' ? Craft::t('project-monitor', 'Set') : Craft::t('project-monitor', 'Missing'));
    }

    /**
     * The script which fills the input with a new key, shared with Craft 6.
     *
     * @return string
     */
    public static function script(): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/templates/_assets/generate.js');
    }

}
