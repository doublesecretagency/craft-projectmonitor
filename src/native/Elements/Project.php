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

declare(strict_types=1);

namespace doublesecretagency\projectmonitor\elements;

use CraftCms\Cms\Element\Actions\Delete;
use CraftCms\Cms\Element\Actions\SetStatus;
use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\LayoutElements\TitleField;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\Structures;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\User\Elements\User;
use CraftCms\RulesetValidation\Attributes\Ruleset;
use doublesecretagency\projectmonitor\core\AccessKey;
use doublesecretagency\projectmonitor\core\Projects;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\native\Elements\AccessKeyField;
use doublesecretagency\projectmonitor\native\Elements\ProjectQuery;
use doublesecretagency\projectmonitor\native\Elements\ProjectUrlField;
use doublesecretagency\projectmonitor\native\Elements\ProjectRules;
use doublesecretagency\projectmonitor\ProjectMonitor;
use Illuminate\Support\Facades\DB;
use Stringable;

use function CraftCms\Cms\cp_url;
use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\t;

/**
 * A site to keep an eye on, for Craft 6.
 *
 * Craft 4 and 5 load `src/classic/elements/Project.php` instead, under the same class name.
 *
 * @since 1.0.0
 */
#[Ruleset(ProjectRules::class)]
class Project extends Element
{

    /**
     * @var string|null Address of the site. (`url` is taken by Element.)
     */
    public ?string $projectUrl = null;

    /**
     * @var string|null String which the site expects with each ping.
     */
    public ?string $accessKey = null;

    /**
     * @var bool Whether this is the project for this site.
     */
    public bool $isSelf = false;

    /**
     * @var int|null|false ID of the structure, once looked up.
     */
    private static int|null|false $structureIdCache = false;

    /**
     * @var array Whether each project ID is still an unpublished draft, once looked up.
     */
    private static array $unpublishedCache = [];

    // ========================================================================= //

    public static function displayName(): string
    {
        return t('Project', category: 'project-monitor');
    }

    public static function lowerDisplayName(): string
    {
        return t('project', category: 'project-monitor');
    }

    public static function pluralDisplayName(): string
    {
        return t('Projects', category: 'project-monitor');
    }

    public static function pluralLowerDisplayName(): string
    {
        return t('projects', category: 'project-monitor');
    }

