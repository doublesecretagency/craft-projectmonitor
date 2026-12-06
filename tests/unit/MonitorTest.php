<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\core\Monitor;
use doublesecretagency\projectmonitor\core\Pings;
use doublesecretagency\projectmonitor\tests\unit\support\MemoryStore;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

// The sandbox's autoloader doesn't include this package's autoload-dev
require_once __DIR__.'/support/MemoryStore.php';

/**
 * The shared Monitor service, with an in-memory store and a mocked HTTP client.
 *
 * Covers queueing, sending and storing a ping exactly as both Craft layers drive it.
 * The real database, queue and network are exercised in the three sandboxes instead.
 */
class MonitorTest extends TestCase
{

    /** @var MemoryStore */
    private MemoryStore $store;

    /** @var int[] Ping IDs handed to the queue. */
    private array $queued = [];

    /** @var array Requests the mock client received. */
    private array $sent = [];

    /** @var MockHandler */
    private MockHandler $responses;

    /** @var callable|null Builds this site's own report, or null to wire none. */
    private $ownReport;

    /** @var int How many times this site's own report was built. */
    private int $ownReports = 0;

    protected function setUp(): void
    {
        $this->store = new MemoryStore();
        $this->responses = new MockHandler();
        $this->ownReport = fn() => json_decode($this->reportJson(), true);
    }

    /**
     * Build the monitor, wired to the fakes.
     */
    private function monitor(): Monitor
    {
        // Record every request the client sends
        $stack = HandlerStack::create($this->responses);
        $stack->push(Middleware::history($this->sent));

        // Return the monitor
        return new Monitor(
            $this->store,
            fn(int $id) => $this->queued[] = $id,
            static fn() => new Client(['handler' => $stack]),
            null,
            $this->ownReport ? function () {
                $this->ownReports++;
                return ($this->ownReport)();
            } : null
        );
    }

    /**
     * Add a project.
     */
    private function project(array $columns = []): array
    {
        $id = $this->store->insertProject($columns + ['name' => 'Acme', 'url' => 'https://acme.test', 'accessKey' => 'abcdefghijklmnop']);

        return $this->store->project($id);
    }

    /**
     * A schema 1 report as JSON.
     */
    private function reportJson(): string
    {
        return json_encode(['schema' => 1, 'projectMonitor' => '1.0.0', 'craft' => ['version' => '5.12.3', 'edition' => 'Pro'], 'php' => ['version' => '8.4.0']]);
    }

    // ========================================================================= //
    // queuePing()

    public function testAReadyProjectIsQueuedAsPending(): void
    {
        $pingId = $this->monitor()->queuePing($this->project());

        $this->assertSame([$pingId], $this->queued);
        $this->assertSame(Pings::STATUS_PENDING, $this->store->ping($pingId)['status']);
    }

    public function testAProjectWithoutAStringFailsAtOnceWithoutQueueing(): void
    {
        $pingId = $this->monitor()->queuePing($this->project(['accessKey' => null]));

        $this->assertSame([], $this->queued);
        $this->assertSame(Pings::STATUS_ERROR, $this->store->ping($pingId)['status']);
        $this->assertSame(Pings::ERROR_NO_ACCESS_KEY, $this->store->ping($pingId)['errorCode']);
        $this->assertNotNull($this->store->ping($pingId)['dateCompleted']);
    }

    public function testAProjectWithoutAUrlFailsAtOnce(): void
    {
        $pingId = $this->monitor()->queuePing($this->project(['url' => 'bad!!']));

        $this->assertSame(Pings::ERROR_NO_URL, $this->store->ping($pingId)['errorCode']);
    }

    public function testThisSitesOwnProjectCarriesNoAccessKey(): void
    {
        $self = $this->project(['isSelf' => true, 'accessKey' => null]);
        $this->assertNull($this->monitor()->accessKey($self));
    }

    // ========================================================================= //
    // Self-ping (built in the request, no HTTP)

    public function testASelfPingBuildsTheReportInlineWithoutTheQueueOrHttp(): void
    {
        $self = $this->project(['isSelf' => true, 'accessKey' => null]);

        $pingId = $this->monitor()->queuePing($self);

        $ping = $this->store->ping($pingId);
        $this->assertSame([], $this->queued, 'A self-ping must never reach the queue.');
        $this->assertSame([], $this->sent, 'A self-ping must never send an HTTP request.');
        $this->assertSame(1, $this->ownReports);
        $this->assertSame(Pings::STATUS_SUCCESS, $ping['status']);
        $this->assertNull($ping['httpStatus']);
        $this->assertSame('5.12.3', $ping['craftVersion']);
        $this->assertSame('8.4.0', json_decode($ping['payload'], true)['php']['version']);
    }

