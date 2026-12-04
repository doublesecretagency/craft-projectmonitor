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

use craft\db\Migration;
use craft\db\Table;
use doublesecretagency\projectmonitor\core\Store;

/**
 * Renames the security string to the access key, on Craft 4 and 5.
 *
 * @since 1.0.0
 */
class m261204_000000_rename_to_access_key extends Migration
{

    /**
     * @var array Stored ping codes, old to new.
     */
    public const CODES = [
        'no_security_string' => 'no_access_key',
        'security_string_not_configured' => 'access_key_not_configured',
        'invalid_security_string' => 'invalid_access_key',
    ];

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        // Get the projects table
        $projects = '{{%'.Store::PROJECTS.'}}';

        // If the old column is still there, rename it
        if ($this->db->columnExists($projects, 'securityString') && !$this->db->columnExists($projects, 'accessKey')) {
            $this->renameColumn($projects, 'securityString', 'accessKey');
        }

        // Get the pings table
        $pings = '{{%'.Store::PINGS.'}}';

        // If the pings table exists
        if ($this->db->tableExists($pings)) {

            // Loop through each renamed code
            foreach (static::CODES as $old => $new) {

                // Rename it in any stored ping
                $this->update($pings, ['errorCode' => $new], ['errorCode' => $old], [], false);
            }
        }

        // Rename the permission, for any user who already has it
        $this->update(Table::USERPERMISSIONS, ['name' => 'project-monitor-viewaccesskeys'], ['name' => 'project-monitor-viewsecuritystrings'], [], false);

        // Return success
        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo "m261204_000000_rename_to_access_key cannot be reverted.\n";
        return false;
    }

}
