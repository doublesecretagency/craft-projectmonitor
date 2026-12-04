<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use doublesecretagency\projectmonitor\core\Projects;
use doublesecretagency\projectmonitor\tests\unit\support\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Custom fields on projects (Lindsey, 2026-12-04): one field layout for every project, designed on
 * the plugin settings page and kept in project config, the way Craft keeps the address field layout.
 *
 * Source-level, since neither layer's element can load outside its own Craft major. Browser checks
 * on Craft 4, 5 and 6 cover the rendering; these guard the wiring that fails quietly on one major.
 */
class FieldLayoutTest extends TestCase
{

    private const CLASSIC_ELEMENT = 'src/classic/elements/Project.php';
    private const NATIVE_ELEMENT = 'src/native/Elements/Project.php';
    private const CLASSIC_LAYOUTS = 'src/classic/FieldLayouts.php';
    private const NATIVE_LAYOUTS = 'src/native/FieldLayouts.php';
    private const CLASSIC_PLUGIN = 'src/classic/ProjectMonitor.php';
    private const NATIVE_PLUGIN = 'src/native/ProjectMonitor.php';

    /** Whitespace collapsed, so formatting can't break a check. */
    private static function flat(string $code): string
    {
        return preg_replace('/\s+/', ' ', $code);
    }

    public static function elements(): array
    {
        return ['classic' => [self::CLASSIC_ELEMENT], 'native' => [self::NATIVE_ELEMENT]];
    }

    public static function layoutServices(): array
    {
        return ['classic' => [self::CLASSIC_LAYOUTS], 'native' => [self::NATIVE_LAYOUTS]];
    }

    public static function builtInFields(): array
    {
        return [
            'classic url' => ['src/classic/fieldlayoutelements/ProjectUrlField.php', 'projectUrl'],
            'classic key' => ['src/classic/fieldlayoutelements/AccessKeyField.php', 'accessKey'],
            'native url' => ['src/native/Elements/ProjectUrlField.php', 'projectUrl'],
            'native key' => ['src/native/Elements/AccessKeyField.php', 'accessKey'],
        ];
    }

    // ========================================================================= //
    // The layout every project uses

    public function testTheConfigPathIsStable(): void
    {
        // Renaming it would orphan every saved layout in project config
        $this->assertSame('projectMonitor.fieldLayouts', Projects::LAYOUT_CONFIG_PATH);
    }

    #[DataProvider('elements')]
    public function testEveryProjectUsesTheSavedLayoutOrTheDefault(string $path): void
    {
        $code = Source::code($path);

        $this->assertMatchesRegularExpression('/^\{\s*return static::fieldLayout\(\);\s*\}$/', Source::method($code, 'getFieldLayout'));
        $this->assertStringContainsString('return (static::savedFieldLayout() ?? static::defaultFieldLayout());', Source::method($code, 'fieldLayout'));
    }

    #[DataProvider('elements')]
    public function testSavingAProjectPointsItAtTheSavedLayout(string $path): void
    {
        $this->assertStringContainsString('$this->fieldLayoutId = static::savedFieldLayout()?->id;', Source::method(Source::code($path), 'beforeSave'));
    }

    public function testBothLayersOfferTheSameBuiltInFields(): void
    {
        $pattern = "/(TitleField|ProjectUrlField|AccessKeyField)::class/";

        preg_match_all($pattern, Source::method(Source::code(self::CLASSIC_ELEMENT), 'nativeFields'), $classic);
        preg_match_all($pattern, Source::method(Source::code(self::NATIVE_ELEMENT), 'nativeFields'), $native);

        $this->assertSame(['TitleField', 'ProjectUrlField', 'AccessKeyField'], $classic[1]);
        $this->assertSame($classic[1], $native[1]);
    }

    public function testTheNativeDefaultIsBuiltInOnePass(): void
    {
        // Building it tab by tab let Craft 6 add the mandatory fields to an extra "Content" tab first,
        // so the designer showed the built-in fields twice (found in the browser, 2026-12-04)
        $default = Source::method(Source::code(self::NATIVE_ELEMENT), 'defaultFieldLayout');

        $this->assertStringContainsString('FieldLayout::createFromConfig([', $default);
        $this->assertStringNotContainsString('->tab(', $default);
    }

    // ========================================================================= //
    // The built-in fields

    #[DataProvider('builtInFields')]
    public function testBuiltInFieldsCanBeMovedButNeverRemoved(string $path, string $attribute): void
    {
        $code = Source::code($path);

        $this->assertStringContainsString('public bool $mandatory = true;', $code);
        $this->assertStringContainsString("public string \$attribute = '{$attribute}';", $code);

        // A saved layout can't switch them off, or point them at another attribute
        $this->assertStringContainsString("unset(\$config['mandatory'], \$config['attribute']", Source::method($code, '__construct'));
        $this->assertStringContainsString("unset(\$fields['mandatory'], \$fields['attribute']", Source::method($code, 'fields'));
    }

    #[DataProvider('builtInFields')]
    public function testBuiltInFieldsKeepTheirTranslatedLabels(string $path): void
    {
        $code = Source::code($path);

        $this->assertStringContainsString('protected function defaultLabel(', $code);
        $this->assertStringContainsString('protected function defaultInstructions(', $code);
    }

    public static function accessKeyFields(): array
    {
        return [
            'classic' => ['src/classic/fieldlayoutelements/AccessKeyField.php'],
            'native' => ['src/native/Elements/AccessKeyField.php'],
        ];
    }