    public function testASelfPingNeedsNoAccessKeyOrUrl(): void
    {
        // No string, no URL: both used to block this site's own row
        $self = $this->project(['isSelf' => true, 'accessKey' => null, 'url' => null]);
        $monitor = $this->monitor();

        $this->assertTrue($monitor->canPing($self));
        $pingId = $monitor->queuePing($self);
        $this->assertSame(Pings::STATUS_SUCCESS, $this->store->ping($pingId)['status']);
    }

    public function testASelfPingThatThrowsIsRecordedAsAnError(): void
    {
        $this->ownReport = static function () {
            throw new \RuntimeException('Report exploded');
        };
        $self = $this->project(['isSelf' => true]);

        $pingId = $this->monitor()->queuePing($self);

        $ping = $this->store->ping($pingId);
        $this->assertSame(Pings::STATUS_ERROR, $ping['status']);
        $this->assertSame(Pings::ERROR_UNEXPECTED, $ping['errorCode']);
        $this->assertSame('Report exploded', $ping['errorDetail']);
    }

    public function testASelfPingWithNoReportWiredIsRecordedAsAnError(): void
    {
        $this->ownReport = null;
        $self = $this->project(['isSelf' => true]);

        $pingId = $this->monitor()->queuePing($self);

        $this->assertSame(Pings::ERROR_UNEXPECTED, $this->store->ping($pingId)['errorCode']);
        $this->assertSame([], $this->queued);
    }

    public function testRemoteProjectsStillGoThroughTheQueue(): void
    {
        $remote = $this->project();

        $pingId = $this->monitor()->queuePing($remote);

        $this->assertSame([$pingId], $this->queued);
        $this->assertSame(0, $this->ownReports);
        $this->assertSame(Pings::STATUS_PENDING, $this->store->ping($pingId)['status']);
    }

    // ========================================================================= //
    // queuePings() (Ping All)

    public function testPingAllQueuesEveryOtherSiteBeforeBuildingTheSelfReport(): void
    {
        // The self-project comes first in the list, as it does on the monitor
        $self = $this->project(['isSelf' => true, 'accessKey' => null]);
        $a = $this->project(['name' => 'A']);
        $b = $this->project(['name' => 'B']);

        // When the self report is built, both remote pings must already be queued
        $queuedWhenSelfBuilt = null;
        $this->ownReport = function () use (&$queuedWhenSelfBuilt) {
            $queuedWhenSelfBuilt = count($this->queued);
            return json_decode($this->reportJson(), true);
        };

        $pinged = $this->monitor()->queuePings([$self, $a, $b]);

        $this->assertSame(2, $queuedWhenSelfBuilt, 'The self report must be built after the other sites are queued.');
        $this->assertSame(1, $this->ownReports);
        $this->assertSame([$self['id'], $a['id'], $b['id']], array_column($pinged, 'id'), 'Pinged projects keep their original order.');
    }

    public function testPingAllSkipsProjectsThatCantBePinged(): void
    {
        $ready = $this->project();
        $missingKey = $this->project(['accessKey' => null]);

        $pinged = $this->monitor()->queuePings([$ready, $missingKey]);

        $this->assertSame([$ready['id']], array_column($pinged, 'id'));
        $this->assertCount(1, $this->queued);
    }

    // ========================================================================= //
    // runPing()

    public function testASuccessfulPingStoresTheReportAndItsColumns(): void
    {
        $monitor = $this->monitor();
        $pingId = $monitor->queuePing($this->project());
        $this->responses->append(new Response(200, [], $this->reportJson()));

        $monitor->runPing($pingId);

        $ping = $this->store->ping($pingId);
        $this->assertSame(Pings::STATUS_SUCCESS, $ping['status']);
        $this->assertSame(200, $ping['httpStatus']);
        $this->assertSame('5.12.3', $ping['craftVersion']);
        $this->assertSame('1.0.0', $ping['pluginVersion']);
        $this->assertIsString($ping['payload']);
        $this->assertSame('8.4.0', json_decode($ping['payload'], true)['php']['version']);
    }

    public function testThePingCarriesTheStringOverHttps(): void
    {
        $monitor = $this->monitor();
        $pingId = $monitor->queuePing($this->project(['url' => 'http://acme.test/old']));
        $this->responses->append(new Response(200, [], $this->reportJson()));

        $monitor->runPing($pingId);

        /** @var Request $request */
        $request = $this->sent[0]['request'];
        $this->assertSame('https://acme.test/actions/project-monitor/status', (string) $request->getUri());
        $this->assertSame('abcdefghijklmnop', $request->getHeaderLine(Pings::HEADER));
        $this->assertSame(['https'], $this->sent[0]['options']['allow_redirects']['protocols']);
        $this->assertFalse($this->sent[0]['options']['http_errors']);
    }

