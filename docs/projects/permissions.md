---
description: Via Craft user permissions, decide who can view the monitor, who can view or change projects, and who can see each project's access key.
---

# User Permissions

:::tip Pro Edition
Permissions only apply to Project Monitor **Pro**. A Lite site has no control panel section.
:::

Project Monitor's user permissions work just like Craft's own permissions for entries. Each permission is nested beneath the one it depends on.

- **Access Project Monitor** - View the [monitor](/monitor/), and ping any project.
  - **View projects** - See the list of [projects](/projects/), and open any project.
    - **View access keys** - See and change the access key of each project.
    - **Create projects** - Add new projects.
    - **Save projects** - Edit and reorder existing projects.
    - **Delete projects** - Delete projects. This site's own project can't be deleted, only disabled.

**Access Project Monitor** is Craft's standard permission for accessing a plugin, and everything else depends on it. Without it, a user won't see Project Monitor in the control panel at all.

The rest belong to Project Monitor. A user needs **View projects** before any of the permissions beneath it will take effect.

## Access Keys

Each project holds the access key for one of your sites. Anyone with that key can request the site's health report, so the keys get a permission of their own.

Users without **View access keys** will only see whether a project's key is **Set** or **Missing**. They can't see or change the key itself, and saving a project keeps its existing key intact.

Exporting projects from the control panel also requires **View access keys**, since an export would include every key.

## Common Setups

- **Monitor only** - Access Project Monitor. They can see the monitor and ping projects, without seeing the list of projects.
- **Read-only teammate** - Access Project Monitor and View projects. They can browse the projects, but can't change anything.
- **Editor** - Add Create projects, Save projects, and Delete projects. They can manage the list of projects without ever seeing an access key.
- **Full access** - Everything, including View access keys.

Admins always have every permission.
