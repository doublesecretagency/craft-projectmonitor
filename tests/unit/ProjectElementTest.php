<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

namespace doublesecretagency\projectmonitor\tests\unit;

use craft\base\Element;
use craft\elements\User;
use doublesecretagency\projectmonitor\classic\elements\ProjectQuery as ClassicProjectQuery;
use doublesecretagency\projectmonitor\core\Projects;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\elements\Project;
use doublesecretagency\projectmonitor\tests\unit\support\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

// The sandbox's autoloader doesn't include this package's autoload-dev
require_once __DIR__.'/support/Source.php';

/**
 * The Project element type, on both layers.
 *
 * On Craft 5 the loader hands back the classic element, so its pure static methods are
 * called directly. Anything reaching for the plugin instance or `Craft::$app` is read as
 * source instead, side by side with the native element.
 *
 * DualLayerTest already holds the rules both elements share word for word (structure UID,
 * layout UIDs, canDelete, canView, drafts). This file covers the rest.
 */
class ProjectElementTest extends TestCase
{

    /** @var string Classic element, comments stripped. */
    private string $classic;

    /** @var string Native element, comments stripped. */
    private string $native;

    protected function setUp(): void
    {
        $this->classic = Source::code('src/classic/elements/Project.php');
        $this->native = Source::code('src/native/Elements/Project.php');
    }

    /**
     * A project, built without Craft's constructor.
     */
    private function project(bool $isSelf): Project
    {
        // Build it bare
        $project = (new ReflectionClass(Project::class))->newInstanceWithoutConstructor();
        $project->isSelf = $isSelf;

        // Return it
        return $project;
    }

    /**
     * A user, built without Craft's constructor.
     */
    private function user(): User
    {
        return (new ReflectionClass(User::class))->newInstanceWithoutConstructor();
    }

    // ========================================================================= //
    // The classic element, through the loader

    public function testTheLoaderHandsCraftFiveTheClassicElement(): void
    {
        $file = (new ReflectionClass(Project::class))->getFileName();

        $this->assertStringEndsWith('/src/classic/elements/Project.php', $file);
        $this->assertTrue(is_subclass_of(Project::class, Element::class));
    }

    public function testTheClassicElementShape(): void
    {
        $this->assertSame('project', Project::refHandle());
        $this->assertTrue(Project::hasTitles());
        $this->assertTrue(Project::hasStatuses());
        $this->assertFalse(Project::isLocalized());

        // Craft 4 keeps titles in the content table
        $this->assertTrue(Project::hasContent());
    }

    public function testTheClassicCustomAttributeDefaults(): void
    {
        $defaults = (new ReflectionClass(Project::class))->getDefaultProperties();

        $this->assertNull($defaults['projectUrl']);
        $this->assertNull($defaults['securityString']);
        $this->assertFalse($defaults['isSelf']);

        // `url` is Element's own (through getUrl()), so the address can't use it
        $this->assertSame(Element::class, (new ReflectionMethod(Project::class, 'getUrl'))->getDeclaringClass()->getName());
        $this->assertArrayNotHasKey('url', $defaults);
    }

    public function testThisSitesProjectCannotBeDeleted(): void
    {
        // isSelf short-circuits before the permission check, so no Craft is needed
        $this->assertFalse($this->project(true)->canDelete($this->user()));
    }

    public function testProjectsCannotBeDuplicatedOrDrafted(): void
    {
        $this->assertFalse($this->project(false)->canDuplicate($this->user()));
        $this->assertFalse($this->project(false)->canCreateDrafts($this->user()));
    }

    public function testTheClassicDefaultColumnsAreStatusUrlAndString(): void
    {
        $method = new ReflectionMethod(Project::class, 'defineDefaultTableAttributes');
        $method->setAccessible(true);

        $this->assertSame(['status', 'projectUrl', 'securityString'], $method->invoke(null, '*'));
    }

    public function testTheClassicQueryIsTheClassicProjectQuery(): void
    {
        $this->assertSame(ClassicProjectQuery::class, (string) (new ReflectionMethod(Project::class, 'find'))->getReturnType());
    }

    // ========================================================================= //
    // Both layers agree

