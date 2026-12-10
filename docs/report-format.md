---
description: A complete reference of the health report each site sends back, including every possible response to a ping.
---

# Report Format

When a site is pinged with the correct access key, it answers with a **health report** in JSON. This page covers everything in that report.

## The Request

Each ping is a simple `GET` request, with the access key in a header:

```
GET https://www.example.com/actions/project-monitor/status
X-Project-Monitor-Access-Key: <access key>
```

To test a site by hand, you can send the same request with `curl`:

```sh
curl -H "X-Project-Monitor-Access-Key: <access key>" https://www.example.com/actions/project-monitor/status
```

## Responses

| Status | Error Code                       | Meaning                                                                              |
|:-------|:---------------------------------|:-------------------------------------------------------------------------------------|
| `200`  |                                  | Success. The body is the health report.                                              |
| `403`  | `invalid_access_key`        | The access key doesn't match.                                                   |
| `403`  | `replies_disabled`               | The site has turned off [**Answer pings**](/getting-started/settings#answer-pings).  |
| `503`  | `access_key_not_configured` | The site doesn't have an access key of its own.                                  |
| `404`  |                                  | Project Monitor isn't installed, or isn't enabled.                                   |

Each error code comes back as a small JSON object (ie: `{"error": "invalid_access_key"}`). A successful report is sent with a `Cache-Control: no-store` header.

## Example

A health report might look something like this...

```json
{
    "schema": 1,
    "generatedAt": "2026-11-25T18:30:00+00:00",
    "projectMonitor": "1.0.0",
    "craft": {
        "version": "5.8.0",
        "edition": "Pro"
    },
    "php": {
        "version": "8.3.14"
    },
    "db": {
        "driver": "mysql",
        "version": "8.0.36"
    },
    "plugins": [
        {
            "handle": "project-monitor",
            "name": "Project Monitor",
            "packageName": "doublesecretagency/craft-projectmonitor",
            "version": "1.0.0",
            "edition": "lite",
            "installed": true,
            "enabled": true
        }
    ],
    "updates": {
        "total": 1,
        "critical": 0,
        "cms": {
            "latest": "5.8.1",
            "critical": false,
            "status": "eligible"
        },
        "plugins": []
    },
    "queue": {
        "total": 3,
        "waiting": 2,
        "delayed": 0,
        "reserved": 1,
        "failed": 0
    },
    "deprecations": {
        "total": 0
    },
    "errors": []
}
```

## Keys

### `schema`

_int_ - The version of the report format. Currently `1`.

### `generatedAt`

_string_ - When the report was created, as an ISO 8601 date in UTC.

### `projectMonitor`

_string_ - The version of Project Monitor running on the site.

### `craft`

_object_ - The site's copy of Craft.

- `version` - Craft version.
- `edition` - Craft edition.

### `php`

_object_ - The site's PHP environment.

- `version` - PHP version.

### `db`

_object_ - The site's database.

- `driver` - Database driver.
- `version` - Database version.

### `plugins`

_array_ - One object per plugin.

- `handle` - Plugin handle.
- `name` - Plugin name.
- `packageName` - Composer package name.
- `version` - Plugin version.
- `edition` - Plugin edition.
- `installed` - Whether the plugin is installed.
- `enabled` - Whether the plugin is enabled.

### `updates`

_object_|_null_ - Available updates, as last checked by Craft.

This will be `null` unless Craft has update info on hand. Each site only knows about updates once it has checked for them.

- `total` - Number of available updates.
- `critical` - Number of critical updates.
- `cms` - Craft's own update (or `null`), with its `latest` version, whether it's `critical`, and its `status`.
- `plugins` - One object per plugin update, with its `handle`, `latest` version, whether it's `critical`, and its `status`.

### `queue`

_object_|_null_ - Job counts from the site's queue.

This will be `null` if the site doesn't use Craft's database queue.

- `total` - Total number of jobs.
- `waiting` - Jobs waiting to run.
- `delayed` - Jobs delayed until later.
- `reserved` - Jobs currently running.
- `failed` - Jobs which have failed.

### `deprecations`

_object_|_null_ - Deprecation warnings logged by the site.

- `total` - Number of deprecation warnings in the site's log.

### `errors`

_array_ - Names of any sections which couldn't be gathered.

If something goes wrong while gathering a section, that section will be `null`, and its name will be listed here. The rest of the report is still sent.

---
---

## Future Changes

More data points will be added to the report over time.

If the meaning of an existing key ever changes, the `schema` number will go up.
