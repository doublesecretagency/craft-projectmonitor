<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * Creates the plugin's tables, on Craft 6.
 * Craft 4 and 5 run `src/migrations/Install.php` instead. Keep the two in step.
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

declare(strict_types=1);

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Structure\Data\Structure;
use CraftCms\Cms\Support\Facades\Structures;
use doublesecretagency\projectmonitor\core\Store;
use doublesecretagency\projectmonitor\elements\Project;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{

    /**
     * Create the tables.
     */
    public function up(): void
    {
        // If the projects table doesn't exist yet, create it
        if (!Schema::hasTable(Store::PROJECTS)) {
            Schema::create(Store::PROJECTS, function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->string('projectUrl');
                $table->string('securityString')->nullable();
                $table->boolean('isSelf')->default(false);
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
                $table->char('uid', 36)->default('0');

                // Delete the row along with its element
                $table->foreign('id')->references('id')->on(Table::ELEMENTS)->cascadeOnDelete();
            });
        }

        // If the structure which orders the projects doesn't exist yet, create it
        if (!Structures::getStructureByUid(Store::STRUCTURE_UID)) {
            Structures::saveStructure(new Structure([
                'uid' => Store::STRUCTURE_UID,
                'maxLevels' => 1,
            ]));
        }

        // If the pings table doesn't exist yet, create it
        if (!Schema::hasTable(Store::PINGS)) {
            Schema::create(Store::PINGS, function (Blueprint $table) {
                $table->id();
                $table->integer('projectId');
                $table->string('status', 20);
                $table->smallInteger('httpStatus')->nullable();
                $table->string('errorCode', 100)->nullable();
                $table->text('errorDetail')->nullable();
                $table->smallInteger('reportSchema')->nullable();
                $table->string('pluginVersion', 100)->nullable();
                $table->string('craftVersion', 100)->nullable();
                $table->string('craftEdition', 100)->nullable();
                $table->string('phpVersion', 100)->nullable();
                $table->string('dbDriver', 100)->nullable();
                $table->string('dbVersion', 100)->nullable();
                $table->smallInteger('pluginCount')->nullable();
                $table->smallInteger('updatesAvailable')->nullable();
                $table->boolean('criticalUpdate')->nullable();
                $table->integer('queuePending')->nullable();
                $table->integer('queueFailed')->nullable();
                $table->mediumText('payload')->nullable();
                $table->dateTime('dateRequested');
                $table->dateTime('dateCompleted')->nullable();
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
                $table->char('uid', 36)->default('0');

                // Index the pings of each project
                $table->index(['projectId', 'status']);

                // Delete the pings along with their project
                $table->foreign('projectId')->references('id')->on(Store::PROJECTS)->cascadeOnDelete();
            });
        }
    }

    /**
     * Drop the tables, pings first.
     */
    public function down(): void
    {
        // Delete every project element
        DB::table(Table::ELEMENTS)->where('type', Project::class)->delete();

        // Delete the structure
        if ($structure = Structures::getStructureByUid(Store::STRUCTURE_UID)) {
            Structures::deleteStructureById($structure->id);
        }

        Schema::dropIfExists(Store::PINGS);
        Schema::dropIfExists(Store::PROJECTS);
    }

};
