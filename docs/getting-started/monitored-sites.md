---
description: Set up each monitored site with its own security string, and it will be ready to answer pings from your Pro site.
---

# Monitored Sites

Every site you want to monitor needs Project Monitor installed (the free **Lite** edition is all it takes), plus a **security string** of its own.

A site will only answer a ping which carries its exact security string. Until a string has been set, the site will turn every ping away.

## 1. Generate a Security String

A security string must be **at least 16 characters**, using only **lowercase letters and digits**.

The easiest way to get one is from your Pro site. When you [add a project](/projects/), use [Generate random string](/projects/#generate-random-string) to create a 32-character string. Then copy it over to the monitored site.

If you'd rather make one yourself, this command will produce a valid string:

```sh
openssl rand -hex 16
```

:::tip One string per site
We highly recommend giving each site its own unique string. If one string is ever exposed, only that one site is affected.
:::

## 2. Add it to the `.env` file

On the monitored site, add the string to your `.env` file:

```sh
PROJECT_MONITOR_SECURITY_STRING="paste-your-string-here"
```

By default, the **Security String** setting already points to `$PROJECT_MONITOR_SECURITY_STRING`. Once the value is in your `.env` file, there's nothing else to configure.

:::warning Keep it out of version control
The `.env` file should never be committed. Treat the security string like any other password.
:::

## 3. Add the same string to the Project

On your Pro site, paste the exact same string into the project's **Security String** field. The two values must match.

Then visit the [monitor](/monitor/) and ping the project. If everything is set up correctly, its health report should appear shortly.

## Answering Pings

Each monitored site answers pings by default. If you ever need a site to stop answering, turn off the **Answer pings** setting on that site.

See the [settings](/getting-started/settings) for more info.
