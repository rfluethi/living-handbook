# Code overview

A plain-language tour of how the plugin is built, for anyone who wants to understand the code without already knowing it. It does not assume you have written a WordPress plugin before. The developer-facing summary is in [architecture.md](architecture.md); this page is the gentle version.

## What the plugin is, in one paragraph

Living Handbook turns WordPress into an internal team handbook. A handbook is a set of pages that belong together, with an owner, a review date, and an access rule for who may read it. The plugin adds a new kind of page (a "handbook page"), groups those pages into handbooks, controls who sees what, tracks how fresh each page is, and can pull pages in from Markdown files or from a GitHub repository. Everything the visitor sees is assembled fresh on each page load from small building blocks.

## The words you need

A handful of terms come up everywhere. Once these click, the rest of the code reads easily.

- **Handbook page** (`living_handbook_page`): one page of a handbook. Technically a WordPress "custom post type", which just means "a kind of content the plugin defines, like posts or pages but its own".
- **Handbook** (`living_handbook_set`): the group a page belongs to. Technically a "taxonomy term", the same mechanism as a category. Each page belongs to exactly one handbook, and each handbook has its own access rule and its own start page.
- **Taxonomy**: a way to classify pages. Besides the handbook grouping there are four classifying taxonomies: page type, topic, responsible role, and audience. On the front end they are called the classification, collectively. These drive the filters and the badges.
- **Access**: whether the current visitor may read a handbook. Three levels: public, all logged-in members, or restricted to named roles and people. Accounts that may edit other people's posts (Editor, Administrator) skip the levels and read every handbook in full. It is checked on the front end and on every REST read, which includes the block editor. Editing follows the normal WordPress roles, and whoever may edit a page may also read it: an author opens their own page in the block editor, in the preview and on the front end, even when the handbook otherwise excludes them.
- **Freshness**: how up to date a page is, worked out from its last review date and its review interval. Three states: reviewed, review due, review overdue.
- **Block**: a piece of the page (navigation, table of contents, badges, and so on). The plugin ships its own blocks; each one builds its own HTML on the server.
- **The three surfaces**: the three kinds of page a handbook has. The **overview** lists all handbooks; a handbook's **entry page** is its start page (search, filters, sections, recently updated); a **single page** is one handbook page with its navigation, content and footer.

## How the code is laid out

All the plugin's own code lives in `src/`, one folder per area of responsibility. The file `living-handbook.php` at the root is the entry point: WordPress loads it, it sets up an autoloader (a small function that finds a class file when the class is first used, so nothing has to be required by hand), and then it hands over to `src/Plugin.php`.

`src/Plugin.php` is the wiring. Its `boot()` method creates one object per module and calls `register()` on each, which is where every module hooks itself into WordPress. If you want to know everything the plugin does, read `boot()`: it is the table of contents for the code. `Plugin.php` also holds the `activate()` and `deactivate()` steps that run when the plugin is switched on or off.

The modules under `src/`:

