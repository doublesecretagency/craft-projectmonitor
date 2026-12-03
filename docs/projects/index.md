---
description: Each project is one site you want to keep an eye on. Find out how to add, edit, reorder, and remove projects on your Pro site.
---

# Projects

:::tip Pro Edition
Projects are only available in Project Monitor **Pro**.
:::

Each **project** is one site you'd like to keep an eye on. Every enabled project will appear on the [monitor](/monitor/).

Projects are native Craft elements, stored in the database rather than in project config. You can add and edit them directly on your production site, without a deployment.

## Managing Projects

To see all of your projects, visit **Project Monitor → Manage Projects** in the control panel.

<!-- screenshot: projects element index -->

This is Craft's own element index. Searching, sorting, and view modes all work just like they do for entries.

Each row shows:

- **Status** - Whether the project is enabled or disabled.
- **Name** - What to call the project on the monitor.
- **URL** - The site's address.
- **Security String** - Either **Set**, **Missing**, or **From this site's settings**. The string itself is never shown here.

## Adding a Project

Click **New project** to open the editor.

<!-- screenshot: project editor -->

Each project has the following fields:

- **Name** - What to call the project on the monitor.
- **URL** - The site's address, like `https://www.example.com`. A bare hostname (ie: `www.example.com`) works too. Either way, pings always use https.
- **Security String** - Must exactly match the [security string](/getting-started/monitored-sites) set on that site.

When you save, the project is checked to make sure:

- The **URL** is a valid hostname or URL, with no spaces.
- The **Security String** (if one is set) is **at least 16 characters**, using only **lowercase letters and numbers**.

### Generate Random String

Project Monitor can create a random 32-character security string for you. Where to find it depends on your version of Craft:

- **Craft 4 & 5** - Click the **Generate random string** button under the Security String field.
- **Craft 6** - Open the Security String field's action menu (the **...** beside the label), and select **Generate random string**.

If the project already has a string, you'll be asked before it gets replaced.

:::warning Copy the string to the site
If you generate a new string, be sure to add it to the monitored site's `.env` file too. Until both sides match, the site will turn away every ping.
:::

## Reordering Projects

Projects are ordered manually, much like entries in a Structure section. They are always one level deep, with no nesting.

To reorder them, switch to the structure view and drag each row into place. The [monitor](/monitor/) will show your projects in this same order.

## Enabling & Disabling

Each project can be enabled or disabled, like any other Craft element.

A disabled project won't appear on the monitor, and won't be pinged by **Ping All**. Disabling a project keeps it (and its ping history) around, in case you need it again later.

## This Site's Own Project

When Pro is installed, the site adds itself as the first project.

This project has no **Security String** field. Its pings use the security string from this site's own [settings](/getting-started/settings#security-string).

It can't be deleted, but it can be disabled.

## Deleting a Project

On the **Manage Projects** page, select the project(s) you'd like to remove. Then choose **Delete** from the actions menu.

:::warning This cannot be undone
Deleting a project also deletes its entire ping history.
:::

## Who Can Manage Projects

Anyone who can see the monitor can ping projects. To view, add, edit, reorder, or delete projects, a user needs the **Manage projects** permission.

See [user permissions...](/projects/permissions)
