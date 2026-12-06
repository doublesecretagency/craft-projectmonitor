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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pure ping helpers: reading a health report, naming errors, building URLs, and dates.
 *
 * Ported from the DSA site's Switchboard module (2026-11-24), where they were first written.
 */
class PingsTest extends TestCase
{

    /**
     * A health report shaped exactly like schema 1.
     */
    private function report(array $overrides = []): array
    {
        return array_replace([
            'schema' => 1,
            'generatedAt' => '2026-11-25T04:51:29+00:00',
            'projectMonitor' => '1.0.0',
            'craft' => ['version' => '5.12.3', 'edition' => 'Solo'],
            'php' => ['version' => '8.3.30'],
            'db' => ['driver' => 'MySQL', 'version' => '8.4.5'],
            'plugins' => [
                ['handle' => 'ckeditor', 'name' => 'CKEditor', 'version' => '5.10.0', 'installed' => true, 'enabled' => true],
                ['handle' => 'formie', 'name' => 'Formie', 'version' => '3.1.53', 'installed' => true, 'enabled' => true],
            ],
            'updates' => ['total' => 1, 'critical' => false, 'cms' => null, 'plugins' => [['handle' => 'formie', 'latest' => '4.1.0', 'critical' => false]]],
            'queue' => ['total' => 4, 'waiting' => 2, 'delayed' => 1, 'reserved' => 1, 'failed' => 3],
            'errors' => [],
        ], $overrides);
    }

    // ========================================================================= //
    // extractColumns()

    public function testExtractsEveryColumnFromAFullReport(): void
    {
        $this->assertSame([
            'reportSchema' => 1,
            'pluginVersion' => '1.0.0',
            'craftVersion' => '5.12.3',
            'craftEdition' => 'Solo',
            'phpVersion' => '8.3.30',
            'dbDriver' => 'MySQL',
            'dbVersion' => '8.4.5',
            'pluginCount' => 2,
            'updatesAvailable' => 1,
            'criticalUpdate' => false,
            'queuePending' => 4,
            'queueFailed' => 3,
        ], Pings::extractColumns($this->report()));
    }

    public function testUnknownUpdatesStayNullRatherThanZero(): void
    {
        // A site sends `updates: null` when Craft hasn't cached update info.
        // Zero would wrongly read as "up to date".
        $columns = Pings::extractColumns($this->report(['updates' => null]));

        $this->assertNull($columns['updatesAvailable']);
        $this->assertNull($columns['criticalUpdate']);
    }

    public function testNonStandardQueueDriverStaysNull(): void
    {
        $columns = Pings::extractColumns($this->report(['queue' => null]));

        $this->assertNull($columns['queuePending']);
        $this->assertNull($columns['queueFailed']);
    }

    public function testFailedSectionsBecomeNullInsteadOfErrors(): void
    {
        // A section that failed on the site arrives as null, listed in `errors`.
        $columns = Pings::extractColumns($this->report(['craft' => null, 'db' => null, 'plugins' => null, 'errors' => ['craft', 'db', 'plugins']]));

        $this->assertNull($columns['craftVersion']);
        $this->assertNull($columns['craftEdition']);
        $this->assertNull($columns['dbDriver']);
        $this->assertNull($columns['pluginCount']);
        $this->assertSame('8.3.30', $columns['phpVersion']);
    }

    public function testAFutureSchemaWithExtraKeysStillExtracts(): void
    {
        // New data points will be added later; unknown keys must not break anything.
        $columns = Pings::extractColumns($this->report([
            'schema' => 2,
            'disk' => ['free' => 123],
            'craft' => ['version' => '6.0.0', 'edition' => 'Pro', 'licenseStatus' => 'valid'],
        ]));

        $this->assertSame(2, $columns['reportSchema']);
        $this->assertSame('6.0.0', $columns['craftVersion']);
        $this->assertArrayNotHasKey('disk', $columns);
    }

    public function testGarbageValuesAreDiscarded(): void
    {
        $columns = Pings::extractColumns([
            'schema' => 'one',
            'craft' => ['version' => ['nested'], 'edition' => ''],
            'php' => 'not-an-array',
            'queue' => ['waiting' => 'many', 'failed' => '2'],
        ]);

        $this->assertNull($columns['reportSchema']);
        $this->assertNull($columns['craftVersion']);
        $this->assertNull($columns['craftEdition']);
        $this->assertNull($columns['phpVersion']);
        $this->assertSame(0, $columns['queuePending']);
        $this->assertSame(2, $columns['queueFailed']);
    }

