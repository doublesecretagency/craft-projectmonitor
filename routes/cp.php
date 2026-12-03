<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * CP routes, on Craft 6 only. Craft 4 and 5 register theirs in `src/classic/ProjectMonitor.php`.
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

declare(strict_types=1);

use CraftCms\Cms\Http\Controllers\Elements\EditElementController;
use CraftCms\Cms\Http\Controllers\Elements\ElementTypeIndexController;
use CraftCms\Cms\Http\Controllers\Elements\NewElementController;
use doublesecretagency\projectmonitor\elements\Project;
use doublesecretagency\projectmonitor\native\Http\MonitorController;
use doublesecretagency\projectmonitor\native\Http\RequirePro;
use Illuminate\Support\Facades\Route;

// Monitor screen, and the calls it makes
Route::get('project-monitor', [MonitorController::class, 'index']);
Route::post('project-monitor/ping', [MonitorController::class, 'ping']);
Route::post('project-monitor/ping-all', [MonitorController::class, 'pingAll']);
Route::post('project-monitor/status', [MonitorController::class, 'status']);

// Projects: Craft's own element index, new-project flow and editor, behind Pro
Route::middleware(RequirePro::class)->group(function () {
    Route::get('project-monitor/projects', ElementTypeIndexController::class)
        ->defaults('elementType', Project::class)
        ->defaults('newElementRoute', 'project-monitor.projects.new');
    Route::get('project-monitor/projects/new', NewElementController::class)
        ->name('project-monitor.projects.new')
        ->defaults('elementType', Project::class);
    Route::get('project-monitor/projects/{id}', EditElementController::class)
        ->whereNumber('id');
});
