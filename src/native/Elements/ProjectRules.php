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

use Closure;
use CraftCms\Cms\Element\Validation\ElementRules;
use doublesecretagency\projectmonitor\core\Projects;
use doublesecretagency\projectmonitor\core\SecurityString;
use doublesecretagency\projectmonitor\elements\Project;

use function CraftCms\Cms\t;

/**
 * Validates a project, on Craft 6, with the same rules as Craft 4 and 5.
 *
 * @property Project $subject
 *
 * @since 1.0.0
 */
class ProjectRules extends ElementRules
{

    /**
     * @inheritdoc
     */
    public function prepareForValidation(): void
    {
        // Run parent method
        parent::prepareForValidation();

        // Trim the posted values
        foreach (['projectUrl', 'securityString'] as $attribute) {
            if (is_string($this->subject->$attribute)) {
                $this->subject->$attribute = trim($this->subject->$attribute);
            }
        }
    }

    /**
     * @inheritdoc
     */
    public function rules(): array
    {
        // Get the parent rules
        $rules = parent::rules();

        // Only validate fully when the project is really being saved, never for a new draft
        $live = $this->inScenarios(self::SCENARIO_DEFAULT, self::SCENARIO_LIVE);

        // Validate each attribute with the shared rules. Rule keys can be set from a request, so `isSelf` stays out.
        $rules['projectUrl'] = [($live ? 'required' : 'nullable'), 'string', 'max:255', $this->sharedRule('projectUrl', 'url', $live)];
        $rules['securityString'] = ['nullable', 'string', 'max:255', $this->sharedRule('securityString', 'securityString', $live)];

        // Return the rules
        return $rules;
    }

    /**
     * Build a rule which runs the shared validation for one attribute.
     *
     * @param string $attribute
     * @param string $key The column the shared validation reports on.
     * @param bool $live Whether to validate at all.
     * @return Closure
     */
    private function sharedRule(string $attribute, string $key, bool $live): Closure
    {
        return function (string $name, mixed $value, Closure $fail) use ($key, $live): void {
            // If not really saving, bail
            if (!$live) {
                return;
            }

            // Get the errors from the shared rules
            $errors = Projects::validate(Projects::normalize([
                'name' => ($this->subject->title ?: '-'),
                'url' => $this->subject->projectUrl,
                'securityString' => $this->subject->securityString,
            ], (bool) $this->subject->isSelf));

            // If this attribute has an error, report it
            if (isset($errors[$key])) {
                $fail(t($errors[$key], ['min' => SecurityString::MIN_LENGTH], 'project-monitor'));
            }
        };
    }

}