    public static function sharedRules(): array
    {
        return [
            'ref handle' => ["return 'project';"],
            'custom url attribute' => ['public ?string $projectUrl = null;'],
            'custom string attribute' => ['public ?string $securityString = null;'],
            'custom self attribute' => ['public bool $isSelf = false;'],
            'permissions need pro' => ["if (!ProjectMonitor::getInstance()->isPro()) {\n            return false;\n        }"],
            'structure source' => ["'structureId' => static::structureId(),"],
            'structure order' => ["'defaultSort' => ['structure', 'asc'],"],
            'one source' => ["'key' => '*',"],
            'default columns' => ["return ['status', 'projectUrl', 'securityString'];"],
            'status action' => ['SetStatus::class,'],
            'post edit url' => ["('project-monitor/projects')"],
            'structure looked up by uid' => ['getStructureByUid(Store::STRUCTURE_UID)'],
            'append only new' => ['if ($isNew && !$this->duplicateOf && $this->structureId)'],
            'structure set before save' => ['$this->structureId = static::structureId();'],
        ];
    }

    #[DataProvider('sharedRules')]
    public function testBothElementsShare(string $needle): void
    {
        $this->assertStringContainsString($needle, $this->classic, 'classic');
        $this->assertStringContainsString($needle, $this->native, 'native');
    }

    public static function falseAbilities(): array
    {
        return [
            'canDuplicate' => ['canDuplicate'],
            'canCreateDrafts' => ['canCreateDrafts'],
        ];
    }

    #[DataProvider('falseAbilities')]
    public function testBothElementsRefuse(string $method): void
    {
        $this->assertMatchesRegularExpression('/^\{\s*return false;\s*\}$/', Source::method($this->classic, $method), 'classic');
        $this->assertMatchesRegularExpression('/^\{\s*return false;\s*\}$/', Source::method($this->native, $method), 'native');
    }

    public function testCanViewNeedsViewProjectsOnBothLayers(): void
    {
        // The security string has its own permission, so viewing no longer needs Save
        $this->assertMatchesRegularExpression('/^\{\s*return static::_?userCan\(\$user, ProjectMonitor::PERMISSION_VIEW\);\s*\}$/', Source::method($this->classic, 'canView'));
        $this->assertMatchesRegularExpression('/^\{\s*return static::_?userCan\(\$user, ProjectMonitor::PERMISSION_VIEW\);\s*\}$/', Source::method($this->native, 'canView'));
    }

    public function testBothElementsShareTheStaticShape(): void
    {
        foreach (['classic' => $this->classic, 'native' => $this->native] as $layer => $code) {
            $this->assertMatchesRegularExpression('/^\{\s*return true;\s*\}$/', Source::method($code, 'hasTitles'), $layer);
            $this->assertMatchesRegularExpression('/^\{\s*return true;\s*\}$/', Source::method($code, 'hasStatuses'), $layer);
            $this->assertMatchesRegularExpression('/^\{\s*return false;\s*\}$/', Source::method($code, 'isLocalized'), $layer);
        }
    }

    public function testBothElementsHaveTheSameTableAttributes(): void
    {
        preg_match_all("/'(\w+)' => \['label' =>/", Source::method($this->classic, 'defineTableAttributes'), $classic);
        preg_match_all("/'(\w+)' => \['label' =>/", Source::method($this->native, 'defineTableAttributes'), $native);

        $this->assertSame(['projectUrl', 'securityString'], $classic[1]);
        $this->assertSame($classic[1], $native[1]);
    }

    public function testBothElementsRenderTheSameCells(): void
    {
        // The string itself never reaches the index, only whether it's set
        foreach (['classic' => $this->classic, 'native' => $this->native] as $layer => $code) {
            $this->assertStringContainsString("Html::tag('code', Html::encode(\$this->projectUrl))", $code, $layer);
            $this->assertStringContainsString("'Not needed'", $code, $layer);
            $this->assertStringContainsString("'Set'", $code, $layer);
            $this->assertStringContainsString("'Missing'", $code, $layer);
            $this->assertStringNotContainsString('Html::encode($this->securityString)', $code, $layer);
        }
    }

