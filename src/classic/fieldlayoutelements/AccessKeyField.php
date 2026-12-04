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
use craft\web\View;
use doublesecretagency\projectmonitor\core\AccessKey;
use doublesecretagency\projectmonitor\elements\Project;
use doublesecretagency\projectmonitor\ProjectMonitor;

/**
 * The access key box, with copy and regenerate buttons, on Craft 4 and 5. It can be moved around the field layout, but never removed.
 *
 * @since 1.0.0
 */
class AccessKeyField extends TextField
{

    /**
     * @inheritdoc
     */
    public bool $mandatory = true;

    /**
     * @inheritdoc
     */
    public string $attribute = 'accessKey';

    /**
     * @inheritdoc
     */
    public string|array|null $class = 'code';

    /**
     * @inheritdoc
     */
    public function __construct($config = [])
    {
        // These are fixed, whatever a saved layout says
        unset($config['mandatory'], $config['attribute'], $config['class']);

        // Run parent constructor
        parent::__construct($config);
    }

    /**
     * @inheritdoc
     */
    public function fields(): array
    {
        // Get the parent fields
        $fields = parent::fields();

        // Leave the fixed ones out of the saved layout
        unset($fields['mandatory'], $fields['attribute'], $fields['class']);

        // Return the fields
        return $fields;
    }

    /**
     * This site's own project doesn't need an access key, so the field (and a tab holding only it) is left out.
     *
     * @inheritdoc
     */
    public function showInForm(?ElementInterface $element = null): bool
    {
        // If it's this site's own project, hide it
        if ($element && !empty($element->isSelf)) {
            return false;
        }

        // Run parent method
        return parent::showInForm($element);
    }

    /**
     * @inheritdoc
     */
    protected function defaultLabel(?ElementInterface $element = null, bool $static = false): ?string
    {
        return Craft::t('project-monitor', 'Access Key');
    }

    /**
     * @inheritdoc
     */
    protected function defaultInstructions(?ElementInterface $element = null, bool $static = false): ?string
    {
        return Craft::t('project-monitor', 'Copy this key into the monitored site’s `.env` file, as `PROJECTMONITOR_ACCESSKEY`.');
    }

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
            // Load the box's styles once per page
            Craft::$app->getView()->registerCss(file_get_contents(dirname(__DIR__, 2).'/templates/_assets/access-key.css'), [], 'project-monitor-access-key');

            // Return the box, with no buttons
            return Cp::fieldHtml(AccessKey::widgetHtml(static::status($element), static::labels(), '', false, false), [
                'label' => $this->label(),
            ]);
        }

        // Run parent method
        return parent::formHtml($element, $static);
    }

    /**
     * Show the key in a box with copy and regenerate buttons, instead of a text input.
     *
     * @inheritdoc
     */
    protected function inputHtml(?ElementInterface $element = null, bool $static = false): ?string
    {
        // Get the key
        $key = trim((string) ($element->accessKey ?? ''));

        // If the project has no key yet, generate one
        if ('' === $key) {
            $key = AccessKey::generate();
        }

        // Get the view
        $view = Craft::$app->getView();

        // Load the box's script and styles once per page
        $view->registerJs(file_get_contents(dirname(__DIR__, 2).'/templates/_assets/access-key.js'), View::POS_END, 'project-monitor-access-key');
        $view->registerCss(file_get_contents(dirname(__DIR__, 2).'/templates/_assets/access-key.css'), [], 'project-monitor-access-key');

        // If read-only, show the key with only the copy button
        if ($static) {
            return AccessKey::widgetHtml($key, static::labels(), '', true, false);
        }

        // Return the box, with the hidden input which carries the key
        return AccessKey::widgetHtml($key, static::labels(), Html::hiddenInput($this->attribute(), $key, ['data-pm-key-input' => true]));
    }

    /**
     * Get the box's translated text.
     *
     * @return array
     */
    public static function labels(): array
    {
        return [
            'copy' => Craft::t('project-monitor', 'Copy access key'),
            'copied' => Craft::t('project-monitor', 'Copied'),
            'regenerate' => Craft::t('project-monitor', 'Regenerate access key'),
            'confirm' => Craft::t('project-monitor', 'Replace this access key? The site will need the new one.'),
        ];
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

}