    #[DataProvider('accessKeyFields')]
    public function testTheSelfProjectLeavesOutTheAccessKeyAndItsTab(string $path): void
    {
        // Rendering nothing still left an empty tab on Craft 6; showInForm() drops the tab too
        $this->assertStringContainsString("if (\$element && !empty(\$element->isSelf)) { return false; }", self::flat(Source::method(Source::code($path), 'showInForm')));
    }

    // ========================================================================= //
    // Project config

    #[DataProvider('layoutServices')]
    public function testTheLayoutIsAppliedOnEveryProjectConfigChange(string $path): void
    {
        $register = self::flat(Source::method(Source::code($path), 'register'));

        foreach (['onAdd', 'onUpdate', 'onRemove'] as $method) {
            $this->assertStringContainsString("->{$method}(Projects::LAYOUT_CONFIG_PATH, [self::class, 'handleChanged'])", $register, $method);
        }
    }

    #[DataProvider('layoutServices')]
    public function testApplyingTheLayoutKeepsItsIdAndRelinksEveryProject(string $path): void
    {
        $handler = Source::method(Source::code($path), 'handleChanged');

        $this->assertStringContainsString('$layout->id = Project::savedFieldLayout()?->id;', $handler);
        $this->assertStringContainsString('$layout->uid = key($data);', $handler);
        $this->assertStringContainsString('ensureAllFieldsProcessed()', $handler);
        $this->assertMatchesRegularExpression('/static::_?linkProjects\(\$layout->id\);/', $handler);

        // Removed from project config: back to the default, with no project pointing at a deleted layout
        $this->assertStringContainsString('deleteLayoutsByType(Project::class);', $handler);
        $this->assertMatchesRegularExpression('/static::_?linkProjects\(null\);/', $handler);
    }

    #[DataProvider('layoutServices')]
    public function testSavingWritesProjectConfigUnderOneStableUid(string $path): void
    {
        $save = Source::method(Source::code($path), 'save');

        $this->assertStringContainsString('$layout->uid = ($saved?->uid ?? $layout->uid ??', $save);
        $this->assertStringContainsString('Projects::LAYOUT_CONFIG_PATH, [ $layout->uid => $layout->getConfig(), ]', self::flat($save));
        $this->assertStringContainsString('if (!$layout->validate()) {', $save);
    }

    public function testCraftSixRegistersItsListenersOnlyOnce(): void
    {
        // NativeFields::register() throws on a second registration under the same handle
        $this->assertStringContainsString('if (self::$registered) { return; }', self::flat(Source::method(Source::code(self::NATIVE_LAYOUTS), 'register')));
    }

    public function testCraftFourAndFiveListenBeforeTheConsoleBail(): void
    {
        // `craft up` applies project config from the console, which must still save the layout
        $init = Source::method(Source::code(self::CLASSIC_PLUGIN), 'init');

        $this->assertLessThan(strpos($init, 'getIsConsoleRequest()'), strpos($init, 'FieldLayouts::register();'));
    }

    public function testCraftSixListensOnBoot(): void
    {
        $this->assertStringContainsString('FieldLayouts::register();', Source::method(Source::code(self::NATIVE_PLUGIN), 'boot'));
    }

    // ========================================================================= //
    // The settings page

    public static function plugins(): array
    {
        return ['classic' => [self::CLASSIC_PLUGIN], 'native' => [self::NATIVE_PLUGIN]];
    }

    #[DataProvider('plugins')]
    public function testTheSettingsPageSavesTheLayoutFirst(string $path): void
    {
        $hook = Source::method(Source::code($path), 'beforeSaveSettings');

        $this->assertStringContainsString('$this->isPro()', $hook);
        $this->assertStringContainsString("assembleLayoutFromPost('settings')", $hook);
        $this->assertStringContainsString('return false;', $hook);
        $this->assertStringContainsString('return parent::beforeSaveSettings();', $hook);
    }

    #[DataProvider('plugins')]
    public function testUninstallingRemovesTheLayout(string $path): void
    {
        $this->assertStringContainsString('FieldLayouts::remove();', Source::method(Source::code($path), 'afterUninstall'));
    }

    public function testOnlyProShowsTheDesigner(): void
    {
        $this->assertStringContainsString("'fieldLayout' => (\$this->isPro() ? Project::fieldLayout() : null),", Source::method(Source::code(self::CLASSIC_PLUGIN), 'settingsHtml'));
        $this->assertStringContainsString('{% if fieldLayout %}', Source::raw('src/templates/_classic/settings.twig'));

        $this->assertStringContainsString('$layout = ($this->isPro() ? Project::fieldLayout() : null);', Source::method(Source::code(self::NATIVE_PLUGIN), 'settingsUi'));
        $this->assertStringContainsString('if (null === $this->fieldLayout) { return []; }', self::flat(Source::method(Source::code('src/native/SettingsUi.php'), 'fieldLayoutDesigner')));
    }

    public function testCraftSixPostsTheLayoutUnderTheSettingsNamespace(): void
    {
        // Saved as settings[fieldLayout], which beforeSaveSettings() reads back with the 'settings' namespace
        $designer = Source::method(Source::code('src/native/SettingsUi.php'), 'fieldLayoutDesigner');

        $this->assertStringContainsString("FieldLayoutDesigner::make('fieldLayout')", $designer);
        $this->assertStringContainsString('->elementType(Project::class)', $designer);
    }

}
