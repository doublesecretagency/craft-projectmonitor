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
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\FieldLayout\LayoutElements\TextField;
use CraftCms\Cms\FieldLayout\LayoutElements\TitleField;
use CraftCms\Cms\Support\Facades\Structures;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\User\Elements\User;
use CraftCms\RulesetValidation\Attributes\Ruleset;
use doublesecretagency\projectmonitor\core\Projects;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\native\Elements\ProjectQuery;
use doublesecretagency\projectmonitor\native\Elements\ProjectRules;
use doublesecretagency\projectmonitor\native\Elements\SecurityStringField;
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
    public ?string $securityString = null;

    /**
     * @var bool Whether this is the project for this site.
     */
    public bool $isSelf = false;

    /**
     * @var int|null|false ID of the structure, once looked up.
     */
    private static int|null|false $structureIdCache = false;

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
     * Whether the current user may add, edit, delete and reorder projects.
     *
     * @return bool
     */
    public static function currentUserCanManage(): bool
    {
        // Get the current user
        $user = currentUser();

        // Return whether they may manage projects
        return ($user && ProjectMonitor::getInstance()->isPro() && $user->can(ProjectMonitor::PERMISSION_MANAGE));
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
                'structureEditable' => (app()->runningInConsole() || static::currentUserCanManage()),
                'defaultSort' => ['structure', 'asc'],
            ],
        ];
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
            'securityString' => ['label' => t('Security String', category: 'project-monitor')],
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['status', 'projectUrl', 'securityString'];
    }

    protected function attributeHtml(string $attribute): string|Stringable
    {
        return match ($attribute) {
            'projectUrl' => ($this->projectUrl ? Html::tag('code', Html::encode($this->projectUrl)) : ''),
            'securityString' => match (true) {
                $this->isSelf => Html::tag('span', t('From this site’s settings', category: 'project-monitor'), ['class' => 'light']),
                (bool) $this->securityString => t('Set', category: 'project-monitor'),
                default => Html::tag('span', t('Missing', category: 'project-monitor'), ['class' => 'error']),
            },
            default => parent::attributeHtml($attribute),
        };
    }

    // ========================================================================= //

    public function getFieldLayout(): ?FieldLayout
    {
        return once(static function (): FieldLayout {
            // Build the edit form, with the same fixed UIDs as Craft 4 and 5
            $layout = FieldLayout::make(static::class)->tab(
                t('Project', category: 'project-monitor'),
                static fn (FieldLayoutTab $tab) => $tab->add(
                    new TitleField([
                        'label' => t('Name', category: 'project-monitor'),
                        'uid' => Projects::LAYOUT_UIDS['title'],
                    ]),
                    new TextField([
                        'attribute' => 'projectUrl',
                        'label' => t('URL', category: 'project-monitor'),
                        'instructions' => t('The site’s address, like `https://www.example.com`. Pings always use https.', category: 'project-monitor'),
                        'required' => true,
                        'uid' => Projects::LAYOUT_UIDS['projectUrl'],
                    ]),
                    new SecurityStringField([
                        'attribute' => 'securityString',
                        'label' => t('Security String', category: 'project-monitor'),
                        'instructions' => t('Must match the security string set in Project Monitor on that site. Usually it lives in that site’s .env file, as PROJECT_MONITOR_SECURITY_STRING.', category: 'project-monitor'),
                        'uid' => Projects::LAYOUT_UIDS['securityString'],
                    ]),
                ),
            );

            // Give the tab its fixed UID
            foreach ($layout->getTabs() as $tab) {
                $tab->uid = Projects::LAYOUT_UIDS['tab'];
            }

            // Return the layout
            return $layout;
        });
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

    /**
     * Opening a project shows its security string, so it needs Manage projects too.
     */
    public function canView(User $user): bool
    {
        return $this->canSave($user);
    }

    public function canSave(User $user): bool
    {
        return (ProjectMonitor::getInstance()->isPro() && $user->can(ProjectMonitor::PERMISSION_MANAGE));
    }

    /**
     * This site's own project can't be deleted, only disabled.
     */
    public function canDelete(User $user): bool
    {
        return (!$this->isSelf && $this->canSave($user));
    }

    /**
     * Never take `isSelf` from a request. It decides whose security string a ping carries.
     */
    public function setAttributesFromRequest(array $values): void
    {
        // Drop the protected attribute
        unset($values['isSelf']);

        // Run parent method
        parent::setAttributesFromRequest($values);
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

        // This site's own project never stores a string
        if ($this->isSelf) {
            $this->securityString = null;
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
                'securityString' => (('' === trim((string) $this->securityString)) ? null : trim((string) $this->securityString)),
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
