<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\core\SecurityString;
use PHPUnit\Framework\TestCase;

/**
 * Generating, validating and comparing security strings.
 */
class SecurityStringTest extends TestCase
{

    public function testGeneratedStringsHaveTheRightShape(): void
    {
        $string = SecurityString::generate();

        $this->assertSame(SecurityString::LENGTH, strlen($string));
        $this->assertMatchesRegularExpression('/^[a-z0-9]+$/', $string);
        $this->assertTrue(SecurityString::isValid($string));
    }

    public function testGeneratedStringsDiffer(): void
    {
        $strings = array_map(static fn() => SecurityString::generate(), range(1, 50));

        $this->assertCount(50, array_unique($strings));
    }

    public function testTheCharacterSetIsLowercaseAndDigits(): void
    {
        $this->assertSame(36, strlen(SecurityString::CHARACTERS));
        $this->assertSame(36, count(array_unique(str_split(SecurityString::CHARACTERS))));
        $this->assertMatchesRegularExpression('/^[a-z0-9]+$/', SecurityString::CHARACTERS);
    }

    public function testValidStringsNeedSixteenLowercaseLettersOrDigits(): void
    {
        $this->assertTrue(SecurityString::isValid('a7b59z1g6r0p3q8x'));
        $this->assertTrue(SecurityString::isValid('  a7b59z1g6r0p3q8x  '));
        $this->assertFalse(SecurityString::isValid('a7b59z1g6r0p3q8'));
        $this->assertFalse(SecurityString::isValid('A7B59Z1G6R0P3Q8X'));
        $this->assertFalse(SecurityString::isValid('a7b59z1g 6r0p3q8x'));
        $this->assertFalse(SecurityString::isValid('a7b59z1g-6r0p3q8x'));
        $this->assertFalse(SecurityString::isValid(str_repeat('a', 256)));
        $this->assertFalse(SecurityString::isValid(null));
    }

    public function testMatchingIsExactAndNeverMatchesBlank(): void
    {
        $this->assertTrue(SecurityString::matches('abc123', 'abc123'));
        $this->assertTrue(SecurityString::matches(' abc123 ', 'abc123'));
        $this->assertFalse(SecurityString::matches('abc123', 'abc124'));
        $this->assertFalse(SecurityString::matches('abc123', null));
        $this->assertFalse(SecurityString::matches('', ''));
        $this->assertFalse(SecurityString::matches(null, null));
    }

    public function testAnUnsetEnvVarResolvesToNothing(): void
    {
        // Craft hands back "$NAME" unchanged when the env var doesn't exist.
        $this->assertNull(SecurityString::resolve('$PROJECT_MONITOR_SECURITY_STRING', '$PROJECT_MONITOR_SECURITY_STRING'));
        $this->assertNull(SecurityString::resolve('$PROJECT_MONITOR_SECURITY_STRING', null));
        $this->assertNull(SecurityString::resolve('', ''));
    }

    public function testASetEnvVarOrLiteralResolvesToItsValue(): void
    {
        $this->assertSame('abc123', SecurityString::resolve('$PROJECT_MONITOR_SECURITY_STRING', 'abc123'));
        $this->assertSame('abc123', SecurityString::resolve('abc123', 'abc123'));
        $this->assertSame('abc123', SecurityString::resolve('abc123', ' abc123 '));
    }

}
