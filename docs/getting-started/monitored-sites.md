---
description: Set up each monitored site with its own access key, and it will be ready to answer pings from your Pro site.
---

# Monitored Sites

Every site you want to monitor needs Project Monitor installed (the free **Lite** edition is all it takes), plus an **access key** of its own.

A site will only answer a ping which carries its exact access key. Until a key has been set, the site will turn every ping away.

## 1. Copy the Access Key

On your Pro site, [add a project](/projects/) for the site. Each project gets its own random access key, so if one is ever exposed, only that one site is affected.

Click the copy icon beside the project's [access key](/projects/#the-access-key).

## 2. Add it to the `.env` file

On the monitored site, add the key to your `.env` file:

```sh
PROJECTMONITOR_ACCESSKEY="paste-your-key-here"
```

By default, the **Access Key** setting already points to `$PROJECTMONITOR_ACCESSKEY`. Once the value is in your `.env` file, there's nothing else to configure.

:::warning Keep it out of version control
The `.env` file should never be committed. Treat the access key like any other password.
:::

## 3. Ping the Project

Visit the [monitor](/monitor/) on your Pro site and ping the project. If everything is set up correctly, its health report should appear shortly.

## Answering Pings

Each monitored site answers pings by default. If you ever need a site to stop answering, turn off the **Answer pings** setting on that site.

See the [settings](/getting-started/settings) for more info.
