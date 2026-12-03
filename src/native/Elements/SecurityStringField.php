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
use CraftCms\Cms\Ui\Nodes\MarkdownContent;
use doublesecretagency\projectmonitor\core\SecurityString;

use function CraftCms\Cms\t;

/**
 * The security string input, with a "Generate random string" action, on Craft 6.
 *
 * Craft 6 has no hook for a button beside an input, so the action lives in the field's menu.
 * It fires a window event, which `src/templates/_assets/generate-native.js` answers.
 *
 * @since 1.0.0
 */
class SecurityStringField extends TextField
{

    /**
     * @var string Window event the action fires.
     */
    public const string EVENT = 'project-monitor:generate';

    /**
     * This site's own project uses this site's own setting, so it shows a note instead.
     */
    public function uiNode(FieldLayoutElementContext $context): ?Node
    {
        // If it's this site's own project, explain instead
        if ($context->element && !empty($context->element->isSelf)) {
            return MarkdownContent::make(
                'project-monitor-self-note',
                t('This is this site’s own project. Its pings use the security string in this site’s Project Monitor settings.', category: 'project-monitor'),
            );
        }

        // Run parent method
        return parent::uiNode($context);
    }

    /**
     * Add "Generate random string" to the field's menu.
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
            'label' => t('Generate random string', category: 'project-monitor'),
            'action' => [
                'type' => 'event',
                'name' => self::EVENT,
                'detail' => [
                    'attribute' => $this->attribute(),
                    'characters' => SecurityString::CHARACTERS,
                    'length' => SecurityString::LENGTH,
                    'confirm' => t('Replace the current security string? The site will need the new one too.', category: 'project-monitor'),
                ],
            ],
        ];

        // Return the menu items
        return $items;
    }

}
