<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\core\AccessKey;
use PHPUnit\Framework\TestCase;

/**
 * Generating, validating and comparing access keys.
 */
class AccessKeyTest extends TestCase
{

    public function testGeneratedStringsHaveTheRightShape(): void
    {
        $string = AccessKey::generate();

        $this->assertSame(AccessKey::LENGTH, strlen($string));
        $this->assertMatchesRegularExpression('/^[a-z0-9]+$/', $string);
        $this->assertTrue(AccessKey::isValid($string));
    }

    public function testGeneratedStringsDiffer(): void
    {
        $strings = array_map(static fn() => AccessKey::generate(), range(1, 50));

        $this->assertCount(50, array_unique($strings));
    }

    public function testTheCharacterSetIsLowercaseAndDigits(): void
    {
        $this->assertSame(36, strlen(AccessKey::CHARACTERS));
        $this->assertSame(36, count(array_unique(str_split(AccessKey::CHARACTERS))));
        $this->assertMatchesRegularExpression('/^[a-z0-9]+$/', AccessKey::CHARACTERS);
    }

    public function testValidStringsNeedSixteenLowercaseLettersOrDigits(): void
    {
        $this->assertTrue(AccessKey::isValid('a7b59z1g6r0p3q8x'));
        $this->assertTrue(AccessKey::isValid('  a7b59z1g6r0p3q8x  '));
        $this->assertFalse(AccessKey::isValid('a7b59z1g6r0p3q8'));
        $this->assertFalse(AccessKey::isValid('A7B59Z1G6R0P3Q8X'));
        $this->assertFalse(AccessKey::isValid('a7b59z1g 6r0p3q8x'));
        $this->assertFalse(AccessKey::isValid('a7b59z1g-6r0p3q8x'));
        $this->assertFalse(AccessKey::isValid(str_repeat('a', 256)));
        $this->assertFalse(AccessKey::isValid(null));
    }

    public function testMatchingIsExactAndNeverMatchesBlank(): void
    {
        $this->assertTrue(AccessKey::matches('abc123', 'abc123'));
        $this->assertTrue(AccessKey::matches(' abc123 ', 'abc123'));
        $this->assertFalse(AccessKey::matches('abc123', 'abc124'));
        $this->assertFalse(AccessKey::matches('abc123', null));
        $this->assertFalse(AccessKey::matches('', ''));
        $this->assertFalse(AccessKey::matches(null, null));
    }

    public function testAnUnsetEnvVarResolvesToNothing(): void
    {
        // Craft hands back "$NAME" unchanged when the env var doesn't exist.
        $this->assertNull(AccessKey::resolve('$PROJECTMONITOR_ACCESSKEY', '$PROJECTMONITOR_ACCESSKEY'));
        $this->assertNull(AccessKey::resolve('$PROJECTMONITOR_ACCESSKEY', null));
        $this->assertNull(AccessKey::resolve('', ''));
    }

    public function testASetEnvVarOrLiteralResolvesToItsValue(): void
    {
        $this->assertSame('abc123', AccessKey::resolve('$PROJECTMONITOR_ACCESSKEY', 'abc123'));
        $this->assertSame('abc123', AccessKey::resolve('abc123', 'abc123'));
        $this->assertSame('abc123', AccessKey::resolve('abc123', ' abc123 '));
    }

}