    public static function refHandle(): ?string
    {
        return 'project';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    public static function hasStatuses(): bool
    {
        return true;
    }

    public static function isLocalized(): bool
    {
        return false;
    }

    public static function hasStructures(): bool
    {
        return true;
    }

    public static function find(): ProjectQuery
    {
        return new ProjectQuery();
    }

    /**
     * Get the ID of the structure which orders the projects.
     *
     * @return int|null
     */
    public static function structureId(): ?int
    {
        // If not looked up yet, look it up
        if (false === self::$structureIdCache) {
            self::$structureIdCache = Structures::getStructureByUid(Store::STRUCTURE_UID)?->id;
        }

        // Return the structure ID
        return self::$structureIdCache;
    }

    /**
     * Whether the current user has a project permission.
     *
     * @param string $permission One of the plugin's `PERMISSION_*` constants.
     * @return bool
     */
    public static function currentUserCan(string $permission): bool
    {
        // Get the current user
        $user = currentUser();

        // Return whether they have the permission
        return ($user && static::userCan($user, $permission));
    }

    /**
     * Whether a project is still an unpublished draft in the database.
     *
     * @param int $id
     * @return bool
     */
    private static function isUnpublished(int $id): bool
    {
        // Return whether its element row is still a draft
        return static::$unpublishedCache[$id] ??= DB::table(Table::ELEMENTS)
            ->where('id', $id)
            ->whereNotNull('draftId')
            ->exists();
    }

    /**
     * Whether a user has a project permission. Each one needs Pro, and View projects too.
     *
     * @param object $user A Craft user, or the user from `currentUser()`, which is a different class.
     * @param string $permission One of the plugin's `PERMISSION_*` constants.
     * @return bool
     */
    private static function userCan(object $user, string $permission): bool
    {
        // If not Pro, bail
        if (!ProjectMonitor::getInstance()->isPro()) {
            return false;
        }

        // Return whether they can view projects, and have the permission
        return ($user->can(ProjectMonitor::PERMISSION_VIEW) && $user->can($permission));
    }

    // ========================================================================= //

    protected static function defineSources(string $context): array
    {
        return [
            [
                'key' => '*',
                'label' => t('All projects', category: 'project-monitor'),
                'criteria' => [],
                'structureId' => static::structureId(),
                'structureEditable' => (app()->runningInConsole() || static::currentUserCan(ProjectMonitor::PERMISSION_SAVE)),
                'defaultSort' => ['structure', 'asc'],
            ],
        ];
    }

    /**
     * Exports include every access key, so they need View access keys.
     */
    protected static function defineExporters(string $source): array
    {
        // If the user can't see access keys, offer no exports
        if (!static::currentUserCan(ProjectMonitor::PERMISSION_VIEW_KEYS)) {
            return [];
        }

        // Run parent method
        return parent::defineExporters($source);
    }

    protected static function defineActions(string $source): array
    {
        return [
            SetStatus::class,
            new Delete([
                'confirmationMessage' => t('Are you sure you want to delete the selected projects and their ping history?', category: 'project-monitor'),
                'successMessage' => t('Projects deleted.', category: 'project-monitor'),
            ]),
        ];
    }

    protected static function defineSortOptions(): array
    {
        return [
            'title' => t('Title'),
        ];
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'projectUrl' => ['label' => t('URL', category: 'project-monitor')],
            'accessKey' => ['label' => t('Access Key', category: 'project-monitor')],
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['status', 'projectUrl', 'accessKey'];
    }

    protected function attributeHtml(string $attribute): string|Stringable
    {
        return match ($attribute) {
            'projectUrl' => ($this->projectUrl ? Html::tag('code', Html::encode($this->projectUrl)) : ''),
            'accessKey' => match (true) {
                $this->isSelf => Html::tag('span', t('Not needed', category: 'project-monitor'), ['class' => 'light']),
                (bool) $this->accessKey => t('Set', category: 'project-monitor'),
                default => Html::tag('span', t('Missing', category: 'project-monitor'), ['class' => 'error']),
            },
            default => parent::attributeHtml($attribute),
        };
    }

    // ========================================================================= //

    public function getFieldLayout(): ?FieldLayout
    {
        return static::fieldLayout();
    }

    /**
     * Get the field layout which every project uses: the one saved in the plugin settings, or the default.
     *
     * @return FieldLayout
     */
    public static function fieldLayout(): FieldLayout
    {
        return (static::savedFieldLayout() ?? static::defaultFieldLayout());
    }

    /**
     * Get the field layout saved in the plugin settings, if any.
     *
     * @return FieldLayout|null
     */
    public static function savedFieldLayout(): ?FieldLayout
    {
        return Fields::getLayoutsByType(static::class)->first();
    }

    /**
     * Get the built-in fields, which every layout must include.
     *
     * @return array
     */
    public static function nativeFields(): array
    {
        return [
            ['class' => TitleField::class, 'label' => t('Name', category: 'project-monitor')],
            ProjectUrlField::class,
            AccessKeyField::class,
        ];
    }

    /**
     * Get the layout used until one is saved: the built-in fields, with the same fixed UIDs as Craft 4 and 5.
     *
     * @return FieldLayout
     */
    public static function defaultFieldLayout(): FieldLayout
    {
        return once(static fn (): FieldLayout => FieldLayout::createFromConfig([
            // Built in one pass, so Craft doesn't add a second tab for the built-in fields
            'type' => static::class,
            'tabs' => [[
                'name' => t('Project', category: 'project-monitor'),
                'uid' => Projects::LAYOUT_UIDS['tab'],
                'elements' => [
                    ['type' => TitleField::class, 'label' => t('Name', category: 'project-monitor'), 'uid' => Projects::LAYOUT_UIDS['title']],
                    ['type' => ProjectUrlField::class, 'uid' => Projects::LAYOUT_UIDS['projectUrl']],
                    ['type' => AccessKeyField::class, 'uid' => Projects::LAYOUT_UIDS['accessKey']],
                ],
            ]],
        ]));
    }

    protected function cpEditUrl(): ?string
    {
        return ($this->id ? "project-monitor/projects/{$this->id}" : null);
    }

    public function getPostEditUrl(): ?string
    {
        return cp_url('project-monitor/projects');
    }

    protected function crumbs(): array
    {
        return [
            [
                'label' => ProjectMonitor::getInstance()->getDisplayName(),
                'url' => cp_url('project-monitor'),
            ],
            [
                'label' => static::pluralDisplayName(),
                'url' => cp_url('project-monitor/projects'),
            ],
        ];
    }

    public function canView(User $user): bool
    {
        return static::userCan($user, ProjectMonitor::PERMISSION_VIEW);
    }

    /**
     * A new project, or one still being created, needs Create projects instead of Save projects.
     * Publishing checks a copy of the draft that looks saved, so the database decides.
     */
    public function canSave(User $user): bool
    {
        // Whether the project is still being created
        $isNew = (!$this->id || $this->getIsUnpublishedDraft() || static::isUnpublished($this->id));

        // Return whether the user can create or save it
        return static::userCan($user, ($isNew ? ProjectMonitor::PERMISSION_CREATE : ProjectMonitor::PERMISSION_SAVE));
    }

    /**
     * This site's own project can't be deleted, only disabled.
     */
    public function canDelete(User $user): bool
    {
        return (!$this->isSelf && static::userCan($user, ProjectMonitor::PERMISSION_DELETE));
    }

    /**
     * Never take `isSelf` from a request, since it decides whether a ping skips HTTP.
     * Without View access keys, a posted key is ignored too, so the stored one survives.
     */
    public function setAttributesFromRequest(array $values): void
    {
        // Drop the protected attribute
        unset($values['isSelf']);

        // If the user can't see access keys, drop it
        if (!static::currentUserCan(ProjectMonitor::PERMISSION_VIEW_KEYS)) {
            unset($values['accessKey']);
        }

        // Run parent method
        parent::setAttributesFromRequest($values);
    }

    /**
     * Adds Craft's "Create and add another" to the save menu.
     */
    public function createAnother(): ?self
    {
        return new static();
    }

    public function canDuplicate(User $user): bool
    {
        return false;
    }

    public function canCreateDrafts(User $user): bool
    {
        return false;
    }

    // ========================================================================= //

    public function beforeSave(bool $isNew): bool
    {
        // Set the structure ID for afterSave()
        $this->structureId = static::structureId();

        // Use the saved field layout, if there is one
        $this->fieldLayoutId = static::savedFieldLayout()?->id;

        // This site's own project never stores a key
        if ($this->isSelf) {
            $this->accessKey = null;
        }

        // If any other project has no key yet, give it one
        if (!$this->isSelf && '' === trim((string) $this->accessKey)) {
            $this->accessKey = AccessKey::generate();
        }

        // Run parent method
        return parent::beforeSave($isNew);
    }

    public function afterSave(bool $isNew): void
    {
        // If not just propagating to another site
        if (!$this->propagating) {

            // Get the current time
            $now = gmdate('Y-m-d H:i:s');

            // Get the columns
            $columns = [
                'projectUrl' => (string) $this->projectUrl,
                'accessKey' => (('' === trim((string) $this->accessKey)) ? null : trim((string) $this->accessKey)),
                'isSelf' => $this->isSelf,
                'dateUpdated' => $now,
            ];

            // Save the row
            DB::table(Store::PROJECTS)->upsert(
                [['id' => $this->id, 'dateCreated' => $now, 'uid' => (string) \Illuminate\Support\Str::uuid()] + $columns],
                ['id'],
                array_keys($columns),
            );

            // If new, put it at the end of the order
            if ($isNew && !$this->duplicateOf && $this->structureId) {
                Structures::appendToRoot($this->structureId, $this);
            }

        }

        // Run parent method
        parent::afterSave($isNew);
    }

}
