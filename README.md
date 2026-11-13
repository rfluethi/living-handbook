# Living Handbook

An internal team handbook for WordPress: structured page types, clear ownership, and freshness tracking so docs don't rot.

Most WordPress documentation plugins are customer-facing knowledge bases. Living Handbook is different: it is built for an internal team handbook, and its focus is maintenance, the reason internal docs usually go stale.

## Status

Active development (0.x). The plugin is usable end to end: multiple handbooks, per-handbook access, entry pages with search and filters, single-page layout, and a per-handbook sidebar navigation. It stays in 0.x until it has been validated in real use.

## Features

- A dedicated handbook content type with structured page types (Diataxis plus FAQ).
- Ownership per page: assign a responsible role to every page, and a reviewer as a WordPress user.
- Freshness tracking: per-page review dates and intervals, an overdue dashboard, and escalation for pages whose review is overdue.
- Frontend access per handbook: public, all members, or restricted to specific roles and/or people.
- Comments per handbook: leave them to each page, or switch them on or off for a whole handbook at once.
- Several handbooks side by side, each with its own entry page and navigation.
- An entry page per handbook with full-text search, taxonomy filters, area tiles and recently updated pages.
- Per-handbook navigation built from the page hierarchy: a self-contained, collapsible page tree with a Menu or Accordion display, styled by the plugin. No other plugin is required.
- Markdown import: paste, a ZIP of `.md` files (flat or MkDocs-structured), or a GitHub file or folder URL.
- GitHub sync: a page can be sourced from a Markdown URL, pulled on save, on demand and on a schedule, with a locked editor.
- Learning paths (optional): an ordered selection of existing handbook pages for onboarding or required reading, with progress kept in the reader's browser only.
- No external WordPress plugin dependency. The import and sync require three Composer libraries (league/commonmark, symfony/yaml, enshrined/svg-sanitize); they ship in `vendor/` together with their own dependencies. The diagram block bundles mermaid.js. All bundled code is under licenses compatible with the plugin's GPL-2.0-or-later: MIT, BSD-3-Clause, ISC, GPL-2.0-or-later, the Unlicense, MPL-2.0 or Apache-2.0 (DOMPurify) and Apache-2.0 (chevrotain, inside mermaid.js), the last through the "or later" that permits GPLv3. The full list is in the FAQ of [`readme.txt`](readme.txt).

## Requirements

- WordPress 6.8 or newer, with a block theme
- PHP 8.1 or newer

On a multisite network, Living Handbook is supported per site: activate it on each site that needs a handbook. Every site keeps its own handbooks, settings and protected files. Activation for the whole network is not supported.

## Development

A running WordPress with the plugin in it, in two commands (needs Docker):

```bash
composer install   # vendor/ first: the plugin needs it at runtime
npx wp-env start   # http://localhost:8888, admin / password
```

The checks, and the zip:

```bash
composer lint             # PHPCS (WordPress standards)
composer analyze          # PHPStan
composer test             # PHPUnit (unit)
composer test:integration # PHPUnit (integration, needs a database)
bash bin/check-and-build.sh   # all of the above except the integration tests, then build the zip
```

Continuous integration runs the coding standards, the static analysis, the unit tests on PHP 8.1 to 8.4, and the integration suite against MySQL, on every push to `main` and every pull request. All of it has to be green before a pull request is merged. Setting up the integration tests, the local environment and the conventions: [`CONTRIBUTING.md`](CONTRIBUTING.md).

## Documentation

New to the plugin? Start with [getting started](docs/technical/en/living-handbook-technical/getting-started.md): from install to your first page that visitors can see. Then [maintenance and freshness](docs/technical/en/living-handbook-technical/maintenance.md), the feature the plugin is built around.

Developer documentation lives in [`docs/technical/en/`](docs/technical/en/living-handbook-technical/README.md), which has an index and a reading order: a plain-language [code overview](docs/technical/en/living-handbook-technical/code-overview.md) to start, then [blocks](docs/technical/en/living-handbook-technical/blocks.md), [templates](docs/technical/en/living-handbook-technical/templates.md), [customization](docs/technical/en/living-handbook-technical/customization.md), [architecture](docs/technical/en/living-handbook-technical/architecture.md), [hooks](docs/technical/en/living-handbook-technical/hooks.md), [import and sync](docs/technical/en/living-handbook-technical/import-and-sync.md) and [releasing](docs/technical/en/living-handbook-technical/releasing.md).

## License

[GPL-2.0-or-later](LICENSE).
