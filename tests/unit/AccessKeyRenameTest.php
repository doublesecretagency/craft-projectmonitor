<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * Keep an eye on the health of your Craft projects.
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\core\AccessKey;
use doublesecretagency\projectmonitor\tests\unit\support\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the rename from "Security String" to "Access Key" (2026-12-04): the stored setting is
 * carried over on load, both layers migrate the column, codes and permission, and the old name
 * appears nowhere outside the migrations and the LEGACY constants.
 */
class AccessKeyRenameTest extends TestCase
{

    // ========================================================================= //
    // Stored settings

    public function testTheOldEnvVarMovesToTheNewOne(): void
    {
        $settings = AccessKey::upgradeSettings(['securityString' => '$PROJECTMONITOR_SECURITYSTRING', 'pluginName' => 'X']);

        $this->assertSame(['pluginName' => 'X', 'accessKey' => '$PROJECTMONITOR_ACCESSKEY'], $settings);
    }

    public function testAnyOtherOldValueIsCarriedOverAsIs(): void
    {
        $this->assertSame(['accessKey' => '$SOME_OTHER_VAR'], AccessKey::upgradeSettings(['securityString' => '$SOME_OTHER_VAR']));
        $this->assertSame(['accessKey' => 'abcdefghijklmnop1234'], AccessKey::upgradeSettings(['securityString' => 'abcdefghijklmnop1234']));
    }

    public function testTheNewNameWinsWhenBothArePresent(): void
    {
        $this->assertSame(['accessKey' => '$NEW'], AccessKey::upgradeSettings(['securityString' => '$OLD', 'accessKey' => '$NEW']));
    }

    public function testSettingsWithoutTheOldNameAreUntouched(): void
    {
        $settings = ['accessKey' => '$PROJECTMONITOR_ACCESSKEY', 'replyToProjectMonitorPings' => true];

        $this->assertSame($settings, AccessKey::upgradeSettings($settings));
    }

    public function testBothLayersUpgradeSettingsOnLoad(): void
    {
        foreach (['src/classic/ProjectMonitor.php', 'src/native/ProjectMonitor.php'] as $path) {
            $this->assertStringContainsString('parent::setSettings(AccessKey::upgradeSettings($settings));', Source::method(Source::code($path), 'setSettings'), $path);
        }
    }

    // ========================================================================= //
    // Migrations

    public static function migrations(): array
    {
        return [
            'classic' => ['src/migrations/m261204_000000_rename_to_access_key.php'],
            'native' => ['database/migrations/2026_12_04_000000_rename_to_access_key.php'],
        ];
    }

    #[DataProvider('migrations')]
    public function testEachMigrationRenamesTheColumnCodesAndPermission(string $path): void
    {
        $code = Source::code($path);

        // Column, guarded so a re-run (or a fresh install) skips it
        $this->assertMatchesRegularExpression("/'securityString'\\) && !.*'accessKey'\\)/", $code);
        $this->assertStringContainsString("'securityString', 'accessKey'", $code);

        // All three stored ping codes
        foreach (['no_security_string' => 'no_access_key', 'security_string_not_configured' => 'access_key_not_configured', 'invalid_security_string' => 'invalid_access_key'] as $old => $new) {
            $this->assertStringContainsString("'{$old}' => '{$new}'", $code, $old);
        }

        // The permission row, lowercase as Craft stores it
        $this->assertStringContainsString('project-monitor-viewsecuritystrings', $code);
        $this->assertStringContainsString('project-monitor-viewaccesskeys', $code);
    }

    public function testTheClassicMigrationIsOneWay(): void
    {
        $this->assertStringContainsString('cannot be reverted', Source::method(Source::code('src/migrations/m261204_000000_rename_to_access_key.php'), 'safeDown'));
    }

    // ========================================================================= //
    // Nothing left behind

    public function testTheOldNameIsGoneFromTheCodeAndDocs(): void
    {
        $root = Source::root();
        $hits = [];
        foreach (['src', 'docs', 'database'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$dir}", \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = $file->getPathname();
                // Migrations name the old column and codes on purpose; the docs build output and dependencies aren't ours
                if (preg_match('#/(migrations|node_modules|\.vitepress/(cache|dist))/#', $path) || !preg_match('/\.(php|twig|js|md)$/', $path)) {
                    continue;
                }
                foreach (file($path) as $n => $line) {
                    if (str_contains($line, 'LEGACY')) {
                        continue;
                    }
                    if (preg_match('/security.?string/i', $line)) {
                        $hits[] = substr($path, strlen($root) + 1).':'.($n + 1);
                    }
                }
            }
        }
        $this->assertSame([], $hits);
    }

}
