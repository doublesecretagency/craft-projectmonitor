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

namespace doublesecretagency\projectmonitor\migrations;

use Craft;
use craft\db\Migration;
use craft\db\Table;
use craft\models\Structure;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\elements\Project;

/**
 * Creates the plugin's tables, on Craft 4 and 5.
 *
 * Craft 6 runs `database/migrations/Install.php` instead. Keep the two in step.
 *
 * @since 1.0.0
 */
class Install extends Migration
{

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Get the table names
        $projects = '{{%'.Store::PROJECTS.'}}';
        $pings = '{{%'.Store::PINGS.'}}';

        // If the projects table doesn't exist yet, create it
        if (!$this->db->tableExists($projects)) {
            $this->createTable($projects, [
                'id'             => $this->integer()->notNull(),
                'projectUrl'     => $this->string()->notNull(),
                'securityString' => $this->string(),
                'isSelf'         => $this->boolean()->notNull()->defaultValue(false),
                'dateCreated'    => $this->dateTime()->notNull(),
                'dateUpdated'    => $this->dateTime()->notNull(),
                'uid'            => $this->uid(),
                'PRIMARY KEY([[id]])',
            ]);

            // Delete the row along with its element
            $this->addForeignKey(null, $projects, ['id'], Table::ELEMENTS, ['id'], 'CASCADE');
        }

        // If the structure which orders the projects doesn't exist yet, create it
        if (!Craft::$app->getStructures()->getStructureByUid(Store::STRUCTURE_UID)) {
            Craft::$app->getStructures()->saveStructure(new Structure([
                'uid' => Store::STRUCTURE_UID,
                'maxLevels' => 1,
            ]));
        }

        // If the pings table doesn't exist yet, create it
        if (!$this->db->tableExists($pings)) {
            $this->createTable($pings, [
                'id'               => $this->primaryKey(),
                'projectId'        => $this->integer()->notNull(),
                'status'           => $this->string(20)->notNull(),
                'httpStatus'       => $this->smallInteger(),
                'errorCode'        => $this->string(100),
                'errorDetail'      => $this->text(),
                'reportSchema'     => $this->smallInteger(),
                'pluginVersion'    => $this->string(100),
                'craftVersion'     => $this->string(100),
                'craftEdition'     => $this->string(100),
                'phpVersion'       => $this->string(100),
                'dbDriver'         => $this->string(100),
                'dbVersion'        => $this->string(100),
                'pluginCount'      => $this->smallInteger(),
                'updatesAvailable' => $this->smallInteger(),
                'criticalUpdate'   => $this->boolean(),
                'queuePending'     => $this->integer(),
                'queueFailed'      => $this->integer(),
                'payload'          => $this->mediumText(),
                'dateRequested'    => $this->dateTime()->notNull(),
                'dateCompleted'    => $this->dateTime(),
                'dateCreated'      => $this->dateTime()->notNull(),
                'dateUpdated'      => $this->dateTime()->notNull(),
                'uid'              => $this->uid(),
            ]);

            // Index the pings of each project
            $this->createIndex(null, $pings, ['projectId', 'status']);

            // Delete the pings along with their project
            $this->addForeignKey(null, $pings, ['projectId'], $projects, ['id'], 'CASCADE');
        }

        // Success
        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        // Delete every project element
        $this->delete(Table::ELEMENTS, ['type' => Project::class]);

        // Delete the structure
        $structure = Craft::$app->getStructures()->getStructureByUid(Store::STRUCTURE_UID);
        if ($structure) {
            Craft::$app->getStructures()->deleteStructureById($structure->id);
        }

        // Drop the tables, pings first
        $this->dropTableIfExists('{{%'.Store::PINGS.'}}');
        $this->dropTableIfExists('{{%'.Store::PROJECTS.'}}');

        // Success
        return true;
    }

}
