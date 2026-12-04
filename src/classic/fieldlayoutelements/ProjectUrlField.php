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

/**
 * The project's URL input, on Craft 4 and 5. It can be moved around the field layout, but never removed.
 *
 * @since 1.0.0
 */
class ProjectUrlField extends TextField
{

    /**
     * @inheritdoc
     */
    public bool $mandatory = true;

    /**
     * @inheritdoc
     */
    public string $attribute = 'projectUrl';

    /**
     * @inheritdoc
     */
    public bool $required = true;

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
        unset($config['mandatory'], $config['attribute'], $config['required'], $config['class']);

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
        unset($fields['mandatory'], $fields['attribute'], $fields['required'], $fields['class']);

        // Return the fields
        return $fields;
    }

    /**
     * @inheritdoc
     */
    protected function defaultLabel(?ElementInterface $element = null, bool $static = false): ?string
    {
        return Craft::t('project-monitor', 'URL');
    }

    /**
     * @inheritdoc
     */
    protected function defaultInstructions(?ElementInterface $element = null, bool $static = false): ?string
    {
        return Craft::t('project-monitor', 'The site’s address, like `https://www.example.com`. Pings always use https.');
    }

}