    public function testLongStringsAreTrimmedToFitTheColumn(): void
    {
        $columns = Pings::extractColumns($this->report(['db' => ['driver' => 'MySQL', 'version' => str_repeat('9', 300)]]));

        $this->assertSame(100, mb_strlen($columns['dbVersion']));
    }

    // ========================================================================= //
    // errorCode()

    public function testAValidReportHasNoError(): void
    {
        $this->assertNull(Pings::errorCode(200, $this->report()));
    }

    public function testTheSitesOwnErrorCodeWins(): void
    {
        $this->assertSame(Pings::REPLY_INVALID, Pings::errorCode(403, ['error' => Pings::REPLY_INVALID]));
        $this->assertSame(Pings::REPLY_NOT_CONFIGURED, Pings::errorCode(503, ['error' => Pings::REPLY_NOT_CONFIGURED]));
        $this->assertSame(Pings::REPLY_DISABLED, Pings::errorCode(403, ['error' => Pings::REPLY_DISABLED]));
    }

    public function testCraftsOwnJsonErrorDoesNotPassForThePlugins(): void
    {
        // A site without the plugin can answer a JSON request with Craft's own 404 body
        $this->assertSame('http_404', Pings::errorCode(404, ['error' => 'Page not found.']));
        $this->assertSame('http_500', Pings::errorCode(500, ['error' => 'Internal Server Error']));
        $this->assertSame('http_404', Pings::errorCode(404, ['error' => '']));

        // Codes from older or newer versions of the plugin still come through
        $this->assertSame('invalid_security_string', Pings::errorCode(403, ['error' => 'invalid_security_string']));
        $this->assertSame('something_new', Pings::errorCode(400, ['error' => 'something_new']));
    }

    public function testA200ThatIsNotAReportIsUnexpected(): void
    {
        // e.g. a password wall or a maintenance page
        $this->assertSame(Pings::ERROR_UNEXPECTED, Pings::errorCode(200, null));
        $this->assertSame(Pings::ERROR_UNEXPECTED, Pings::errorCode(200, ['hello' => 'world']));
    }

    public function testOtherStatusesBecomeHttpCodes(): void
    {
        $this->assertSame('http_404', Pings::errorCode(404, null));
        $this->assertSame('http_500', Pings::errorCode(500, ['message' => 'oops']));
        $this->assertSame('http_503', Pings::errorCode(503, null));
    }

    // ========================================================================= //
    // errorMessage()

    public function testEveryKnownCodeHasItsOwnMessage(): void
    {
        $codes = [
            Pings::ERROR_NO_ACCESS_KEY,
            Pings::ERROR_NO_URL,
            Pings::REPLY_NOT_CONFIGURED,
            Pings::REPLY_INVALID,
            Pings::REPLY_DISABLED,
            'http_404',
            Pings::ERROR_UNREACHABLE,
            Pings::ERROR_UNEXPECTED,
            Pings::ERROR_MISSING_PROJECT,
            Pings::ERROR_STALLED,
        ];

        $messages = array_map(static fn($code) => Pings::errorMessage($code)['message'], $codes);

        $this->assertCount(count($codes), array_unique($messages));
        $this->assertStringContainsString('Project Monitor', Pings::errorMessage('http_404')['message']);
    }

    public function testUnknownCodesStillGetAMessageWithParams(): void
    {
        $this->assertNull(Pings::errorMessage(null));
        $this->assertSame(['message' => 'The site responded with an HTTP {status} error.', 'params' => ['status' => '502']], Pings::errorMessage('http_502'));
        $this->assertSame(['message' => 'The site reported an error: {error}', 'params' => ['error' => 'something_new']], Pings::errorMessage('something_new'));
    }

    public function testMessagesAreUntranslatedSoTemplatesCanTranslateThem(): void
    {
        // Templates pass `message` through |t('project-monitor', params), so placeholders must survive.
        $this->assertStringContainsString('{status}', Pings::errorMessage('http_418')['message']);
    }

    // ========================================================================= //
    // host() / endpointUrl()

    public function testHostIgnoresTrailingNotes(): void
    {
        $this->assertSame('www.chucksparking.com', Pings::host('www.chucksparking.com (OLD)'));
    }

