---
description: Set up each monitored site with its own access key, and it will be ready to answer pings from your Pro site.
---

# Monitored Sites

Every site you want to monitor needs Project Monitor installed (the free **Lite** edition is all it takes), plus a **access key** of its own.

A site will only answer a ping which carries its exact access key. Until a key has been set, the site will turn every ping away.

## 1. Generate an Access Key

An access key must be **at least 16 characters**, using only **lowercase letters and digits**.

The easiest way to get one is from your Pro site. When you [add a project](/projects/), use [Generate random key](/projects/#generate-random-key) to create a 32-character key. Then copy it over to the monitored site.

If you'd rather make one yourself, this command will produce a valid key:

```sh
openssl rand -hex 16
```

:::tip One key per site
We highly recommend giving each site its own unique key. If one key is ever exposed, only that one site is affected.
:::

## 2. Add it to the `.env` file

On the monitored site, add the key to your `.env` file:

```sh
PROJECTMONITOR_ACCESSKEY="paste-your-key-here"
```

By default, the **Access Key** setting already points to `$PROJECTMONITOR_ACCESSKEY`. Once the value is in your `.env` file, there's nothing else to configure.

:::warning Keep it out of version control
The `.env` file should never be committed. Treat the access key like any other password.
:::

## 3. Add the same key to the Project

On your Pro site, paste the exact same key into the project's **Access Key** field. The two values must match.

Then visit the [monitor](/monitor/) and ping the project. If everything is set up correctly, its health report should appear shortly.

## Answering Pings

Each monitored site answers pings by default. If you ever need a site to stop answering, turn off the **Answer pings** setting on that site.

See the [settings](/getting-started/settings) for more info.
