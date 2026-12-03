<?php
/**
 * Project Monitor plugin for Craft CMS
 *
 * Action routes, on Craft 6 only. Craft prefixes them with `actions/project-monitor/`,
 * which keeps the same URL as Craft 4 and 5.
 *
 * @author    Double Secret Agency
 * @link      https://plugins.doublesecretagency.com/
 * @copyright Copyright (c) 2026 Double Secret Agency
 */

declare(strict_types=1);

use doublesecretagency\projectmonitor\native\Http\StatusController;
use Illuminate\Support\Facades\Route;

// Answer pings, with no login
Route::get('status', StatusController::class);