    public function testBothElementsSortOnlyByTitle(): void
    {
        $this->assertStringContainsString("'title' => Craft::t('app', 'Title'),", Source::method($this->classic, 'defineSortOptions'));
        $this->assertStringContainsString("'title' => t('Title'),", Source::method($this->native, 'defineSortOptions'));
    }

    public function testBothElementsWarnBeforeDeletingPingHistory(): void
    {
        $message = 'Are you sure you want to delete the selected projects and their ping history?';

        $this->assertStringContainsString("'type' => Delete::class,", $this->classic);
        $this->assertStringContainsString($message, $this->classic);
        $this->assertStringContainsString('new Delete([', $this->native);
        $this->assertStringContainsString($message, $this->native);
    }

    public function testOnlySaveProjectsMayReorderProjects(): void
    {
        $this->assertStringContainsString("'structureEditable' => (Craft::\$app->getRequest()->getIsConsoleRequest() || static::currentUserCan(ProjectMonitor::PERMISSION_SAVE)),", $this->classic);
        $this->assertStringContainsString("'structureEditable' => (app()->runningInConsole() || static::currentUserCan(ProjectMonitor::PERMISSION_SAVE)),", $this->native);
    }

    public function testTheNativeElementDeclaresItsStructure(): void
    {
        // Craft 6 asks; Craft 4 and 5 read the source's structureId
        $this->assertMatchesRegularExpression('/^\{\s*return true;\s*\}$/', Source::method($this->native, 'hasStructures'));
    }

    // ========================================================================= //
    // Field layout

    public function testTheLayoutUidsAreDistinctVersionFourUuids(): void
    {
        $uuid = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

        $this->assertSame(['tab', 'title', 'projectUrl', 'securityString'], array_keys(Projects::LAYOUT_UIDS));
        foreach (Projects::LAYOUT_UIDS as $key => $uid) {
            $this->assertMatchesRegularExpression($uuid, $uid, $key);
        }
        $this->assertMatchesRegularExpression($uuid, Store::STRUCTURE_UID);

        // A reused UID would make Craft treat two layout elements as one
        $all = array_merge(array_values(Projects::LAYOUT_UIDS), [Store::STRUCTURE_UID]);
        $this->assertSame($all, array_values(array_unique($all)));
    }

    public function testBothLayoutsGiveTheTabItsFixedUid(): void
    {
        $this->assertStringContainsString("'uid' => Projects::LAYOUT_UIDS['tab'],", Source::method($this->classic, 'getFieldLayout'));
        $this->assertStringContainsString("\$tab->uid = Projects::LAYOUT_UIDS['tab'];", Source::method($this->native, 'getFieldLayout'));
    }

    public function testBothLayoutsHaveTheSameFieldsInTheSameOrder(): void
    {
        $pattern = '/new (TitleField|TextField|SecurityStringField)\(\[/';

        preg_match_all($pattern, Source::method($this->classic, 'getFieldLayout'), $classic);
        preg_match_all($pattern, Source::method($this->native, 'getFieldLayout'), $native);

        $this->assertSame(['TitleField', 'TextField', 'SecurityStringField'], $classic[1]);
        $this->assertSame($classic[1], $native[1]);
    }

    public function testTheUrlIsRequiredOnBothLayouts(): void
    {
        foreach (['classic' => $this->classic, 'native' => $this->native] as $layer => $code) {
            $this->assertMatchesRegularExpression("/'attribute' => 'projectUrl',[\s\S]{0,300}'required' => true,/", Source::method($code, 'getFieldLayout'), $layer);
        }
    }

    public function testEachLayerUsesItsOwnSecurityStringField(): void
    {
        $this->assertStringContainsString('use doublesecretagency\projectmonitor\classic\fieldlayoutelements\SecurityStringField;', $this->classic);
        $this->assertStringContainsString('use doublesecretagency\projectmonitor\native\Elements\SecurityStringField;', $this->native);
    }

    // ========================================================================= //
    // Validation and saving

