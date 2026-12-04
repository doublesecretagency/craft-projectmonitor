---
description: Follow these instructions to set up the Project Monitor plugin for Craft CMS, on every site you want to keep an eye on.
---

# Installation

## Which Edition?

Project Monitor needs to be installed on **every site** involved, but not every site needs the same edition:

- **Lite** _(free)_ - Install it on each site you want to monitor.
- **Pro** - Install it on the one site which runs the [monitor](/monitor/).

When Pro is installed, the site adds itself as the first [project](/projects/). It will start keeping an eye on itself right away, no security string required.

## Requirements

- Craft 4, Craft 5, or Craft 6 _(beta)_
- PHP 8.0.2 or later

:::tip Craft 6 Support
On Craft 6, Project Monitor runs natively. There's no need to install `craftcms/yii2-adapter`.
:::

## Plugin Store

To install the Project Monitor plugin via the plugin store, follow these steps:

1. In your site's control panel, visit the Plugin Store page. If you do not see a link to the Plugin Store, be sure you are working in an environment which [allows admin changes](https://craftcms.com/docs/5.x/reference/config/general.html#allowadminchanges).

2. Search for "Project Monitor".

3. Install the plugin titled **Project Monitor**, in the edition you need.

<div style="
    display: flex;
    padding: 20px 23px 2px;
    border: 1px solid #e3e5e8;
    border-radius: 5px;
    box-sizing: border-box;
    position: relative;
    width: 360px;
    margin: 0 10px;
    font-size: 14px; margin-bottom:16px
">
    <div style="margin-right:20px">
        <img src="/images/icon.svg" width="70" alt="">
    </div>
    <div>
        <strong style="font-size:17px">Project Monitor</strong>
        <div style="font-size:15px; margin-top:9px; margin-bottom:18px;">Keep an eye on the health of your Craft projects.</div>
    </div>
</div>

## Console Commands

To install the Project Monitor plugin via the console, follow these steps:

1. Open your terminal and go to your Craft project:

```sh
cd /path/to/project
```

2. Then tell Composer to load the plugin:

```sh
composer require doublesecretagency/craft-projectmonitor
```

3. Then tell Craft to install the plugin:

::: code-group

```sh [Craft 4 & 5]
php craft plugin/install project-monitor
```

```sh [Craft 6]
php artisan craft:plugin:install project-monitor
```

:::

:::warning Finish installing via Console or Settings page
Alternatively, you can visit the **Settings → Plugins** page to complete the installation.
:::

## Next Steps

Once the plugin is installed, give each monitored site its own [security string...](/getting-started/monitored-sites)
