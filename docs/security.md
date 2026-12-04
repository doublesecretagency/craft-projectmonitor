---
description: Each site only shares its health report when asked with the right security string. Here's how Project Monitor keeps every site private.
---

# Security

Project Monitor was built to keep each site's details private. A site only shares its health report when asked, and only when the request carries the right **security string**.

## What gets shared

A health report contains **versions and counts**. It never contains content, user accounts, or any personal data.

- Craft version and edition
- PHP version
- Database driver and version
- Installed plugins, with their versions and editions
- Available updates
- How many queue jobs are pending or have failed

For the complete list, see the [report format...](/report-format)

## The Security String

Every monitored site has its own security string, which must be **at least 16 characters** of lowercase letters and digits.

- The string only travels in a request header (`X-Project-Monitor-Security-String`), never in the URL.
- Every ping is sent over **https**.
- The site compares the string in **constant time**, which protects against timing attacks.
- A site without a string of its own won't share its health report with anyone.
- On your Pro site, only users with the **View security strings** [permission](/projects/permissions) can see a project's string.

We highly recommend keeping the value in the site's `.env` file, and giving every site a unique string. Learn more about [setting up monitored sites...](/getting-started/monitored-sites)

## Connections

When your Pro site sends a ping:

- It always uses **https**, even if the project's URL says `http://`.
- **SSL certificates are always verified.**
- It will follow up to **3 redirects**, but only to other https addresses.
- It gives up after **15 seconds**.

The health report is sent with a `Cache-Control: no-store` header. It won't be cached by anything along the way.

## Nothing is sent unless asked

A monitored site never reaches out on its own. It only answers a ping carrying the right string, and only to whoever sent that ping.

Project Monitor never calls home. No data is ever sent to Double Secret Agency.

## Rotating a String

If you think a string may have been exposed, replace it:

1. On your Pro site, edit the project and use [Generate random string](/projects/#generate-random-string).
2. Copy the new string into the monitored site's `.env` file.
3. Ping the project to confirm everything still matches.

## Stop Answering Pings

To stop a site from sharing its health report entirely, turn off the [**Answer pings**](/getting-started/settings#answer-pings) setting on that site.
