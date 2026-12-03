---
description: Configure Project Monitor on the control panel settings page, or via a PHP config file.
---

# Settings

Project Monitor can be configured from two places:
 - The **Settings → Project Monitor** page in the control panel.
 - A PHP config file in your project.

Both editions share the same settings.

## Security String

```php
'securityString' => '$PROJECT_MONITOR_SECURITY_STRING',
```

_string_ - Defaults to `'$PROJECT_MONITOR_SECURITY_STRING'`.

Pings must carry this string to get an answer. It must be **at least 16 characters**, using only **lowercase letters and digits**.

We highly recommend leaving this set to the environment variable, and keeping the actual value in your `.env` file:

```sh
PROJECT_MONITOR_SECURITY_STRING="paste-your-string-here"
```

Learn more about [setting up monitored sites...](/getting-started/monitored-sites)

## Answer Pings

```php
'replyToProjectMonitorPings' => true,
```

_bool_ - Defaults to `true`.

Turn this off to stop sending this site's health report to Project Monitor. Any ping will be turned away with a [`replies_disabled`](/report-format#responses) answer.

## Plugin Name

```php
'pluginName' => 'Client Health',
```

_string_|_null_ - Defaults to `null`.

Renames the **Project Monitor** item in the control panel navigation, and the title of the monitor page. Only available via the PHP config file.

Since a Lite site has no control panel section, this setting only matters on Pro.

## PHP Config File

To get started, create a config file in your project. The location depends on which version of Craft you're running:

| Craft Version | Config File                        |
|:--------------|:-----------------------------------|
| Craft 4 & 5   | `config/project-monitor.php`       |
| Craft 6       | `config/craft/project-monitor.php` |

It might look something like this...

```php
<?php
/**
 * config/project-monitor.php (Craft 4 & 5)
 * config/craft/project-monitor.php (Craft 6)
 */
return [

    // Ping security (keep the value in .env)
    'securityString' => '$PROJECT_MONITOR_SECURITY_STRING',

    // Whether to answer pings at all
    'replyToProjectMonitorPings' => true,

    // Rename the plugin in the control panel (optional)
    'pluginName' => 'Client Health',

];
```

:::warning PHP File Supersedes Control Panel
If a setting is set in the PHP config file, that value takes precedence over the control panel. The settings page will show a warning beside any setting being overridden.
:::
