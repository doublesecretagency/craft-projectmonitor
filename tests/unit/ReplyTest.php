<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\core\Pings;
use doublesecretagency\projectmonitor\core\Reply;
use doublesecretagency\projectmonitor\core\Report;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * How the status endpoint decides to answer, and how the report is assembled.
 */
class ReplyTest extends TestCase
{

    public function testAMatchingStringGetsTheReport(): void
    {
        $this->assertNull(Reply::check(true, 'abc123', 'abc123'));
    }

    public function testDisabledRepliesWinOverEverything(): void
    {
        // Even a correct string is refused when the site has stopped answering.
        $this->assertSame(['status' => 403, 'error' => Pings::REPLY_DISABLED], Reply::check(false, 'abc123', 'abc123'));
        $this->assertSame(['status' => 403, 'error' => Pings::REPLY_DISABLED], Reply::check(false, null, null));
    }

    public function testASiteWithoutItsOwnStringSays503(): void
    {
        $this->assertSame(['status' => 503, 'error' => Pings::REPLY_NOT_CONFIGURED], Reply::check(true, null, 'abc123'));
        $this->assertSame(['status' => 503, 'error' => Pings::REPLY_NOT_CONFIGURED], Reply::check(true, '  ', 'abc123'));
    }

    public function testAWrongOrMissingStringSays403(): void
    {
        $this->assertSame(['status' => 403, 'error' => Pings::REPLY_INVALID], Reply::check(true, 'abc123', 'wrong'));
        $this->assertSame(['status' => 403, 'error' => Pings::REPLY_INVALID], Reply::check(true, 'abc123', null));
    }

    public function testTheReportCarriesSchemaVersionAndSections(): void
    {
        $report = Reply::report('1.2.3', [
            'php' => static fn() => ['version' => '8.4.0'],
        ]);

        $this->assertSame(Report::SCHEMA, $report['schema']);
        $this->assertSame('1.2.3', $report['projectMonitor']);
        $this->assertSame(['version' => '8.4.0'], $report['php']);
        $this->assertSame([], $report['errors']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT/', $report['generatedAt']);
    }

    public function testOneFailingSectionCannotSinkTheReport(): void
    {
        $failed = [];

        $report = Reply::report('1.0.0', [
            'craft' => static fn() => throw new RuntimeException('boom'),
            'php' => static fn() => ['version' => '8.4.0'],
        ], static function (string $key) use (&$failed) {
            $failed[] = $key;
        });

        $this->assertNull($report['craft']);
        $this->assertSame(['version' => '8.4.0'], $report['php']);
        $this->assertSame(['craft'], $report['errors']);
        $this->assertSame(['craft'], $failed);
    }

    public function testPluginsSortByNameIgnoringCase(): void
    {
        $sorted = Report::sortPlugins([
            ['name' => 'formie'],
            ['name' => 'CKEditor'],
            ['name' => 'Amazon SES'],
        ]);

        $this->assertSame(['Amazon SES', 'CKEditor', 'formie'], array_column($sorted, 'name'));
    }

}
