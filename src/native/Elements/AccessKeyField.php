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
use doublesecretagency\projectmonitor\core\AccessKey;
use doublesecretagency\projectmonitor\elements\Project;
use doublesecretagency\projectmonitor\ProjectMonitor;

use function CraftCms\Cms\t;

/**
 * The access key input, with a "Generate random key" action, on Craft 6.
 *
 * Craft 6 has no hook for a button beside an input, so the action lives in the field's menu.
 * It fires a window event, which `src/templates/_assets/generate-native.js` answers.
 *
 * @since 1.0.0
 */
class AccessKeyField extends TextField
{

    /**
     * @var string Window event the action fires.
     */
    public const string EVENT = 'project-monitor:generate';

    /**
     * Hide the field on this site's own project, which doesn't need an access key.
     * A user without View access keys only sees whether one is set.
     */
    public function uiNode(FieldLayoutElementContext $context): ?Node
    {
        // If it's this site's own project, show nothing
        if ($context->element && !empty($context->element->isSelf)) {
            return null;
        }

        // If the user can't see access keys, only say whether one is set
        if ($context->element && !Project::currentUserCan(ProjectMonitor::PERMISSION_VIEW_KEYS)) {
            return Field::make($this->label(), Text::make($this->attribute())
                ->value(trim((string) ($context->element->accessKey ?? '')) !== '' ? t('Set', category: 'project-monitor') : t('Missing', category: 'project-monitor'))
                ->mode(ControlMode::Disabled));
        }

        // Run parent method
        return parent::uiNode($context);
    }

    /**
     * Add "Generate random key" to the field's menu.
     */
    protected function actionMenuItems(?ElementInterface $element = null, bool $static = false): array
    {
        // Get the parent menu items
        $items = parent::actionMenuItems($element, $static);

        // If read-only, stop there
        if ($static) {
            return $items;
        }

        // Add the action
        $items[] = [
            'icon' => 'arrows-rotate',
            'label' => t('Generate random key', category: 'project-monitor'),
            'action' => [
                'type' => 'event',
                'name' => self::EVENT,
                'detail' => [
                    'attribute' => $this->attribute(),
                    'characters' => AccessKey::CHARACTERS,
                    'length' => AccessKey::LENGTH,
                    'confirm' => t('Replace the current access key? The site will need the new one too.', category: 'project-monitor'),
                ],
            ],
        ];

        // Return the menu items
        return $items;
    }

}
