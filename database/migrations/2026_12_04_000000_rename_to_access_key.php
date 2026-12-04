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

use CraftCms\Cms\Database\Table;
use doublesecretagency\projectmonitor\core\Store;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Renames the security string to the access key, on Craft 6.
 */
return new class extends Migration
{
    /**
     * Rename the column, stored ping codes, and permission.
     */
    public function up(): void
    {
        // If the old column is still there, rename it
        if (Schema::hasColumn(Store::PROJECTS, 'securityString') && !Schema::hasColumn(Store::PROJECTS, 'accessKey')) {
            Schema::table(Store::PROJECTS, static function (Blueprint $table) {
                $table->renameColumn('securityString', 'accessKey');
            });
        }

        // If the pings table exists
        if (Schema::hasTable(Store::PINGS)) {

            // Loop through each renamed code
            foreach (['no_security_string' => 'no_access_key', 'security_string_not_configured' => 'access_key_not_configured', 'invalid_security_string' => 'invalid_access_key'] as $old => $new) {

                // Rename it in any stored ping
                DB::table(Store::PINGS)->where('errorCode', $old)->update(['errorCode' => $new]);
            }
        }

        // Rename the permission, for any user who already has it
        DB::table(Table::USERPERMISSIONS)->where('name', 'project-monitor-viewsecuritystrings')->update(['name' => 'project-monitor-viewaccesskeys']);
    }
};