    public function testARefusalStoresTheSitesErrorCode(): void
    {
        $monitor = $this->monitor();
        $pingId = $monitor->queuePing($this->project());
        $this->responses->append(new Response(403, [], json_encode(['error' => Pings::REPLY_INVALID])));

        $monitor->runPing($pingId);

        $ping = $this->store->ping($pingId);
        $this->assertSame(Pings::STATUS_ERROR, $ping['status']);
        $this->assertSame(Pings::REPLY_INVALID, $ping['errorCode']);
        $this->assertSame(403, $ping['httpStatus']);
        $this->assertArrayNotHasKey('payload', $ping);
    }

    public function testAnUnreachableSiteStoresTheReason(): void
    {
        $monitor = $this->monitor();
        $pingId = $monitor->queuePing($this->project());
        $this->responses->append(new ConnectException('Could not resolve host', new Request('GET', 'https://acme.test')));

        $monitor->runPing($pingId);

        $ping = $this->store->ping($pingId);
        $this->assertSame(Pings::ERROR_UNREACHABLE, $ping['errorCode']);
        $this->assertSame('Could not resolve host', $ping['errorDetail']);
    }

    public function testADeletedProjectFailsItsPing(): void
    {
        $monitor = $this->monitor();
        $project = $this->project();
        $pingId = $monitor->queuePing($project);

        // Delete the project, but keep its pending ping
        $ping = $this->store->ping($pingId);
        unset($this->store->projects[$project['id']]);
        $this->store->pings[$pingId] = $ping;

        $monitor->runPing($pingId);

        $this->assertSame(Pings::ERROR_MISSING_PROJECT, $this->store->ping($pingId)['errorCode']);
        $this->assertSame([], $this->sent);
    }

    public function testAFinishedPingIsNeverSentTwice(): void
    {
        $monitor = $this->monitor();
        $pingId = $monitor->queuePing($this->project());
        $this->responses->append(new Response(200, [], $this->reportJson()));

        $monitor->runPing($pingId);
        $monitor->runPing($pingId);

        $this->assertCount(1, $this->sent);
    }

    public function testHistoryIsCappedPerProject(): void
    {
        $monitor = $this->monitor();
        $project = $this->project();
        $other = $this->project(['name' => 'Other']);
        $otherPing = $monitor->queuePing($other);

        // Ping one project more times than the history keeps
        for ($i = 0; $i < Pings::HISTORY + 5; $i++) {
            $pingId = $monitor->queuePing($project);
            $monitor->completePing($pingId, 200, null, Pings::ERROR_UNEXPECTED);
        }

        $kept = array_filter($this->store->pings, static fn($p) => $p['projectId'] === $project['id']);
        $this->assertCount(Pings::HISTORY, $kept);
        $this->assertNotNull($this->store->ping($otherPing));
    }

    // ========================================================================= //
    // getLatest() / rows() / addSelf()

    public function testLatestKeepsTheLastSuccessAfterAFailure(): void
    {
        $monitor = $this->monitor();
        $project = $this->project();

        $good = $monitor->queuePing($project);
        $monitor->completePing($good, 200, ['schema' => 1, 'craft' => ['version' => '5.0.0']]);
        $bad = $monitor->queuePing($project);
        $monitor->completePing($bad, null, null, Pings::ERROR_UNREACHABLE);

        $latest = $monitor->getLatest([$project['id']])[$project['id']];
        $this->assertSame($bad, $latest['latest']['id']);
        $this->assertSame($good, $latest['lastSuccess']['id']);
        $this->assertSame('5.0.0', $latest['lastSuccess']['payload']['craft']['version']);
    }

    public function testRowsDescribeEachProject(): void
    {
        $monitor = $this->monitor();
        $ready = $this->project(['url' => 'https://www.acme.test']);
        $missing = $this->project(['name' => 'No string', 'accessKey' => null]);
        $monitor->queuePing($ready);

        $rows = $monitor->rows([$ready, $missing]);

        $this->assertSame('www.acme.test', $rows[0]['host']);
        $this->assertArrayNotHasKey('editUrl', $rows[0]);
        $this->assertTrue($rows[0]['canPing']);
        $this->assertTrue($rows[0]['pending']);
        $this->assertNull($rows[0]['problem']);
        $this->assertFalse($rows[1]['canPing']);
        $this->assertSame('This project has no access key yet.', $rows[1]['problem']['message']);
        $this->assertNull($rows[1]['ping']);
    }

    public function testThisSiteIsAddedOnlyOnce(): void
    {
        $monitor = $this->monitor();

        $id = $monitor->addSelf('My Site', 'https://www.mysite.test/');
        $again = $monitor->addSelf('My Site', 'https://www.mysite.test/');

        $this->assertNull($again);
        $this->assertCount(1, $this->store->projects);
        $this->assertSame('www.mysite.test', $this->store->project($id)['url']);
        $this->assertTrue($this->store->project($id)['isSelf']);
        $this->assertNull($this->store->project($id)['accessKey']);
    }

    public function testThisSiteGetsANameEvenWithoutASystemName(): void
    {
        $id = $this->monitor()->addSelf('  ', null);

        $this->assertSame('This site', $this->store->project($id)['name']);
    }

}