- **`PostType/`** defines the handbook page type. `Handbook.php` registers it and keeps it out of search engines, sitemaps and feeds, so an internal handbook does not leak; `Frontend/Sitemap.php` lets public handbooks back into the sitemap when a site switches it on.
- **`Taxonomy/`** defines the four classifying taxonomies (page type, topic, role, audience) in `Taxonomies.php`.
- **`Export/`** is the static website export: `StaticSite.php` plans a job, renders it in passes with a time budget and packs the ZIP; `SiteRenderer.php` builds the HTML, the page tree, the table of contents, the search index and the stylesheet that stands in for the theme; `SiteThemes.php` holds the looks that stylesheet can be given, each one a handful of `--lh-user-*` properties; `TemplateRender.php` renders a page through the site's own block template, inside a query the blocks believe. Next to it the Markdown export: `MarkdownExport.php` lays out the folders, `mkdocs.yml`, transport blocks and `EXPORT.txt`, `MarkdownWriter.php` turns a page's HTML into Markdown the import reads back.
- **`Handbook/`** defines the handbook grouping. `Handbooks.php` registers the grouping and its access settings; `HandbookAdmin.php` is the small editor screen where you set a handbook's visibility, roles and people. `HandbookVersion.php` keeps the version of each handbook: the edition by hand or from the GitHub tag, and a count of days with changes to published content. `Readership.php` ranks who may read a handbook or a post (everyone, everyone signed in, fewer), for the two warnings that compare readerships.
- **`Access/`** is the gate. `AccessController.php` answers one question, "may this user read this page?", and every read path in the whole plugin asks it here. It is deliberately strict: a page that belongs to no handbook is read only by editors (`edit_others_posts`) and administrators. It knows two shortcuts: administrators (`manage_options`, changeable through `living_handbook_read_all_capability`) read every handbook, and whoever may edit a page (`edit_post`) reads that one page. Everyone else, editors included, reads what a handbook grants them. It also closes the side doors, so comments and REST requests cannot reveal a page the visitor may not see, and in the back end it keeps other people's pages in handbooks someone may not read out of the page list, the media library and the editor, and such handbooks out of their settings.
- **`Meta/`** registers the per-page fields in `Metadata.php`: last updated, last reviewed, review interval, reviewer, a "hide from AI" flag, and the on-this-page depth. It also exposes a single read-only summary of a page's freshness over the REST API.
- **`Frontend/`** is everything the visitor sees. `AccessController` aside, this is the biggest folder:
  - `FrontendRenderer.php` loads the stylesheet and script and can inject the handbook list into the theme's own menu.
  - `Templates.php` provides the page layouts for a handbook's entry page and single pages; `Breadcrumbs.php` puts the overview and the handbook into the trail of the core Breadcrumbs block.
  - `Sitemap.php` lists the pages, learning paths and entry pages of public handbooks in `wp-sitemap.xml`, when the switch in the settings is on.
  - `Cards.php` draws the cards and tiles (a handbook, a page, an area).
  - `Entry.php` builds the entry page body: search, filters, area tiles, recently updated.
  - `Filters.php` builds the search and facet filters and the endpoint that returns the filtered list.
  - `Navigation.php` builds the page tree for one handbook, the collapsible sidebar.
  - `PageTree.php` loads all published pages of one handbook in a single query and groups them by parent, so the navigation and the area tiles build their hierarchy from the same map instead of querying per branch.
  - `PageMeta.php` builds the "was this helpful?" prompt and the metadata footer.
  - `ReviewConfirm.php` is the "Reviewed, still current" button in that footer and the route behind it.
  - `FreshnessStatus.php` works out the reviewed / due / overdue state and its label.
  - `PageNav.php` finds the page before and the page after a page in the reading order of its handbook and renders the two links below the text.
  - `Headings.php` gives the headings of a page an id and an anchor link; `Appearance.php` reads, validates and renders the appearance settings; `RenderedContent.php` renders a page's content with the reading filters from a request that is not the page's own, for the website export and the get-page ability.
