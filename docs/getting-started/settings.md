---
description: Configure Project Monitor on the control panel settings page, or via a PHP config file.
---

# Settings

Project Monitor can be configured from two places:
 - The **Settings → Project Monitor** page in the control panel.
 - A PHP config file in your project.

Both editions share the same settings.

## Access Key

```php
'accessKey' => '$PROJECTMONITOR_ACCESSKEY',
```

_string_ - Defaults to `'$PROJECTMONITOR_ACCESSKEY'`.

Outside pings must carry this key to get an answer. Copy it from the site's project on your Pro site.

A Pro site doesn't need one to keep an eye on itself. The key only matters when another site pings this one.

We highly recommend leaving this set to the environment variable, and keeping the actual value in your `.env` file:

```sh
PROJECTMONITOR_ACCESSKEY="paste-your-key-here"
```

Learn more about [setting up monitored sites...](/getting-started/monitored-sites)

## Answer Pings

```php
'replyToProjectMonitorPings' => true,
```

_bool_ - Defaults to `true`.

Respond to outside pings from Project Monitor on an authorized site. When this is off, any ping will be turned away with a [`replies_disabled`](/report-format#responses) answer. A Pro site will still keep an eye on itself.

## Project Fields

:::tip Pro Edition
Project fields are only available in Project Monitor **Pro**.
:::

The settings page also holds the field layout for your projects. Add your own custom fields here, and they'll appear on every project.

This one isn't a config setting. It's stored in project config, like the rest of your fields.

Learn more about [custom fields...](/projects/#custom-fields)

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
    'accessKey' => '$PROJECTMONITOR_ACCESSKEY',

    // Whether to answer pings at all
    'replyToProjectMonitorPings' => true,

    // Rename the plugin in the control panel (optional)
    'pluginName' => 'Client Health',

];
```

:::warning PHP File Supersedes Control Panel
If a setting is set in the PHP config file, that value takes precedence over the control panel. The settings page will show a warning beside any setting being overridden.
:::
