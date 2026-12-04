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

namespace doublesecretagency\projectmonitor\core;

/**
 * Validates and tidies a project before it's saved.
 *
 * @since 1.0.0
 */
class Projects
{

    /**
     * @var string[] Fixed UIDs of the project edit form's tab and fields, the same on every request.
     */
    public const LAYOUT_UIDS = [
        'tab'        => '840bb41e-d1c3-420d-9f41-ee21b1c651ac',
        'title'      => '45147c55-983c-4f99-8fac-9f32d82c3395',
        'projectUrl' => '3b60eff1-a923-4ab7-8d9d-ac6a45787587',
        'accessKey'  => 'af77f81c-f38c-403b-8830-bea972cb795a',
    ];

    /**
     * @var string Project config path of the saved field layout, keyed by its UID.
     */
    public const LAYOUT_CONFIG_PATH = 'projectMonitor.fieldLayouts';

    /**
     * Tidy the posted values of a project.
     *
     * @param array $values
     * @param bool $isSelf Whether it's the project for this site.
     * @return array Columns, ready to save.
     */
    public static function normalize(array $values, bool $isSelf = false): array
    {
        // Get the access key, never for this site's own project
        $accessKey = ($isSelf ? '' : trim((string) ($values['accessKey'] ?? '')));

        // Return the tidy columns
        return [
            'name'           => trim((string) ($values['name'] ?? '')),
            'url'            => trim((string) ($values['url'] ?? '')),
            'accessKey' => ('' === $accessKey ? null : $accessKey),
            'enabled'        => (bool) ($values['enabled'] ?? false),
        ];
    }

    /**
     * Validate a project.
     *
     * @param array $columns The tidy columns.
     * @return array Untranslated error messages, keyed by column.
     */
    public static function validate(array $columns): array
    {
        // Initialize the errors
        $errors = [];

        // If there's no name, flag it
        if ('' === $columns['name']) {
            $errors['name'] = 'Name cannot be blank.';
        } elseif (mb_strlen($columns['name']) > 255) {
            $errors['name'] = 'Name is too long.';
        }

        // If there's no usable URL, flag it
        if ('' === $columns['url']) {
            $errors['url'] = 'URL cannot be blank.';
        } elseif (preg_match('/\s/', $columns['url']) || !Pings::host($columns['url']) || mb_strlen($columns['url']) > 255) {
            $errors['url'] = 'Enter a URL like https://www.example.com, or just the hostname.';
        }

        // If the access key has the wrong shape, flag it
        if (null !== $columns['accessKey'] && !AccessKey::isValid($columns['accessKey'])) {
            $errors['accessKey'] = 'This access key isn’t valid. Regenerate it to get a new one.';
        }

        // Return the errors
        return $errors;
    }

}
