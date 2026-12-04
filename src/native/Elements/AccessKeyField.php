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

namespace doublesecretagency\projectmonitor\native\Elements;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\FieldLayout\FieldLayoutElementContext;
use CraftCms\Cms\FieldLayout\LayoutElements\TextField;
use CraftCms\Cms\Ui\Contracts\Node;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Enums\ControlMode;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\Group;
use CraftCms\Cms\Ui\Nodes\TemplateContent;
use doublesecretagency\projectmonitor\core\AccessKey;
use doublesecretagency\projectmonitor\elements\Project;
use doublesecretagency\projectmonitor\ProjectMonitor;

use function CraftCms\Cms\t;

/**
 * The access key, shown in a box with copy and regenerate buttons, on Craft 6. It can be moved around the field layout, but never removed.
 *
 * Craft's own field stays underneath (its input hidden) so the form still sends the key.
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
    public function __construct($config = [])
    {
        // These are fixed, whatever a saved layout says
        unset($config['mandatory'], $config['attribute']);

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
        unset($fields['mandatory'], $fields['attribute']);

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
        return t('Access Key', category: 'project-monitor');
    }

    /**
     * @inheritdoc
     */
    protected function defaultInstructions(?ElementInterface $element = null, bool $static = false): ?string
    {
        return t('Copy this key into the monitored site’s `.env` file, as `PROJECTMONITOR_ACCESSKEY`.', category: 'project-monitor');
    }

    /**
     * Hide the field on this site's own project, which doesn't need an access key.
     * A user without View access keys only sees whether one is set.
     */
    public function uiNode(FieldLayoutElementContext $context): ?Node
    {
        // Get the project
        $element = $context->element;

        // If it's this site's own project, show nothing
        if ($element && !empty($element->isSelf)) {
            return null;
        }

        // If the user can't see access keys, only say whether one is set
        if ($element && !Project::currentUserCan(ProjectMonitor::PERMISSION_VIEW_KEYS)) {
            return Field::make($this->label(), Text::make($this->attribute())
                ->value(trim((string) ($element->accessKey ?? '')) !== '' ? t('Set', category: 'project-monitor') : t('Missing', category: 'project-monitor'))
                ->mode(ControlMode::Disabled));
        }

        // If the project has no key yet, generate one
        if ($element && '' === trim((string) ($element->accessKey ?? ''))) {
            $element->accessKey = AccessKey::generate();
        }

        // Get Craft's own field, which carries the key
        $field = parent::uiNode($context);

        // Whether the key can be changed here
        $editable = (ControlMode::Editable === $context->mode);

        // Get the box
        $box = TemplateContent::make('pm-access-key-box', AccessKey::widgetHtml((string) ($element->accessKey ?? ''), static::labels(), '', true, $editable))->trusted();

        // Return the field, then the box
        return Group::make('pm-access-key', array_filter([$field, $box]));
    }

    /**
     * Get the box's translated text.
     *
     * @return array
     */
    public static function labels(): array
    {
        return [
            'copy' => t('Copy access key', category: 'project-monitor'),
            'copied' => t('Copied', category: 'project-monitor'),
            'regenerate' => t('Regenerate access key', category: 'project-monitor'),
            'confirm' => t('Replace this access key? The site will need the new one.', category: 'project-monitor'),
        ];
    }

}