    public function testBothLayersValidateWithTheSharedRules(): void
    {
        $classic = Source::method($this->classic, 'validateProject');
        $native = Source::code('src/native/Elements/ProjectRules.php');

        foreach (['classic' => $classic, 'native' => $native] as $layer => $code) {
            $this->assertStringContainsString('Projects::validate(', $code, $layer);
            $this->assertStringContainsString('Projects::normalize([', $code, $layer);
            $this->assertStringContainsString("'name' => (\$this->", $code, $layer);
            $this->assertStringContainsString("['min' => SecurityString::MIN_LENGTH]", $code, $layer);
        }

        // The element's `projectUrl` is the shared rules' `url`
        $this->assertStringContainsString("\$key = ('projectUrl' === \$attribute ? 'url' : \$attribute);", $classic);
        $this->assertStringContainsString("\$this->sharedRule('projectUrl', 'url', \$live)", $native);
        $this->assertStringContainsString("\$this->sharedRule('securityString', 'securityString', \$live)", $native);
    }

    public function testBothLayersTrimThePostedValues(): void
    {
        $this->assertStringContainsString("\$rules[] = [['projectUrl', 'securityString'], 'trim'];", $this->classic);
        $this->assertStringContainsString("foreach (['projectUrl', 'securityString'] as \$attribute)", Source::code('src/native/Elements/ProjectRules.php'));
    }

    public function testOnlyTheUrlAndStringArePostable(): void
    {
        // isSelf decides whether a ping skips HTTP, so it must never be posted
        $this->assertStringContainsString("\$rules[] = [['projectUrl', 'securityString'], 'safe'];", $this->classic);
        $this->assertDoesNotMatchRegularExpression("/'isSelf'[^\\n]*'safe'/", $this->classic);

        // On Craft 6 every rule key is postable, so the rules name exactly the two attributes
        preg_match_all("/\\\$rules\['(\w+)'\]\s*=/", Source::code('src/native/Elements/ProjectRules.php'), $keys);
        $this->assertSame(['projectUrl', 'securityString'], $keys[1]);

        // Craft 6 sets any public property from a request, so the element drops isSelf itself
        $this->assertMatchesRegularExpression("/unset\(\\\$values\['isSelf'\]\);[\s\S]*parent::setAttributesFromRequest\(\\\$values\);/", Source::method($this->native, 'setAttributesFromRequest'));
    }

    public function testBothLayersSaveTheSameColumns(): void
    {
        foreach (['classic' => $this->classic, 'native' => $this->native] as $layer => $code) {
            $save = Source::method($code, 'afterSave');

            $this->assertStringContainsString("'projectUrl' =>", $save, $layer);
            $this->assertStringContainsString("'securityString' => (('' === trim((string) \$this->securityString)) ? null :", $save, $layer);
            $this->assertStringContainsString("'isSelf' => \$this->isSelf,", $save, $layer);
            $this->assertStringContainsString('if (!$this->propagating)', $save, $layer);
        }

        $this->assertStringContainsString("Db::upsert('{{%'.Store::PROJECTS.'}}', ['id' => \$this->id] + \$columns, \$columns);", $this->classic);
        $this->assertStringContainsString('DB::table(Store::PROJECTS)->upsert(', $this->native);
    }

    // ========================================================================= //
    // Queries

    public function testBothQueriesSelectTheProjectColumns(): void
    {
        $classic = Source::code('src/classic/elements/ProjectQuery.php');
        $native = Source::code('src/native/Elements/ProjectQuery.php');

        foreach (['projectUrl', 'securityString', 'isSelf'] as $column) {
            $this->assertStringContainsString("\"{\$table}.{$column}\",", $classic, $column);
            $this->assertStringContainsString("\"{\$table}.{$column} as {$column}\",", $native, $column);
        }
    }

    public function testBothQueriesFollowTheStructure(): void
    {
        $this->assertStringContainsString('$this->structureId = Project::structureId();', Source::code('src/classic/elements/ProjectQuery.php'));
        $this->assertStringContainsString('$this->structureId(Project::structureId());', Source::code('src/native/Elements/ProjectQuery.php'));
    }

    public function testBothQueriesFilterByThisSitesProject(): void
    {
        foreach (['src/classic/elements/ProjectQuery.php', 'src/native/Elements/ProjectQuery.php'] as $path) {
            $this->assertStringContainsString('public function isSelf(?bool $value = true): static', Source::code($path), $path);
        }
    }

}
