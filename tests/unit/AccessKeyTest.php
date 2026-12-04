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

        $this->assertSame(32, strlen($string));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+$/', $string);
        $this->assertTrue(AccessKey::isValid($string));
    }

    public function testGeneratedStringsDiffer(): void
    {
        $strings = array_map(static fn() => AccessKey::generate(), range(1, 50));

        $this->assertCount(50, array_unique($strings));
    }

    public function testTheCharacterSetIsLettersOfBothCasesAndDigits(): void
    {
        $this->assertSame(62, strlen(AccessKey::CHARACTERS));
        $this->assertSame(62, count(array_unique(str_split(AccessKey::CHARACTERS))));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+$/', AccessKey::CHARACTERS);
    }

    /**
     * New keys are exactly 32 letters (either case) and digits (Lindsey, 2026-12-04).
     */
    public function testAGeneratedShapeIsExactly32MixedCaseCharacters(): void
    {
        $this->assertTrue(AccessKey::isValid('Xk3pQ9vT2mL8rB4nW7cZ1yH6sD0fJ5aE'));
        $this->assertFalse(AccessKey::isValid('Xk3pQ9vT2mL8rB4nW7cZ1yH6sD0fJ5a'));
        $this->assertFalse(AccessKey::isValid('Xk3pQ9vT2mL8rB4nW7cZ1yH6sD0fJ5aEe'));
        $this->assertFalse(AccessKey::isValid('Xk3pQ9vT2mL8rB4nW7cZ1yH6sD0fJ5a!'));
    }

    /**
     * Older keys (16+ lowercase letters and digits) keep working until regenerated (Lindsey, 2026-12-04).
     */
    public function testOlderLowercaseKeysStillCount(): void
    {
        $this->assertTrue(AccessKey::isValid(str_repeat('a1', 16)));
        $this->assertTrue(AccessKey::isValid('a7b59z1g6r0p3q8x'));
        $this->assertFalse(AccessKey::isValid('A7b59z1g6r0p3q8x'));
    }

    public function testTheWidgetHasLabelledCopyAndRegenerateButtons(): void
    {
        $labels = ['copy' => 'Copy access key', 'copied' => 'Copied', 'regenerate' => 'Regenerate access key', 'confirm' => 'Replace?'];
        $html = AccessKey::widgetHtml('Xk3pQ9vT2mL8rB4nW7cZ1yH6sD0fJ5aE', $labels, '<input type="hidden" name="accessKey">');

        $this->assertStringContainsString('<code class="pm-key-value" data-pm-key-value>Xk3pQ9vT2mL8rB4nW7cZ1yH6sD0fJ5aE</code>', $html);
        $this->assertStringContainsString('data-pm-key-copy aria-label="Copy access key"', $html);
        $this->assertStringContainsString('data-pm-key-regenerate aria-label="Regenerate access key"', $html);
        $this->assertStringContainsString('type="button"', $html);
        $this->assertStringContainsString('data-length="32"', $html);
        $this->assertStringContainsString('<input type="hidden" name="accessKey">', $html);
        $this->assertStringNotContainsString('type="text"', $html);
    }

    public function testTheWidgetCanDropEitherButtonAndEscapesTheKey(): void
    {
        $labels = ['copy' => 'C', 'copied' => 'D', 'regenerate' => 'R', 'confirm' => 'Q'];

        $none = AccessKey::widgetHtml('Set', $labels, '', false, false);
        $this->assertStringNotContainsString('<button', $none);

        $copyOnly = AccessKey::widgetHtml('Set', $labels, '', true, false);
        $this->assertStringContainsString('data-pm-key-copy', $copyOnly);
        $this->assertStringNotContainsString('data-pm-key-regenerate', $copyOnly);

        $this->assertStringContainsString('&lt;b&gt;', AccessKey::widgetHtml('<b>', $labels));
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
