---
description: The monitor shows the latest health report of every project in one table. Here's what each column means, and how pinging works...
---

# Monitor

:::tip Pro Edition
The monitor is only available in Project Monitor **Pro**.
:::

The monitor is a single screen which shows the health of every [project](/projects/) at a glance. You'll find it under **Project Monitor** in the control panel navigation (unless you've [renamed it](/getting-started/settings#plugin-name)).

<!-- screenshot: monitor screen -->

## Columns

Each row is one enabled project, in the same order as your [projects list](/projects/#reordering-projects). By default, the table shows the following columns:

| Column              | Shows                                                                    |
|:--------------------|:-------------------------------------------------------------------------|
| **Project**         | The project's name and hostname.                                         |
| **Status**          | Whether the last ping succeeded. See [statuses](#statuses) below.        |
| **Craft**           | The Craft version and edition.                                           |
| **PHP**             | The PHP version.                                                         |
| **Database**        | The database driver and version.                                         |
| **Plugins**         | How many plugins are installed. _(hidden by default)_                    |
| **Updates**         | How many updates are available. See [updates](#updates) below.           |
| **Queue**           | How many jobs are pending, and how many have failed.                     |
| **Deprecations**    | How many deprecation warnings the site has logged.                       |
| **Project Monitor** | The version of Project Monitor on that site. _(hidden by default)_       |
| **Last Pinged**     | When the project was last pinged.                                        |

Use the **Columns** menu to show or hide any column. Drag a column's handle to move it, or focus the handle and use the arrow keys. Your choices are remembered in your browser.

Click any column header to sort the table by that column.

## Statuses

The **Status** column will show one of the following:

- **OK** - The last ping was answered with a health report.
- **Pinging** - A ping is in progress (look for the pulsing dots).
- **Failed** - The last ping didn't get a health report. The reason is shown alongside it.
- **Never pinged** - The project hasn't been pinged yet.

If a ping fails, the row keeps the values from the last successful ping, grayed out. That way you can still see what the site looked like the last time it checked in.

For help with a failed ping, see [troubleshooting...](/monitor/troubleshooting)

## Updates

The **Updates** column will show one of the following:

- **Up to date** - No updates are available.
- **N available** - The number of updates available, across Craft and all plugins.
- **N critical** - Appears after the count when any of those updates are critical.
- **Unknown** - The site couldn't reach Craft's update server.

:::warning "Unknown" isn't the same as "Up to date"
If a site hasn't checked for updates in the last day, it checks during the ping. **Unknown** means that check failed, not that everything is current.
:::

## Details

Click **Show details** on any row to expand it. The details row shows:

- **Any Craft update**, called out at the top.
- **Every plugin** on the site, with its version, edition, status, and any available update.
- **The queue**, broken down into waiting, delayed, running, and failed jobs.
- **The full report**, exactly as the site sent it.

For more info on everything in the report, see the [report format...](/report-format)

## Pinging

Click **Ping** on any row to check on that project right away. Or click **Ping All** to check on every enabled project at once.

Each ping runs as a queue job, in the background. The monitor never has to wait on a slow site, and the row will update as soon as the ping finishes.

Project Monitor keeps the **last 25 pings** for each project.

:::warning Keep the queue running
On a default Craft setup, the queue runs automatically while someone is using the control panel. If you've turned that off, be sure a queue worker is running on your Pro site.

If a ping still hasn't finished after **5 minutes**, it will be marked as failed.
:::