    public function testHostStripsSchemePathQueryAndCase(): void
    {
        $this->assertSame('example.com', Pings::host('https://Example.com/some/path'));
        $this->assertSame('example.com', Pings::host('  http://example.com/  '));
        $this->assertSame('example.com', Pings::host('example.com?x=1#top'));
    }

    public function testHostKeepsAPort(): void
    {
        $this->assertSame('example.test:8443', Pings::host('https://example.test:8443/'));
    }

    #[DataProvider('invalidHosts')]
    public function testHostRejectsAnythingThatIsNotAHostname(?string $value): void
    {
        $this->assertNull(Pings::host($value));
    }

    public static function invalidHosts(): array
    {
        return [
            'null' => [null],
            'blank' => ['   '],
            'bangs' => ['bad!!'],
            'underscore' => ['my_site.com'],
            'leading dash' => ['-example.com'],
            'trailing dot label' => ['example..com'],
        ];
    }

    public function testEndpointUrlAlwaysUsesHttps(): void
    {
        $this->assertSame('https://www.example.com/actions/project-monitor/status', Pings::endpointUrl('http://www.example.com'));
        $this->assertNull(Pings::endpointUrl(''));
    }

    // ========================================================================= //
    // isStalled() / normalizeRow()

    public function testAPendingPingStallsAfterFiveMinutes(): void
    {
        $now = strtotime('2026-11-25 05:00:00 UTC');

        $this->assertFalse(Pings::isStalled(['status' => 'pending', 'dateRequested' => '2026-11-25 04:56:00'], $now));
        $this->assertTrue(Pings::isStalled(['status' => 'pending', 'dateRequested' => '2026-11-25 04:54:00'], $now));
    }

    public function testOnlyPendingPingsCanStall(): void
    {
        $now = strtotime('2026-11-25 05:00:00 UTC');

        $this->assertFalse(Pings::isStalled(['status' => 'success', 'dateRequested' => '2026-11-24 00:00:00'], $now));
        $this->assertFalse(Pings::isStalled(['status' => 'error', 'dateRequested' => '2026-11-24 00:00:00'], $now));
    }

    public function testStoredDatesAreReadAsUtc(): void
    {
        // Read in a site's timezone (Pacific), this would look hours old and stall at once.
        $now = strtotime('2026-11-25 05:00:00 UTC');

        $this->assertFalse(Pings::isStalled(['status' => 'pending', 'dateRequested' => '2026-11-25 04:59:00'], $now));
    }

    public function testNormalizeRowMarksAStalledPingAsFailed(): void
    {
        $row = Pings::normalizeRow(['id' => '5', 'projectId' => '9', 'status' => 'pending', 'dateRequested' => '2000-01-01 00:00:00']);

        $this->assertSame('error', $row['status']);
        $this->assertSame(Pings::ERROR_STALLED, $row['errorCode']);
        $this->assertSame(5, $row['id']);
        $this->assertSame(9, $row['projectId']);
        $this->assertSame('The ping never finished. Check that the queue is running.', $row['errorMessage']);
    }

    public function testNormalizeRowDecodesTheStoredPayload(): void
    {
        $row = Pings::normalizeRow(['status' => 'success', 'payload' => Pings::encode($this->report())]);

        $this->assertIsArray($row['payload']);
        $this->assertSame('5.12.3', $row['payload']['craft']['version']);
    }

    public function testPayloadSurvivesARoundTrip(): void
    {
        $this->assertSame($this->report(), Pings::decode(Pings::encode($this->report())));
        $this->assertNull(Pings::encode(null));
        $this->assertNull(Pings::decode('not json'));
        $this->assertNull(Pings::decode('"a string"'));
    }

    // ========================================================================= //
    // now() / date()

    public function testNowIsUtc(): void
    {
        $this->assertEqualsWithDelta(time(), strtotime(Pings::now().' UTC'), 2);
    }

    public function testDatesConvertFromUtcToTheGivenTimezone(): void
    {
        $date = Pings::date('2026-11-25 05:00:00', 'America/Los_Angeles');

        $this->assertSame('2026-11-24 21:00', $date->format('Y-m-d H:i'));
        $this->assertNull(Pings::date(null));
        $this->assertNull(Pings::date('not a date'));
    }

}
