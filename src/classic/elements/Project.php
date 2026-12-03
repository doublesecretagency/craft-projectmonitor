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
use craft\elements\actions\Delete;
use craft\elements\actions\SetStatus;
use craft\elements\User;
use craft\fieldlayoutelements\TextField;
use craft\fieldlayoutelements\TitleField;
use craft\helpers\Db;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use yii\web\Response;
use doublesecretagency\projectmonitor\classic\Compat;
use doublesecretagency\projectmonitor\classic\elements\ProjectQuery;
use doublesecretagency\projectmonitor\classic\fieldlayoutelements\SecurityStringField;
use doublesecretagency\projectmonitor\core\Projects;
use doublesecretagency\projectmonitor\core\SecurityString;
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
    public ?string $securityString = null;

    /**
     * @var bool Whether this is the project for this site.
     */
    public bool $isSelf = false;

    /**
     * @var int|null|false ID of the structure, once looked up.
     */
    private static $_structureId = false;

    /**
     * @var FieldLayout|null The edit form, once built.
     */
    private static ?FieldLayout $_fieldLayout = null;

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
     * Whether the current user may add, edit, delete and reorder projects.
     *
     * @return bool
     */
    public static function currentUserCanManage(): bool
    {
        // Get the current user
        $user = Craft::$app->getUser()->getIdentity();

        // Return whether they may manage projects
        return ($user && ProjectMonitor::getInstance()->isPro() && $user->can(ProjectMonitor::PERMISSION_MANAGE));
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
                'structureEditable' => (Craft::$app->getRequest()->getIsConsoleRequest() || static::currentUserCanManage()),
                'defaultSort' => ['structure', 'asc'],
            ],
        ];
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
            'securityString' => ['label' => Craft::t('project-monitor', 'Security String')],
        ];
    }

    /**
     * @inheritdoc
     */
    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['status', 'projectUrl', 'securityString'];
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
        $rules[] = [['projectUrl', 'securityString'], 'trim'];
        $rules[] = [['projectUrl', 'securityString'], 'string', 'max' => 255];
        $rules[] = [['projectUrl', 'securityString'], 'safe'];

        // Validate the URL and security string with the shared rules
        $rules[] = [['projectUrl', 'securityString'], 'validateProject', 'skipOnEmpty' => false, 'on' => [self::SCENARIO_DEFAULT, self::SCENARIO_LIVE]];

        // Return the rules
        return $rules;
    }

    /**
     * Validate the URL and security string with the shared rules.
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
            'securityString' => $this->securityString,
        ], $this->isSelf);

        // Get the errors
        $errors = Projects::validate($columns);

        // Map each column to its attribute
        $key = ('projectUrl' === $attribute ? 'url' : $attribute);

        // If this attribute has an error, add it
        if (isset($errors[$key])) {
            $this->addError($attribute, Craft::t('project-monitor', $errors[$key], ['min' => SecurityString::MIN_LENGTH]));
        }
    }

    /**
     * @inheritdoc
     */
    public function getFieldLayout(): ?FieldLayout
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
            new TextField([
                'attribute' => 'projectUrl',
                'label' => Craft::t('project-monitor', 'URL'),
                'instructions' => Craft::t('project-monitor', 'The site’s address, like `https://www.example.com`. Pings always use https.'),
                'class' => 'code',
                'required' => true,
                'uid' => Projects::LAYOUT_UIDS['projectUrl'],
            ]),
            new SecurityStringField([
                'attribute' => 'securityString',
                'label' => Craft::t('project-monitor', 'Security String'),
                'instructions' => Craft::t('project-monitor', 'Must match the security string set in Project Monitor on that site. Usually it lives in that site’s .env file, as PROJECT_MONITOR_SECURITY_STRING.'),
                'class' => 'code',
                'uid' => Projects::LAYOUT_UIDS['securityString'],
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
     * Opening a project shows its security string, so it needs Manage projects too.
     *
     * @inheritdoc
     */
    public function canView(User $user): bool
    {
        return $this->canSave($user);
    }

    /**
     * @inheritdoc
     */
    public function canSave(User $user): bool
    {
        return (ProjectMonitor::getInstance()->isPro() && $user->can(ProjectMonitor::PERMISSION_MANAGE));
    }

    /**
     * This site's own project can't be deleted, only disabled.
     *
     * @inheritdoc
     */
    public function canDelete(User $user): bool
    {
        return (!$this->isSelf && $this->canSave($user));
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

        // This site's own project never stores a string
        if ($this->isSelf) {
            $this->securityString = null;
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
                'securityString' => (('' === trim((string) $this->securityString)) ? null : trim($this->securityString)),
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
            case 'securityString':
                if ($this->isSelf) {
                    return Html::tag('span', Craft::t('project-monitor', 'From this site’s settings'), ['class' => 'light']);
                }
                return ($this->securityString
                    ? Craft::t('project-monitor', 'Set')
                    : Html::tag('span', Craft::t('project-monitor', 'Missing'), ['class' => 'error']));
        }

        // Let Craft render it
        return null;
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
