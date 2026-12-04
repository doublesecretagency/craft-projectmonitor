<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use craft\base\Model;
use doublesecretagency\projectmonitor\classic\Settings;
use doublesecretagency\projectmonitor\tests\unit\support\Source;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

// The sandbox's autoloader doesn't include this package's autoload-dev
require_once __DIR__.'/support/Source.php';

/**
 * Both settings models, and the settings pages which edit them.
 *
 * DualLayerTest already holds the defaults parity. This file covers the shape around it:
 * which settings exist, which ones each page shows, and how a config file override is
 * surfaced on both layers.
 */
class SettingsModelTest extends TestCase
{

    /** @var string[] Every setting, in declaration order. */
    private const SETTINGS = ['securityString', 'replyToProjectMonitorPings', 'pluginName'];

    /** @var string[] The settings each page shows. `pluginName` is config-file only. */
    private const ON_THE_PAGE = ['securityString', 'replyToProjectMonitorPings'];

    // ========================================================================= //
    // Classic model

    public function testTheClassicModelExtendsCraftsModel(): void
    {
        $this->assertTrue(is_subclass_of(Settings::class, Model::class));
    }

    public function testTheClassicModelHasExactlyTheKnownSettings(): void
    {
        // Read from the class itself, since constructing a Craft model is off limits
        $own = array_values(array_filter(
            (new ReflectionClass(Settings::class))->getProperties(ReflectionProperty::IS_PUBLIC),
            static fn(ReflectionProperty $p) => (Settings::class === $p->getDeclaringClass()->getName() && !$p->isStatic())
        ));

        $this->assertSame(static::SETTINGS, array_map(static fn(ReflectionProperty $p) => $p->getName(), $own));
    }

    public function testTheClassicDefaults(): void
    {
        $defaults = (new ReflectionClass(Settings::class))->getDefaultProperties();

        // The env var reference, so the real string lives in .env
        $this->assertSame('$PROJECTMONITOR_SECURITYSTRING', $defaults['securityString']);
        $this->assertTrue($defaults['replyToProjectMonitorPings']);
        $this->assertNull($defaults['pluginName']);
    }

    public function testTheClassicRules(): void
    {
        $rules = Source::method(Source::code('src/classic/Settings.php'), 'defineRules');

        $this->assertStringContainsString("[['securityString', 'pluginName'], 'trim'],", $rules);
        $this->assertStringContainsString("[['securityString', 'pluginName'], 'string', 'max' => 255],", $rules);
        $this->assertStringContainsString("[['replyToProjectMonitorPings'], 'boolean'],", $rules);
    }

    // ========================================================================= //
    // Native model

    public function testTheNativeModelExtendsPluginSettings(): void
    {
        $native = Source::code('src/native/Settings.php');

        $this->assertStringContainsString('class Settings extends PluginSettings', $native);
        $this->assertStringContainsString('use CraftCms\Cms\Plugin\PluginSettings;', $native);
    }

    public function testTheNativeModelHasExactlyTheKnownSettings(): void
    {
        preg_match_all('/public\s+\??\w+\s+\$(\w+)/', Source::code('src/native/Settings.php'), $matches);

        $this->assertSame(static::SETTINGS, $matches[1]);
    }

    // ========================================================================= //
    // Settings pages

    public function testTheClassicPageShowsTheSameSettingsAsTheNativePage(): void
    {
        preg_match_all("/name: '(\w+)',/", Source::raw('src/templates/_classic/settings.twig'), $classic);
        preg_match_all("/\\\$this->field\(\s*'(\w+)',/", Source::code('src/native/SettingsUi.php'), $native);

        $this->assertSame(static::ON_THE_PAGE, $classic[1]);
        $this->assertSame(static::ON_THE_PAGE, $native[1]);
    }

    public function testBothPagesLockAFieldTheConfigFileOverrides(): void
    {
        $twig = Source::raw('src/templates/_classic/settings.twig');
        foreach (static::ON_THE_PAGE as $setting) {
            $this->assertStringContainsString("disabled: '{$setting}' in overrides,", $twig, $setting);
            $this->assertStringContainsString("warning: _self.configWarning('{$setting}', overrides),", $twig, $setting);
        }

        $field = Source::method(Source::code('src/native/SettingsUi.php'), 'field');
        $this->assertStringContainsString('if (!array_key_exists($key, $overrides))', $field);
        $this->assertStringContainsString('->mode(ControlMode::ReadOnly);', $field);
    }

    public function testBothLayersReadOverridesFromTheProjectMonitorConfigFile(): void
    {
        // Craft 4 and 5: config/project-monitor.php. Craft 6: config/craft/project-monitor.php.
        $this->assertStringContainsString("getConfigFromFile('project-monitor')", Source::code('src/classic/ProjectMonitor.php'));
        $this->assertStringContainsString("config('craft.project-monitor')", Source::code('src/native/SettingsUi.php'));
        $this->assertStringContainsString("CONFIG_FILE = 'config/craft/project-monitor.php';", Source::code('src/native/SettingsUi.php'));
    }

    public function testTheSecurityStringSuggestsEnvVarsOnCraftFive(): void
    {
        $this->assertMatchesRegularExpression("/forms\.autosuggestField\(\{[\s\S]{0,400}name: 'securityString',[\s\S]{0,200}suggestEnvVars: true,/", Source::raw('src/templates/_classic/settings.twig'));
    }

    /**
     * Both pages keep the instructions short and flag env-var support with a tip, the way Craft does.
     */
    public function testBothPagesExplainTheEnvVar(): void
    {
        $classic = Source::raw('src/templates/_classic/settings.twig');
        $native = Source::raw('src/native/SettingsUi.php');

        $this->assertStringContainsString("instructions: 'Outside pings must carry this string to get an answer.'", $classic);
        $this->assertStringContainsString("tip: 'This can be set to an environment variable.'", $classic);
        $this->assertStringContainsString("instructions(t('Outside pings must carry this string to get an answer.'", $native);
        $this->assertStringContainsString("->tip(t('This can be set to an environment variable.'", $native);
    }

}
