---
description: Project Monitor checks on every Craft site you manage, and shows the results on one screen. Here's how it all fits together...
---

# Getting Started

Project Monitor keeps an eye on the health of every Craft site you manage. One site runs the monitor, and every other site answers when it checks in.

Each check is called a **ping**. When a site gets pinged, it answers with a short **health report** about itself.

## Lite & Pro

Project Monitor comes in two editions:

- **Lite** _(free)_ - Install it on every site you want to monitor. It answers pings with a health report. There's a settings page, but no control panel section.
- **Pro** - Adds the [monitor](/monitor/) screen and your list of [projects](/projects/). A Pro site also answers pings, and keeps an eye on itself too.

Most of the time, you'll have **one Pro site** (perhaps your own agency's site), and a **Lite copy on every client site**.

## How it works

The concept is fairly straightforward...

```
[PRO SITE] sends a ping  →  [LITE SITE] checks the security string  →  [LITE SITE] replies with a health report
```

1. Your Pro site pings a site, along with that site's **security string**.
2. If the string matches, the site replies with its health report.
3. The Pro site stores the report, and shows the results on the [monitor](/monitor/).

Each health report covers the site's **Craft version**, **PHP version**, **database**, **plugins**, **available updates**, and **queue**. For the complete list, see the [report format](/report-format).

Pings run in the background as queue jobs. The monitor never has to wait on a slow site.

## Where to begin

If you're just getting started, the first steps will be:

1. [Install](/getting-started/installation) the plugin on each site.
2. Give each monitored site its own [security string](/getting-started/monitored-sites).
3. On your Pro site, [add a project](/projects/) for each site.
4. Visit the [monitor](/monitor/), and click **Ping All**.

:::warning Keep the queue running
On a default Craft setup, the queue runs automatically while someone is using the control panel. If you've turned that off, be sure a queue worker is running on your Pro site. Otherwise, pings will never finish.
:::
