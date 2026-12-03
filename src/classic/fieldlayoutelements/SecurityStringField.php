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
use craft\helpers\Html;
use doublesecretagency\projectmonitor\core\SecurityString;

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
        // This site's own project uses this site's own setting
        if ($element && !empty($element->isSelf)) {
            return Html::tag('div', Html::tag('p', Html::encode(Craft::t('project-monitor', 'This is this site’s own project. Its pings use the security string in this site’s Project Monitor settings.')), ['class' => 'light']), ['class' => 'field']);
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
     * The script which fills the input with a new string, shared with Craft 6.
     *
     * @return string
     */
    public static function script(): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/templates/_assets/generate.js');
    }

}
