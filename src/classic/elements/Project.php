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

namespace doublesecretagency\projectmonitor\elements;

use Craft;
use craft\base\Element;
use craft\db\Query;
use craft\db\Table;
use craft\elements\actions\Delete;
use craft\elements\actions\SetStatus;
use craft\elements\User;
use craft\fieldlayoutelements\TitleField;
use craft\helpers\Db;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use yii\web\Response;
use doublesecretagency\projectmonitor\classic\Compat;
use doublesecretagency\projectmonitor\classic\elements\ProjectQuery;
use doublesecretagency\projectmonitor\classic\fieldlayoutelements\AccessKeyField;
use doublesecretagency\projectmonitor\classic\fieldlayoutelements\ProjectUrlField;
use doublesecretagency\projectmonitor\core\AccessKey;
use doublesecretagency\projectmonitor\core\Projects;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\ProjectMonitor;

/**
 * A site to keep an eye on, for Craft 4 and 5.
 *
 * Craft 6 loads `src/native/Elements/Project.php` instead, under the same class name.
 *
 * @since 1.0.0
 */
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
    private static $_structureId = false;

    /**
     * @var FieldLayout|null The default edit form, once built.
     */
    private static ?FieldLayout $_fieldLayout = null;

    /**
     * @var array Whether each project ID is still an unpublished draft, once looked up.
     */
    private static array $_unpublished = [];

    // ========================================================================= //

    /**
     * @inheritdoc
     */
    public static function displayName(): string
    {
        return Craft::t('project-monitor', 'Project');
    }

    /**
     * @inheritdoc
     */
    public static function lowerDisplayName(): string
    {
        return Craft::t('project-monitor', 'project');
    }

    /**
     * @inheritdoc
     */
    public static function pluralDisplayName(): string
    {
        return Craft::t('project-monitor', 'Projects');
    }

    /**
     * @inheritdoc
     */
    public static function pluralLowerDisplayName(): string
    {
        return Craft::t('project-monitor', 'projects');
    }

    /**
     * @inheritdoc
     */
    public static function refHandle(): ?string
    {
        return 'project';
    }

    /**
     * Craft 4 keeps titles in the content table, which needs this. Craft 5 ignores it.
     *
     * @return bool
     */
    public static function hasContent(): bool
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public static function hasTitles(): bool
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public static function hasStatuses(): bool
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public static function isLocalized(): bool
    {
        return false;
    }

    /**
     * @inheritdoc
     * @return ProjectQuery
     */
    public static function find(): ProjectQuery
    {
        return new ProjectQuery(static::class);
    }

    /**
     * Get the ID of the structure which orders the projects.
     *
     * @return int|null
     */
    public static function structureId(): ?int
    {
        // If not looked up yet, look it up
        if (false === self::$_structureId) {
            // Get the structure
            $structure = Craft::$app->getStructures()->getStructureByUid(Store::STRUCTURE_UID);

            // Remember its ID
            self::$_structureId = ($structure ? (int) $structure->id : null);
        }

        // Return the structure ID
        return self::$_structureId;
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
        $user = Craft::$app->getUser()->getIdentity();

        // Return whether they have the permission
        return ($user && static::_userCan($user, $permission));
    }

    // ========================================================================= //

    /**
     * @inheritdoc
     */
    protected static function defineSources(string $context): array
    {
        return [
            [
                'key' => '*',
                'label' => Craft::t('project-monitor', 'All projects'),
                'criteria' => [],
                'structureId' => static::structureId(),
                'structureEditable' => (Craft::$app->getRequest()->getIsConsoleRequest() || static::currentUserCan(ProjectMonitor::PERMISSION_SAVE)),
                'defaultSort' => ['structure', 'asc'],
            ],
        ];
    }

    /**
     * Exports include every access key, so they need View access keys.
     *
     * @inheritdoc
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

    /**
     * @inheritdoc
     */
    protected static function defineActions(string $source): array
    {
        return [
            SetStatus::class,
            [
                'type' => Delete::class,
                'confirmationMessage' => Craft::t('project-monitor', 'Are you sure you want to delete the selected projects and their ping history?'),
                'successMessage' => Craft::t('project-monitor', 'Projects deleted.'),
            ],
        ];
    }

    /**
     * @inheritdoc
     */
    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
        ];
    }

    /**
     * @inheritdoc
     */
    protected static function defineTableAttributes(): array
    {
        return [
            'projectUrl' => ['label' => Craft::t('project-monitor', 'URL')],
            'accessKey' => ['label' => Craft::t('project-monitor', 'Access Key')],
        ];
    }

    /**
     * @inheritdoc
     */
    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['status', 'projectUrl', 'accessKey'];
    }

    /**
     * Index cell HTML, on Craft 4.
     *
     * @param string $attribute
     * @return string
     */
    protected function tableAttributeHtml(string $attribute): string
    {
        return ($this->_cellHtml($attribute) ?? parent::tableAttributeHtml($attribute));
    }

    /**
     * Index cell HTML, on Craft 5.
     *
     * @param string $attribute
     * @return string
     */
    protected function attributeHtml(string $attribute): string
    {
        return ($this->_cellHtml($attribute) ?? parent::attributeHtml($attribute));
    }

    // ========================================================================= //

    /**
     * @inheritdoc
     */
    protected function defineRules(): array
    {
        // Get the parent rules
        $rules = parent::defineRules();

        // Accept the posted values
        $rules[] = [['projectUrl', 'accessKey'], 'trim'];
        $rules[] = [['projectUrl', 'accessKey'], 'string', 'max' => 255];
        $rules[] = [['projectUrl', 'accessKey'], 'safe'];

        // Validate the URL and access key with the shared rules
        $rules[] = [['projectUrl', 'accessKey'], 'validateProject', 'skipOnEmpty' => false, 'on' => [self::SCENARIO_DEFAULT, self::SCENARIO_LIVE]];

        // Return the rules
        return $rules;
    }

    /**
     * Validate the URL and access key with the shared rules.
     *
     * @param string $attribute
     * @return void
     */
    public function validateProject(string $attribute): void
    {
        // Get the tidy values
        $columns = Projects::normalize([
            'name' => ($this->title ?: '-'),
            'url' => $this->projectUrl,
            'accessKey' => $this->accessKey,
        ], $this->isSelf);

        // Get the errors
        $errors = Projects::validate($columns);

        // Map each column to its attribute
        $key = ('projectUrl' === $attribute ? 'url' : $attribute);

        // If this attribute has an error, add it
        if (isset($errors[$key])) {
            $this->addError($attribute, Craft::t('project-monitor', $errors[$key], ['min' => AccessKey::MIN_LENGTH]));
        }
    }

    /**
     * @inheritdoc
     */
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
        return (Craft::$app->getFields()->getLayoutsByType(static::class)[0] ?? null);
    }

    /**
     * Get the built-in fields, which every layout must include.
     *
     * @return array
     */
    public static function nativeFields(): array
    {
        return [
            ['class' => TitleField::class, 'label' => Craft::t('project-monitor', 'Name')],
            ProjectUrlField::class,
            AccessKeyField::class,
        ];
    }

    /**
     * Get the layout used until one is saved: the built-in fields, with fixed UIDs.
     *
     * @return FieldLayout
     */
    public static function defaultFieldLayout(): FieldLayout
    {
        // If already built, return it
        if (self::$_fieldLayout) {
            return self::$_fieldLayout;
        }

        // Build the edit form, with fixed UIDs
        $layout = new FieldLayout(['type' => static::class]);
        $tab = new FieldLayoutTab([
            'name' => Craft::t('project-monitor', 'Project'),
            'layout' => $layout,
            'uid' => Projects::LAYOUT_UIDS['tab'],
        ]);
        $tab->setElements([
            new TitleField([
                'label' => Craft::t('project-monitor', 'Name'),
                'uid' => Projects::LAYOUT_UIDS['title'],
            ]),
            new ProjectUrlField([
                'uid' => Projects::LAYOUT_UIDS['projectUrl'],
            ]),
            new AccessKeyField([
                'uid' => Projects::LAYOUT_UIDS['accessKey'],
            ]),
        ]);
        $layout->setTabs([$tab]);

        // Remember and return it
        return self::$_fieldLayout = $layout;
    }

    // ========================================================================= //

    /**
     * @inheritdoc
     */
    protected function cpEditUrl(): ?string
    {
        return ($this->id ? "project-monitor/projects/{$this->id}" : null);
    }

    /**
     * @inheritdoc
     */
    public function getPostEditUrl(): ?string
    {
        return UrlHelper::cpUrl('project-monitor/projects');
    }

    /**
     * Breadcrumbs on the edit screen, on Craft 5.
     *
     * @return array
     */
    protected function crumbs(): array
    {
        return $this->_crumbs();
    }

    /**
     * @inheritdoc
     */
    public function prepareEditScreen(Response $response, string $containerId): void
    {
        // Run parent method
        parent::prepareEditScreen($response, $containerId);

        // If running Craft 4, set the breadcrumbs here
        if (Compat::isCraft4()) {
            $response->crumbs($this->_crumbs());
        }
    }

    /**
     * @inheritdoc
     */
    public function canView(User $user): bool
    {
        return static::_userCan($user, ProjectMonitor::PERMISSION_VIEW);
    }

    /**
     * A new project, or one still being created, needs Create projects instead of Save projects.
     * Publishing checks a copy of the draft that looks saved, so the database decides.
     *
     * @inheritdoc
     */
    public function canSave(User $user): bool
    {
        // Whether the project is still being created
        $isNew = (!$this->id || $this->getIsUnpublishedDraft() || static::_isUnpublished($this->id));

        // Return whether the user can create or save it
        return static::_userCan($user, ($isNew ? ProjectMonitor::PERMISSION_CREATE : ProjectMonitor::PERMISSION_SAVE));
    }

    /**
     * This site's own project can't be deleted, only disabled.
     *
     * @inheritdoc
     */
    public function canDelete(User $user): bool
    {
        return (!$this->isSelf && static::_userCan($user, ProjectMonitor::PERMISSION_DELETE));
    }

    /**
     * Without View access keys, a posted key is ignored, so the stored one survives.
     *
     * @inheritdoc
     */
    public function setAttributesFromRequest(array $values): void
    {
        // If the user can't see access keys, drop it
        if (!static::currentUserCan(ProjectMonitor::PERMISSION_VIEW_KEYS)) {
            unset($values['accessKey']);
        }

        // Run parent method
        parent::setAttributesFromRequest($values);
    }

    /**
     * Adds Craft's "Create and add another" to the save menu.
     *
     * @inheritdoc
     */
    public function createAnother(): ?self
    {
        return new static();
    }

    /**
     * @inheritdoc
     */
    public function canDuplicate(User $user): bool
    {
        return false;
    }

    /**
     * @inheritdoc
     */
    public function canCreateDrafts(User $user): bool
    {
        return false;
    }

    // ========================================================================= //

    /**
     * @inheritdoc
     */
    public function beforeSave(bool $isNew): bool
    {
        // Set the structure ID for Element::attributes() and afterSave()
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

    /**
     * @inheritdoc
     */
    public function afterSave(bool $isNew): void
    {
        // If not just propagating to another site
        if (!$this->propagating) {

            // Get the columns
            $columns = [
                'projectUrl' => $this->projectUrl,
                'accessKey' => (('' === trim((string) $this->accessKey)) ? null : trim($this->accessKey)),
                'isSelf' => $this->isSelf,
            ];

            // Save the row
            Db::upsert('{{%'.Store::PROJECTS.'}}', ['id' => $this->id] + $columns, $columns);

            // If new, put it at the end of the order
            if ($isNew && !$this->duplicateOf && $this->structureId) {
                Craft::$app->getStructures()->appendToRoot($this->structureId, $this);
            }

        }

        // Run parent method
        parent::afterSave($isNew);
    }

    // ========================================================================= //

    /**
     * Get the HTML of a custom index cell.
     *
     * @param string $attribute
     * @return string|null HTML, or null to let Craft render it.
     */
    private function _cellHtml(string $attribute): ?string
    {
        switch ($attribute) {
            case 'projectUrl':
                return ($this->projectUrl ? Html::tag('code', Html::encode($this->projectUrl)) : '');
            case 'accessKey':
                if ($this->isSelf) {
                    return Html::tag('span', Craft::t('project-monitor', 'Not needed'), ['class' => 'light']);
                }
                return ($this->accessKey
                    ? Craft::t('project-monitor', 'Set')
                    : Html::tag('span', Craft::t('project-monitor', 'Missing'), ['class' => 'error']));
        }

        // Let Craft render it
        return null;
    }

    /**
     * Whether a user has a project permission. Each one needs Pro, and View projects too.
     *
     * @param User $user
     * @param string $permission One of the plugin's `PERMISSION_*` constants.
     * @return bool
     */
    private static function _userCan(User $user, string $permission): bool
    {
        // If not Pro, bail
        if (!ProjectMonitor::getInstance()->isPro()) {
            return false;
        }

        // Return whether they can view projects, and have the permission
        return ($user->can(ProjectMonitor::PERMISSION_VIEW) && $user->can($permission));
    }

    /**
     * Whether a project is still an unpublished draft in the database.
     *
     * @param int $id
     * @return bool
     */
    private static function _isUnpublished(int $id): bool
    {
        // Return whether its element row is still a draft
        return static::$_unpublished[$id] ??= (bool) (new Query())
            ->from(Table::ELEMENTS)
            ->where(['id' => $id])
            ->andWhere(['not', ['draftId' => null]])
            ->exists();
    }

    /**
     * Get the breadcrumbs of the edit screen.
     *
     * @return array
     */
    private function _crumbs(): array
    {
        return [
            [
                'label' => ProjectMonitor::getInstance()->getDisplayName(),
                'url' => UrlHelper::cpUrl('project-monitor'),
            ],
            [
                'label' => static::pluralDisplayName(),
                'url' => UrlHelper::cpUrl('project-monitor/projects'),
            ],
        ];
    }

}
