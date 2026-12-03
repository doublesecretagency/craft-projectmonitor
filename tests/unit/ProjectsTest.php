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
        $columns = Projects::normalize(['name' => '  Acme  ', 'url' => ' https://acme.com ', 'securityString' => ' abcdefghijklmnop ', 'enabled' => '1']);

        $this->assertSame(['name' => 'Acme', 'url' => 'https://acme.com', 'securityString' => 'abcdefghijklmnop', 'enabled' => true], $columns);
    }

    public function testABlankStringIsStoredAsNull(): void
    {
        $this->assertNull(Projects::normalize(['securityString' => '   '])['securityString']);
    }

    public function testAMissingCheckboxMeansDisabled(): void
    {
        $this->assertFalse(Projects::normalize(['enabled' => ''])['enabled']);
        $this->assertFalse(Projects::normalize([])['enabled']);
    }

    public function testThisSitesProjectNeverStoresAString(): void
    {
        // Its pings use this site's own setting, so a posted string is ignored.
        $this->assertNull(Projects::normalize(['securityString' => 'abcdefghijklmnop'], true)['securityString']);
    }

    public function testAValidProjectHasNoErrors(): void
    {
        $this->assertSame([], Projects::validate(Projects::normalize(['name' => 'Acme', 'url' => 'www.acme.com', 'securityString' => 'abcdefghijklmnop'])));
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
        $errors = Projects::validate(Projects::normalize(['name' => 'A', 'url' => 'a.com', 'securityString' => 'Short']));

        $this->assertSame(['securityString'], array_keys($errors));
        $this->assertStringContainsString('{min}', $errors['securityString']);
    }

    public function testAnOverlongNameIsFlagged(): void
    {
        $this->assertArrayHasKey('name', Projects::validate(Projects::normalize(['name' => str_repeat('a', 256), 'url' => 'a.com'])));
    }

}
