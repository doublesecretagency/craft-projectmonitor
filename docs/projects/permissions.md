---
description: Via Craft user permissions, decide who can view the monitor, and who can manage the list of projects.
---

# User Permissions

:::tip Pro Edition
Permissions only apply to Project Monitor **Pro**. A Lite site has no control panel section.
:::

Project Monitor's user permissions decide who can view the **monitor**, and who can manage **projects**.

| Permission                 | Allows                                                            |
|:---------------------------|:------------------------------------------------------------------|
| **Access Project Monitor** | View the [monitor](/monitor/), and ping any project.               |
| **Manage projects**        | View, add, edit, reorder, and delete [projects](/projects/).       |

**Access Project Monitor** is Craft's standard permission for accessing a plugin. **Manage projects** is Project Monitor's own permission.

## Why Projects Need Their Own Permission

Each project holds the security string for one of your sites. Only users with **Manage projects** can see the list of projects, or open any project.

Users without **Manage projects** can still see the monitor and ping every project. They just won't see the **Manage Projects** button on the monitor.
