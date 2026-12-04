# Unit tests

PHPUnit 10, no Craft bootstrap. Run from the **c5** sandbox (PHPUnit 10 needs PHP 8.1+):

```bash
ddev ssh
cd vendor/doublesecretagency/craft-projectmonitor
composer test
```

Or as a one-shot from the sandbox directory on the host:

```bash
ddev exec bash -c "cd /var/www/html/vendor/doublesecretagency/craft-projectmonitor && /var/www/html/vendor/bin/phpunit"
```

About 320 tests in well under a second. If it gets slow, something is
bootstrapping more than intended.

## Why there is no Craft container

Booting Craft would make the suite slower, order-dependent, and reliant on a
database. Everything here either runs as pure PHP or inspects source text.
`SuiteIntegrityTest` enforces that line by failing if any test file references
the container, or if `Craft` is loaded into the test process at all.

## Two layers, one process

The package serves Craft 4 and 5 from `src/classic/` and Craft 6 from
`src/native/`, `routes/` and `database/`. Both layers declare the same class
names (`ProjectMonitor`, `elements\Project`), so only one can ever be loaded.
On the c5 sandbox the loaders hand back the classic classes, which is why the
classic layer gets reflection tests and the native layer is only ever read as
text. Most files compare the two side by side, since a drift between them shows
up on one Craft major and nowhere else.

The sandbox autoloader doesn't include this package's `autoload-dev`, so the
helpers in `support/` are loaded with `require_once`.

## Three categories

Every test fits one of these. Mixing them in one file is fine; mixing them
inside one test method is a smell.

**Pure unit.** Real behavior, called directly. Everything in `src/core/`:
`Monitor` (with `support/MemoryStore.php` and a mocked Guzzle client), `Pings`,
`Reply`, `Projects` and `AccessKey`. Also the few element methods that
never reach for Craft, like `canDelete()` on this site's own project.

**Reflection and shape.** For the classic classes coupled to Craft's container:
the plugin, the `Project` element, the settings model, the controllers and the
install migration. Asserts inheritance, constants, declared actions and
property defaults read through `getDefaultProperties()` rather than by
constructing the object.

**Source-level.** For the native layer, and anywhere the shape of the code is
the thing that matters: which permission checks each controller makes, which
routes are POST-only, the column types and nullability of both install
migrations, the editions and permissions both plugin classes register, the
translation category of every string, and the PHP 8.0 floor for every file
Craft 4 can load.

## What this suite catches

- A rule followed on one layer but not the other: element permissions, table
  attributes, field layout UIDs, settings, CP URLs, monitor URLs
- A column whose type or nullability differs between the two install migrations
  (`InstallMigrationTest`)
- A CP controller or route reachable without Pro and access to the plugin, or a
  monitor call that accepts a GET (`ControllersTest`)
- A new controller action or route nobody decided the checks for
- The element type registered too late for console requests, or permissions
  registered on Lite (`PluginRegistrationTest`)
- A translated string outside the `project-monitor` category, which no future
  translation file would reach (`TranslationCategoryTest`)
- Syntax or functions newer than PHP 8.0 in anything Craft 4 can load
  (`PhpFloorCompatibilityTest`, `DualLayerTest`)
- Any `craft\` or `yii\` reference in the Craft 6 layer (`DualLayerTest`)
- The ping, reply and access key rules themselves (`MonitorTest`,
  `PingsTest`, `ReplyTest`, `AccessKeyTest`, `AccessKeyRenameTest`, `ProjectsTest`)

## What it does not catch

- Anything on Craft 6 at runtime. The native layer can't load here, so every
  test of it is a statement about its text.
- Real HTTP between two sites, the queue, and database query correctness
- Whether a Twig template parses at all. A source-level test reads a template
  as text, and a template throwing a syntax error on every request satisfies
  every assertion written about it.
- The monitor screen's markup, CSS and JavaScript at runtime
- Real PHP 8.0 parsing. The c4 sandbox runs `php -l` over the classic layer for
  that.

For all of those, exercise the flow in the c4, c5 and c6 sandboxes.

## How we know it can fail

A suite is green from the moment it is written, so a passing first run is
evidence about nothing. The files added on 2026-11-26 were fired at deliberate
defects before being called done: 51 mutations, one at a time, each injected
into a copy of the plugin with the suite run against it and the file then
restored.

**All 51 were caught on the first pass.** Among them: a native migration column
narrowed from `string(100)` to `string(50)`, or made `NOT NULL`; the pings
foreign key losing its cascade; the pings table dropped after the projects
table; `canDuplicate()` returning true on Craft 6 only; `isSelf` made postable
on Craft 5; a layout UID reused; the `ping-all` route accepting a GET; the
plugin-access check dropped from one controller; a route added outside
`RequirePro`; a classic action added with no checks decided; an
`array_is_list()` call in the core; a trait constant; and a string translated
in Craft's `site` category.

🛑 The harness writes broken code to disk, so never run it on a dirty `src/`
tree, or give it a copy. The recipe is in `~/.claude/rules/plugin-tests.md`.
