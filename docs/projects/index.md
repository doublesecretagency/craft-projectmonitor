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

To see all of your projects, visit **Project Monitor → Projects** in the control panel.

<!-- screenshot: projects element index -->

This is Craft's own element index. Searching, sorting, and view modes all work just like they do for entries.

Each row shows:

- **Status** - Whether the project is enabled or disabled.
- **Name** - What to call the project on the monitor.
- **URL** - The site's address.
- **Access Key** - Either **Set**, **Missing**, or **Not needed** (for this site's own project). The key itself is never shown here.

## Adding a Project

Click **New project** to open the editor.

<!-- screenshot: project editor -->

Each project has the following fields:

- **Name** - What to call the project on the monitor.
- **URL** - The site's address, like `https://www.example.com`. A bare hostname (ie: `www.example.com`) works too. Either way, pings always use https.
- **Access Key** - Created for you, ready to copy to the [monitored site](/getting-started/monitored-sites).

When you save, the project is checked to make sure:

- The **URL** is a valid hostname or URL, with no spaces.

### The Access Key

Each new project gets a random access key the moment it's created: **32 letters and numbers**, upper and lowercase. It stays the same until you regenerate it.

- **Copy** - Click the copy icon beside the key, then paste it into the monitored site's `.env` file.
- **Regenerate** - Click the circular arrow to create a new key. You'll be asked first, and the new key takes effect once you save the project.

:::warning Copy the new key to the site
If you regenerate a key, be sure to copy the new one into the monitored site's `.env` file too. Until both sides match, the site will turn away every ping.
:::

## Reordering Projects

Projects are ordered manually, much like entries in a Structure section. They are always one level deep, with no nesting.

To reorder them, switch to the structure view and drag each row into place. The [monitor](/monitor/) will show your projects in this same order.

## Enabling & Disabling

Each project can be enabled or disabled, like any other Craft element.

A disabled project won't appear on the monitor, and won't be pinged by **Ping All**. Disabling a project keeps it (and its ping history) around, in case you need it again later.

## This Site's Own Project

When Pro is installed, the site adds itself as the first project.

This project has no **Access Key** field. It checks on itself directly, without needing one.

It can't be deleted, but it can be disabled.

## Deleting a Project

On the **Projects** page, select the project(s) you'd like to remove. Then choose **Delete** from the actions menu.

:::warning This cannot be undone
Deleting a project also deletes its entire ping history.
:::

## Who Can Manage Projects

Anyone who can see the monitor can ping projects. Viewing, adding, editing, reordering, and deleting projects each have their own permission, and a project's access key has one too.

See [user permissions...](/projects/permissions)
