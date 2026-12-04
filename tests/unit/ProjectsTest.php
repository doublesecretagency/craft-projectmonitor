<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\core\Projects;
use PHPUnit\Framework\TestCase;

/**
 * Tidying and validating a project before it's saved.
 */
class ProjectsTest extends TestCase
{

    public function testValuesAreTrimmedAndCast(): void
    {
        $columns = Projects::normalize(['name' => '  Acme  ', 'url' => ' https://acme.com ', 'accessKey' => ' abcdefghijklmnop ', 'enabled' => '1']);

        $this->assertSame(['name' => 'Acme', 'url' => 'https://acme.com', 'accessKey' => 'abcdefghijklmnop', 'enabled' => true], $columns);
    }

    public function testABlankStringIsStoredAsNull(): void
    {
        $this->assertNull(Projects::normalize(['accessKey' => '   '])['accessKey']);
    }

    public function testAMissingCheckboxMeansDisabled(): void
    {
        $this->assertFalse(Projects::normalize(['enabled' => ''])['enabled']);
        $this->assertFalse(Projects::normalize([])['enabled']);
    }

    public function testThisSitesProjectNeverStoresAString(): void
    {
        // Its pings use this site's own setting, so a posted string is ignored.
        $this->assertNull(Projects::normalize(['accessKey' => 'abcdefghijklmnop'], true)['accessKey']);
    }

    public function testAValidProjectHasNoErrors(): void
    {
        $this->assertSame([], Projects::validate(Projects::normalize(['name' => 'Acme', 'url' => 'www.acme.com', 'accessKey' => 'abcdefghijklmnop'])));
        $this->assertSame([], Projects::validate(Projects::normalize(['name' => 'Acme', 'url' => 'https://acme.com/'])));
    }

    public function testBlankNameAndUrlAreFlagged(): void
    {
        $errors = Projects::validate(Projects::normalize([]));

        $this->assertSame(['name', 'url'], array_keys($errors));
    }

    public function testAUrlWithSpacesOrJunkIsFlagged(): void
    {
        // "not a url!!" once passed, because only its first word was checked.
        $this->assertArrayHasKey('url', Projects::validate(Projects::normalize(['name' => 'A', 'url' => 'not a url!!'])));
        $this->assertArrayHasKey('url', Projects::validate(Projects::normalize(['name' => 'A', 'url' => 'bad!!'])));
    }

    public function testABadlyShapedStringIsFlagged(): void
    {
        $errors = Projects::validate(Projects::normalize(['name' => 'A', 'url' => 'a.com', 'accessKey' => 'Short']));

        $this->assertSame(['accessKey'], array_keys($errors));
        $this->assertStringContainsString('Regenerate', $errors['accessKey']);
    }

    public function testAnOverlongNameIsFlagged(): void
    {
        $this->assertArrayHasKey('name', Projects::validate(Projects::normalize(['name' => str_repeat('a', 256), 'url' => 'a.com'])));
    }

}
