<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\core\Releases;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

/**
 * Release links: Packagist for the repo and versions, GitHub for the tag style, a cache between.
 *
 * Pure unit, with a mocked HTTP client and an array for a cache. The live lookup was checked by
 * hand against every plugin on the dev site: 17 of 17 links resolved, Obfuscator's `v` tags included.
 */
class ReleasesTest extends TestCase
{

    /** @var MockHandler Queued responses, in request order. */
    private MockHandler $responses;

    /** @var array Every request sent. */
    private array $sent = [];

    /** @var array The fake cache. */
    private array $cache = [];

    protected function setUp(): void
    {
        $this->responses = new MockHandler();
        $this->sent = [];
        $this->cache = [];
    }

    /**
     * A Releases backed by the mock client and the array cache.
     */
    private function releases(): Releases
    {
        $stack = HandlerStack::create($this->responses);
        $stack->push(Middleware::history($this->sent));
        $client = new Client(['handler' => $stack]);

        return new Releases(
            static fn () => $client,
            fn (string $key) => ($this->cache[$key] ?? false),
            function (string $key, array $value, int $ttl) {
                $this->cache[$key] = $value;
            }
        );
    }

    /**
     * Packagist's p2 shape, newest first, `source` only on the first entry (it's minified).
     */
    private static function p2(string $package, array $versions, string $source = 'https://github.com/acme/widget.git'): string
    {
        $entries = [];
        foreach ($versions as $i => $version) {
            $entries[] = ['version' => $version] + (0 === $i ? ['source' => ['url' => $source]] : []);
        }
        return json_encode(['packages' => [$package => $entries]]);
    }

    /**
     * A report with one plugin, and an update for it.
     */
    private static function report(): array
    {
        return [
            'craft'   => ['version' => '5.12.3'],
            'plugins' => [['handle' => 'widget', 'packageName' => 'acme/widget', 'version' => '1.0.0']],
            'updates' => ['plugins' => [['handle' => 'widget', 'latest' => '1.1.0']]],
        ];
    }

    // ========================================================================= //

    public function testParseReadsTheRepoAndStripsDotGit(): void
    {
        $lookup = Releases::parse(json_decode(static::p2('acme/widget', ['1.1.0', '1.0.0']), true), 'acme/widget');

        $this->assertSame('acme/widget', $lookup['repo']);
        $this->assertSame(['1.1.0' => true, '1.0.0' => true], $lookup['versions']);
        $this->assertSame('1.1.0', $lookup['newest']);
    }

    public function testParseIgnoresAPackageNotOnGitHub(): void
    {
        $lookup = Releases::parse(json_decode(static::p2('acme/widget', ['1.0.0'], 'https://gitlab.com/acme/widget.git'), true), 'acme/widget');

        $this->assertNull($lookup['repo']);
        $this->assertSame([], $lookup['versions']);
    }

    public function testUrlUsesTheTagStyleFoundOnGitHub(): void
    {
        $entry = ['repo' => 'acme/widget', 'versions' => ['1.0.0' => true], 'prefix' => 'v'];

        $this->assertSame('https://github.com/acme/widget/releases/tag/v1.0.0', Releases::url($entry, '1.0.0'));
        $this->assertSame('https://github.com/acme/widget/releases/tag/v1.0.0', Releases::url($entry, 'v1.0.0'));
    }

    public function testUrlIsNullForAnUnpublishedVersionOrUnknownTagStyle(): void
    {
        $entry = ['repo' => 'acme/widget', 'versions' => ['1.0.0' => true], 'prefix' => ''];

        $this->assertNull(Releases::url($entry, '0.0.0'));
        $this->assertNull(Releases::url($entry, null));
        $this->assertNull(Releases::url(['prefix' => null] + $entry, '1.0.0'));
        $this->assertNull(Releases::url(null, '1.0.0'));
    }

    public function testPackagesSkipsNamesUnsafeForAUrl(): void
    {
        $report = ['plugins' => [
            ['packageName' => 'acme/widget'],
            ['packageName' => '../../etc/passwd'],
            ['packageName' => null],
        ]];

        $this->assertSame([Releases::CRAFT, 'acme/widget'], Releases::packages($report));
    }

    // ========================================================================= //

    public function testWarmFindsAVTagStyleThenLinksBothVersions(): void
    {
        // Craft: on Packagist, tagged without a "v"
        $this->responses->append(new Response(200, [], static::p2('craftcms/cms', ['5.12.3'], 'https://github.com/craftcms/cms.git')));
        $this->responses->append(new Response(200));
        // Widget: no tag without a "v", one with
        $this->responses->append(new Response(200, [], static::p2('acme/widget', ['1.1.0', '1.0.0'])));
        $this->responses->append(new Response(404));
        $this->responses->append(new Response(200));

        $releases = $this->releases();
        $releases->warm(static::report());

        $this->assertSame('HEAD', $this->sent[4]['request']->getMethod());
        $this->assertSame('https://github.com/acme/widget/releases/tag/v1.1.0', (string) $this->sent[4]['request']->getUri());
        $this->assertSame([
            'craft'  => ['current' => 'https://github.com/craftcms/cms/releases/tag/5.12.3', 'latest' => null],
            'widget' => ['current' => 'https://github.com/acme/widget/releases/tag/v1.0.0', 'latest' => 'https://github.com/acme/widget/releases/tag/v1.1.0'],
        ], $releases->links(static::report()));
    }

    public function testWarmSkipsAFreshLookupWithoutAsking(): void
    {
        // First warm: Craft found
        $this->responses->append(new Response(200, [], static::p2('craftcms/cms', ['5.12.3'], 'https://github.com/craftcms/cms.git')));
        $this->responses->append(new Response(200));
        $releases = $this->releases();
        $releases->warm(['plugins' => []]);

        // Second warm: answers are queued, so a refetch would use them
        $this->responses->append(new Response(200, [], static::p2('craftcms/cms', ['5.12.4'], 'https://github.com/craftcms/cms.git')));
        $this->responses->append(new Response(200));
        $releases->warm(['plugins' => []]);

        $this->assertCount(2, $this->sent);
        $this->assertCount(2, $this->responses);
    }

    public function testWarmKeepsTheOldLookupWhenPackagistIsDown(): void
    {
        // A stale lookup, a day and a bit old
        $releases = $this->releases();
        $this->responses->append(new Response(200, [], static::p2('craftcms/cms', ['5.12.3'], 'https://github.com/craftcms/cms.git')));
        $this->responses->append(new Response(200));
        $releases->warm(['plugins' => []]);
        $key = array_key_first($this->cache);
        $this->cache[$key]['fetched'] = time() - Releases::REFRESH - 60;

        // Packagist is down
        $this->responses->append(new ConnectException('down', new Request('GET', 'https://repo.packagist.org')));
        $releases->warm(['plugins' => []]);

        $this->assertSame('https://github.com/craftcms/cms/releases/tag/5.12.3', $releases->links(['craft' => ['version' => '5.12.3']])['craft']['current']);
    }

    public function testLinksReadOnlyTheCache(): void
    {
        // Nothing cached, nothing queued: any request would throw
        $links = $this->releases()->links(static::report());

        $this->assertSame(['current' => null, 'latest' => null], $links['widget']);
        $this->assertCount(0, $this->sent);
    }

}
