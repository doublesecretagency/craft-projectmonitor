---
description: When a ping fails, the monitor shows a short reason. Here's what each message means, and how to fix it.
---

# Troubleshooting

When a ping fails, the **Status** column shows **Failed** along with a short reason. Find the message below to see what it means, and what to do about it.

:::tip Old values stay visible
While a project is failing, its row keeps the values from the last successful ping, grayed out.
:::

## On Your Pro Site

These problems can be fixed in the [project's settings](/projects/), on your Pro site. Changing a project's security string requires the **Save projects** and **View security strings** [permissions](/projects/permissions).

### This project has no security string yet.

The project was saved without a security string. Edit the project, and add the same string which is set on the monitored site.

### This project has no valid URL.

The project's URL couldn't be read. Edit the project, and enter the site's address (ie: `www.example.com` or `https://www.example.com`).

### The security string doesn't match the one set on the site.

The site was reached, but it turned the ping away. The string on the project and the string on the site must be identical.

Double-check both values. Be sure the `.env` file on the monitored site contains the same string you entered for the project.

## On the Monitored Site

These problems need to be fixed on the site being monitored.

### The site has no security string of its own. Set one in its Project Monitor settings.

The site has Project Monitor installed, but hasn't been given a security string yet. Until it has one, the site won't share its health report with anyone.

Follow the steps for [setting up a monitored site...](/getting-started/monitored-sites)

### The site has stopped answering pings.

The **Answer pings** setting has been turned off on that site. If you'd like the site to be monitored again, turn the [setting](/getting-started/settings#answer-pings) back on.

### Project Monitor isn't installed on the site, or isn't enabled.

The site answered with a 404. Either the plugin hasn't been [installed](/getting-started/installation) on that site, or it has been disabled.

## Connection Problems

### The site didn't respond.

The ping couldn't reach the site. It may be down, the URL may be wrong, or its SSL certificate may not be valid.

Pings are always sent over https, and certificates are always verified. A site with an expired or self-signed certificate can't be pinged.

### The site didn't send back a health report.

The site answered, but not with a health report. This often happens when something sits in front of the site, like a **password wall** on a staging server, or a login page.

Try visiting the site in your browser. Whatever you see there is likely what the ping saw too.

### The site responded with an HTTP error.

The full message will include the status code (ie: `The site responded with an HTTP 500 error.`). Something on the site went wrong while answering.

Check the site's logs to see what happened.

## On the Queue

### The ping never finished. Check that the queue is running.

Every ping runs as a queue job. If a ping is still waiting after **5 minutes**, it's marked as failed with this message.

On a default Craft setup, the queue runs automatically while someone is using the control panel. If you've turned that off, be sure a queue worker is running on your Pro site.
