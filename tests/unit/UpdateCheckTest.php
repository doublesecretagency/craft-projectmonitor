<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\core\Report;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The update check a ping runs when Craft has nothing cached.
 *
 * Source-level for both layers, since neither Health class can load without Craft. The live
 * behavior (a real check in ~0.5s, null after the 3s connect timeout against an unreachable
 * host, the cache filled only on success) was verified by hand in the c4, c5 and c6 sandboxes.
 */
class UpdateCheckTest extends TestCase
{

    /** @var string Package root. */
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    /**
     * Both Health classes, by layer.
     */
    public static function healthFiles(): array
    {
        return [
            'classic' => ['src/classic/Health.php'],
            'native'  => ['src/native/Health.php'],
        ];
    }

    /**
     * The check must finish well inside the ping's own timeout in Monitor.php,
     * or a slow craftcms.com turns a healthy site into a failed ping.
     */
    public function testTimeoutsFitInsideThePingTimeout(): void
    {
        $monitor = file_get_contents($this->root.'/src/core/Monitor.php');
        $this->assertSame(1, preg_match("/'timeout'\s*=>\s*(\d+)/", $monitor, $m), 'Monitor.php ping timeout not found');

        $this->assertLessThan((int) $m[1], Report::UPDATES_TIMEOUT);
        $this->assertLessThanOrEqual(Report::UPDATES_TIMEOUT, Report::UPDATES_CONNECT_TIMEOUT);
    }

    /**
     * Each layer checks only when nothing is cached, passes both timeouts to the API call,
     * and caches the result for the CP to reuse. Craft's own getUpdates() can't take a
     * timeout, so calling it would wait on a 15s connect timeout and no total limit at all.
     */
    #[DataProvider('healthFiles')]
    public function testCheckRunsOnlyWhenUncachedWithTimeouts(string $path): void
    {
        $src = file_get_contents($this->root.'/'.$path);

        $this->assertMatchesRegularExpression('/if \(!(\$service->getIsUpdateInfoCached|Updates::isUpdateInfoCached)\(\) && !static::_?checkForUpdates\(\)\)/', $src);
        $this->assertMatchesRegularExpression("/->request\('GET', 'updates', \[\s*'timeout'\s*=> Report::UPDATES_TIMEOUT,\s*'connect_timeout' => Report::UPDATES_CONNECT_TIMEOUT,/", $src);
        $this->assertStringContainsString('cacheUpdates(', $src);
        $this->assertStringNotContainsString('getUpdates(true)', $src);
    }

    /**
     * Laravel's HTTP client doesn't throw on a 4xx or 5xx, so the native layer must check
     * the status itself, or it would cache an error body as update info.
     */
    public function testNativeChecksTheResponseStatus(): void
    {
        $src = file_get_contents($this->root.'/src/native/Health.php');

        $this->assertStringContainsString('if (!$response->successful())', $src);
    }

}