- **`Blocks/`** registers the plugin's blocks. `Blocks.php` registers most of them and renders them on the server; `MermaidBlock.php` and `SourceNoteBlock.php` are two special ones (a live diagram, and a note shown only on GitHub-synced pages). `Patterns.php` registers the seven start patterns a new handbook page is offered, one per page type. The blocks call into `Frontend/` to produce their HTML.
- **`Feedback/`** handles the "was this helpful?" votes and their counters (`Feedback.php`).
- **`Privacy/`** connects the plugin to the WordPress privacy tools (`Privacy.php`): the personal data export and erasure, the privacy policy guide, and the clean-up when an account is deleted. It covers the voter lists, the reviewer, the access lists of handbooks and the progress through learning paths; the eraser keeps the reviewer and the access lists and reports them, and a deleted account leaves every voter list and access list.
- **`Abilities/`** is the AI access (`Abilities.php` and one class per ability): seven reading abilities for the Abilities API of WordPress 6.9 and later, which the MCP Adapter turns into tools of an AI client. Every page they hand out goes through one check in `Pages.php`, and `TextConverter.php` turns the rendered HTML into Markdown-like text a model reads without the wrappers. See [ai-access.md](ai-access.md).
- **`Search/`** counts the searches that found nothing (`SearchLog.php`), per term, handbook and calendar week, without anything about who searched, and deletes them after 90 days.
- **`Files/`** protects the files of internal handbooks. `ProtectedFiles.php` decides which file belongs in the protected folder and moves it with its image sizes, the addresses in the content included. `FileDelivery.php` answers requests for the folder after the same access check as the page. `ServerRules.php` writes the rule for Apache, gives the block for nginx and runs the self-test, `ProtectionAdmin.php` shows all that on the Access tab, `ProtectedFileUse.php` finds protected files on pages more people may read, and `ProtectCommand.php` is the WP-CLI command. See [protected-files.md](protected-files.md).
- **`Training/`** is the learning paths module, off by default. `Training.php` registers the `living_handbook_path` post type and the module switch; `Lessons.php` reads and writes the ordered lesson list and answers what a given person actually sees of it; `LessonPicker.php` is the editor box and the scoped, access-checked search route behind it; `PathView.php` renders the lesson list with its sections, the path bar on a lesson and the list of paths on a handbook's entry page; `ReadingTime.php` counts the words of a page when it is saved and turns them into minutes; `Progress.php` keeps what a signed-in reader has read, with the account, and the route that records it. The lessons are ordinary handbook pages: the module adds an order, not a second place for content.
- **`Admin/`** is the backend maintenance surface. `Maintenance.php` is the dashboard widget that lists pages whose review is overdue, and the review and feedback columns and the filter bar in the page list. `MoveToHandbook.php` is the bulk action that turns ordinary pages into handbook pages. `ParentNotice.php` warns in the editor when the parent page is in a handbook fewer people may read; `EditorNotices.php` carries this and other server-side checks to the block editor. `FailedSearchesWidget.php` is the dashboard box with the terms searched in vain. `ListScreen.php` answers the two questions the filter bar asks before drawing a control: is this column visible, and does this taxonomy have any term at all.
- **`Import/`** brings Markdown in. `MarkdownImportPage.php` is the import screen and `ImportRoutes.php` its endpoints; `ZipReader.php` reads a ZIP within bounds, and `MediaSideload.php` stores the images and documents every import brings along in the media library; `MarkdownConverter.php` turns Markdown into HTML; `TransportBlock.php` reads the small metadata block a draft carries; `FrontMatter.php` reads the YAML front matter at the top of a file and fills what the transport block leaves empty; `MkDocsImport.php` reads a `mkdocs.yml` to keep a project's structure; `Postprocessor.php` applies that metadata and rewrites internal links after the pages exist; `ImageRefs.php` collects the relative image references in a Markdown draft, both Markdown syntax and raw `<img>` tags, so the files next to the page travel with it; `HtmlSanitizer.php` is the shared allow-list that strips anything unsafe from imported HTML. Two files in the same folder work on whole handbooks rather than single documents: `HandbookExport.php` writes a handbook, or one area of it, into a self-contained bundle, and `HandbookImport.php` reads such a bundle back in on another site. `AppHandbook.php` is a small third one: it points the import screen at the app's own handbook, which ships inside the plugin as Markdown under `docs/user/` and is imported from that local folder; a fork can point it at a GitHub repository instead through the `living_handbook_app_handbook_url` filter.
- **`Git/`** is the GitHub sync. `GitSync.php` pulls a page from its Markdown URL, on save, on demand and on a schedule, and stores the result safely. Beside it, since 0.83.0: `SourceAdmin.php` (the source box in the editor, the lock on synced pages, the source column and filter, the notices about failed syncs), `SyncSchedule.php` (the cron schedule), `FolderImport.php` (a whole folder, from GitHub in passes or from the plugin's own files), `FolderPlan.php` (which files, in which order, under which parent; pure path arithmetic), and the state a folder import shares with the sync, `CurrentArchive.php` and `RateLimit.php`. `ArchiveSource.php` downloads a repository archive once and serves the files inside it, so a folder import does not fetch every file on its own.
- **`Support/`** holds what several modules share. `Lock.php` lets one run at a time across requests (the migrations, the scheduled sync); `TimeBudget.php` carries the rules of the jobs that stop on their own and are continued by the browser (folder import, website export); `TempFiles.php` collects the plugin's temporary files once nobody can want them any more; `Vendored.php` resolves the name of a bundled library class, prefixed in a release build; `LegacyArgs.php` keeps links with the request parameters of 0.82.0 and earlier working; `PostIds.php`, `HttpHeader.php` and `ParsedBlock.php` read a query result, a response header and a parsed block in the one form the code expects.
- **`Setup/NameMigration.php`** moves the content of an installation from before 0.83.0 to the current names of post types, taxonomies and meta keys, once, on the first request after the update.
- **`Setup/`** is the first-run and settings code. `Seeder.php` fills the four taxonomies with starter terms on activation; `Onboarding.php` creates the overview page and the welcome notice; `Settings.php` is the settings screen (sync frequency, uninstall behaviour); `SiteHealth.php` adds three checks and a section of facts to Tools → Site Health.

The browser-side code lives in `assets/`: `frontend.css` and `frontend.js` for the visitor pages, `blocks.js` for the block editor, and a few small scripts under `assets/js/` for the admin screens and the diagrams. One of them, `static-site.js`, runs only in a website export: it travels into the ZIP as `assets/site.js`, with its translated labels written beside it as `assets/site-strings.js`. Translations live in `languages/`.

## How a page view flows through the code

Follow a visitor opening a single handbook page. It touches the modules in a fixed order, and seeing that order is the fastest way to understand the whole thing.

1. WordPress matches the URL and decides it is a handbook page.
2. **Access** steps in first (`AccessController`): may this visitor read it? If not, a guest is sent to the login, and a signed-in visitor gets a 403 page that says they have no access to this handbook, or is redirected to the no-access page chosen in the settings. Nothing further runs.
3. If access is granted, the **template** for a single handbook page (`Templates`) lays out three columns: navigation on the left, content in the middle, on-this-page on the right.
4. Each **block** in that template now renders on the server by calling into `Frontend/`: `Navigation` builds the handbook's page tree, `Cards`/`PageMeta` build the badges and the footer, the table-of-contents block outputs an empty container.
5. The **stylesheet and script** load (`FrontendRenderer`). In the browser, `frontend.js` fills the table of contents from the page's headings, wires the navigation's open and close, and handles the feedback buttons.
6. When the visitor votes on "was this helpful?", the script calls the **feedback** endpoint (`Feedback`), which checks access again before counting the vote.

An entry page (a handbook's start page) is the same idea with a different template: search, filters, area tiles and recently updated, where selecting a filter calls the **filter** endpoint (`Filters`) and swaps the list in place.

## How an import flows

The import screen (`MarkdownImportPage`) accepts a pasted draft, a ZIP of Markdown files, or a GitHub URL. Text is turned into HTML by `MarkdownConverter`, the browser turns that HTML into editable blocks, and the small metadata block on each draft is read by `TransportBlock`. Once the pages exist, `Postprocessor` runs a second pass: it sets each page's handbook, taxonomies, review data and parent, and rewrites links that point at other imported files so they lead to the right pages. GitHub-sourced pages take a shorter path through `GitSync`, which stores rendered HTML rather than editable blocks, because a scheduled job has no browser to do the conversion.

Moving a whole handbook to another site works differently, because there is nothing to convert. `HandbookExport` walks the handbook's pages and writes them, their structure, their classification, their review data and their media into one ZIP with a `manifest.json`, along with the handbook's learning paths. `HandbookImport` reads that file on the other site and puts the pages back, giving every one of them a new id and rewiring parents, internal links and the learning paths' lessons to match. What happens when a page is already there is a choice the person importing makes; the default never overwrites anything.

## The one rule that matters

There is a single, non-negotiable rule in the code: **every read of handbook content goes through `AccessController::can_view_post()`**. Never read a page's handbook and decide access yourself, and never query the database around the check. If you add a new way to read or list handbook pages (a widget, a REST field, an AI integration), route it through that method. It is the one place that decides visibility, it is filterable, and it fails closed, so forgetting it is the one mistake that can leak content.

## Where to look for what

| You want to change... | Look in |
| --- | --- |
| Who may see a handbook | `Access/AccessController.php`, `Handbook/HandbookAdmin.php` |
| The page tree / sidebar | `Frontend/Navigation.php`, `assets/frontend.css`, `assets/frontend.js` |
| The entry page (search, filters, tiles) | `Frontend/Entry.php`, `Frontend/Filters.php`, `Frontend/Cards.php` |
| Freshness (reviewed / due / overdue) | `Frontend/FreshnessStatus.php`, `Meta/Metadata.php` |
| The overdue dashboard | `Admin/Maintenance.php` |
| A block's markup | `Blocks/Blocks.php` (server), `assets/blocks.js` (editor) |
| The Markdown import | `Import/` (start at `MarkdownImportPage.php`) |
| Moving a handbook between sites | `Import/HandbookExport.php`, `Import/HandbookImport.php` |
| The app handbook | `Import/AppHandbook.php` (which source is used), `Git/FolderImport.php` (`import_local_folder` for the bundled copy, `import_folder_complete` for a GitHub override) |
| The GitHub sync and settings | `Git/GitSync.php`, `Git/SourceAdmin.php`, `Git/SyncSchedule.php`, `Setup/Settings.php` |
| What runs on activation | `Plugin.php` (`activate`), `Setup/Seeder.php`, `Setup/Onboarding.php` |
| What runs after an update | `Plugin.php` (`maybe_upgrade`, `rename_meta_keys`) |
| How fast a page is, and why | `bin/seed-performance.php`, `bin/measure-performance.php`, the `*QueryCostTest` files under `tests/Integration/` |

## How the code documents itself

- Every class, method and function carries a doc comment; the coding-standards check (`composer lint`) fails if one is missing, so this never drifts.
- Comments explain the reasoning, not the obvious. When a piece of code looks odd, the comment above it says why it is that way.
- There are almost no settings on purpose: visual choices belong in the Site Editor, behaviour has a few justified options, and everything else is a hook (see [hooks.md](hooks.md)) rather than a checkbox.
- English is the language of the repository. The German version of these developer docs ships next to them, under `docs/technical/de/`, as does the German user handbook under `docs/user/de/`. They are separate texts, not translations generated from the English ones, so a change to one is a change to both.

## Checks before a commit

The PHP side is checked with Composer, the JavaScript and CSS side with npm. Both run in CI on every pull request, so a check that fails locally fails there too.

| What | Command |
| --- | --- |
| PHP coding standards (WordPress) | `composer lint` |
| PHP static analysis | `composer analyze` |
| Unit tests, including the script tests under `tests/js/` | `composer test` |
| JavaScript and CSS standards (WordPress) | `npm run lint` (or `npm run lint:js`, `npm run lint:css`) |
| Format the scripts with Prettier | `npm run format` |

Node is needed for development only. The plugin has no build step: the files in `assets/` are what WordPress loads and what the plugin ZIP ships, written in modern JavaScript that every browser WordPress supports runs as it is. `npm ci` installs the lint tooling with the exact versions in `package-lock.json`: ESLint with `@wordpress/eslint-plugin` (Prettier included), Stylelint with `@wordpress/stylelint-config`. None of it reaches the ZIP. `assets/js/mermaid.min.js` is a third-party bundle and is left out of every check; it changes only through `bin/update-mermaid.sh`.

Two exceptions to the WordPress presets are made in the configuration and explained there: class names may use the BEM separators `__` and `--`, and Stylelint's `no-descending-specificity` is off. Scripts document every function with JSDoc (`@param`, `@return`); ESLint checks the doc comments that exist, but not that one is there, so that part is a convention.

## Transport-Metadaten
* Seitentyp: Background / Concept
* Zielgruppe: Tech
* Reihenfolge: 3
* Letzte Aktualisierung: 2026-11-14
