# Changelog

Full version history of Living Handbook, in the [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) format. This file is the long version: what was wrong, what changed, and why it was decided that way. `readme.txt` carries the short entry a person reads in the WordPress update dialog, written by hand rather than generated, because the two are deliberately different lengths. Both must have an entry for the released version; a test checks that.

From 0.60.0 on, a new entry groups its bullets under **Added**, **Changed**, **Fixed** and **Removed**. Older entries are left as they were written: their bullets are narrative rather than categorised, and sorting them after the fact would mean guessing what each one was.

Dates come from the release tag where there is one, otherwise from the commit that raised the version. Four early entries (0.7.0, 0.8.0, 0.10.0 and 0.39.0) carry no date, because the repository's history does not record one and a plausible date is worse than none.

## [0.84.0] - 2026-11-14

Two warnings for editors that the handbooks were missing, a fix for the buttons of the protected files tab that had not worked since 0.79.0, and the first two items of the code review that were left over: the import page split, PHPStan at level 7.

### Added

* **Dashboard box "Handbook: searched but not found"** (`Admin\FailedSearchesWidget`). With the count of failed searches switched on, whoever may edit other people's pages sees up to ten terms searched without a hit at least three times in the last 30 days, with handbook and count, only from handbooks the person may read, and without dates. Up to 0.83.0 the count could only be read through an AI tool. `FailedSearchesWidgetTest`.
* **Protected files on pages more people may read** (`Files\ProtectedFileUse`). A file of a handbook that is not public reaches only whoever may read that handbook; on a public page everybody else sees a missing image or a broken link. The editor now warns after every save, naming the files and their handbooks, on every post type with readers. **Settings → Access → Check public pages** reads the 200 most recently changed published posts with an image or a file and lists the pages with such files. A file counts as used by its address in the protected folder (an old address too), by the class `wp-image-<ID>`, or by the `id` of an image, file, video, audio, cover or media-and-text block. Not checked when a file moves, because that would mean reading every public page on every move. `ProtectedFileUseTest`.
* **`Admin\EditorNotices`** carries server-side checks to the block editor as read-only REST fields in the edit context; one script, `editor-notices.js`, shows them. The parent page warning of 0.83.0 moves onto it, `parent-notice.js` is gone.
* **`Handbook\Readership`** ranks who may read a handbook or a post (everyone, everyone signed in, fewer), shared by the two warnings.

### Fixed

* **"Test the protection" and "Move now" answered 400.** Both buttons sit inside the settings form and sent it to `admin-post.php` with `formaction`. The form carries `action=update`, which won over the action in the address, and `admin-post.php` found no handler for it. Broken since 0.79.0; the integration tests called the handlers directly and never went through the form. The buttons now belong to small forms of their own in the page footer (`ProtectionAdmin::button()`). `ProtectionAdminTest`.
* **A search snippet ran blocks together.** The text was taken from the content with its tags stripped, and with them the breaks between blocks, so a heading ran into the paragraph after it. Block-level tags now leave a space; inline tags still leave none, so a word with one bold letter stays one word. `SearchSnippetTest`.
* **The German catalogues and the German docs follow the WordPress glossary** where they did not: "Footer" for footer, "Button" for button, "Titelform" for slug, "übergeordnete Seite" for parent page, "Website-Editor", "Template" for template ("Vorlage" stays for pattern), "Inhaltstyp", "Header" for HTTP headers, "Benutzer", "Benutzername" and "Anmeldung". 28 pages of the German docs changed. The labels of the transport block (`Eltern-Seite:`, `Slug:`) are keys the import reads and stay as they are; so do compounds naming data, such as "Term-Slugs".
* **Translations loaded too early.** Registering the editor warnings translated their descriptions while the plugin loaded, before `init`; WordPress 6.7 and later report that. The descriptions are now translated when the REST field is registered.

### Changed

* **`MarkdownImportPage` is split.** At 1505 lines it was the largest class. It keeps the admin screen; the REST routes move to `Import\ImportRoutes`, the bounded reading of a ZIP to `Import\ZipReader`, and the storing of images and documents to `Import\MediaSideload`. No route, hook or stored value changed. Code that called `MarkdownImportPage::sideload_image()`, `sideload_media()`, `read_zip()` or the `ZIP_*` and `META_IMPORT_*` constants finds them in the new classes.
* **PHPStan at level 7.** The 35 findings were values of a second possible type: query results with `'fields' => 'ids'` that filters may hand back as posts (`Support\PostIds`), response headers sent twice that came back as arrays and read as "Array" or 1 (`Support\HttpHeader`), parsed blocks before serializing (`Support\ParsedBlock`), a paused folder import read back from its transient (now typed field by field), and `get_blog_details()` returning false on a broken network.
* **The nginx redirect of a network with subdirectories** was checked with special characters in file names (nginx stable in Docker): `&`, `#`, `%`, `+`, `?`, spaces and umlauts arrive intact, because nginx escapes the captured path whenever the request carried an escaped character. A literal `&` in an address with nothing escaped would cut the name short; WordPress never stores such a name. Documented, no change.
* **Docs:** protected files on public pages, the dashboard box, the buttons of the Access tab and the new classes, in English and German.

## [0.83.0] - 2026-11-13

The findings of a review from six angles (WordPress, plugin directory, development, handbooks, training, interface), each fix with a test that fails against 0.82.0 where the change is one of behaviour. One of them renames every type, taxonomy and field of the plugin; read **Renamed** before updating a site whose theme, code or links name them.

### Renamed

The plugin directory asks for a prefix of at least four characters on everything a plugin registers, and `handbook`, `handbook_set` and `lh_` were short or generic enough to collide with another plugin. Everything is renamed to `living_handbook_`, and the update moves the content over (`Setup\NameMigration`, run once by `Plugin::maybe_upgrade()` under its lock, and again by the uninstall, so a site deleted before it updated is still cleaned).

* **Post types:** `handbook` → `living_handbook_page`, `lh_training` → `living_handbook_path`. **Taxonomies:** `handbook_set` → `living_handbook_set`, `handbook_type`, `handbook_topic`, `handbook_role`, `handbook_audience` → `living_handbook_type`, `living_handbook_topic`, `living_handbook_role`, `living_handbook_audience`. Posts, terms, the children caches of the taxonomies, menu items and the taxonomy switches move along.
* **Fields:** every `_lh_*` post, term and user meta key → `_living_handbook_*`, the older names from before 0.56.0 included. Where both exist, the current one wins.
* **Templates and blocks:** saved Site Editor templates (`single-handbook` and the others) are renamed, and block attributes in templates, template parts, patterns, navigation menus, pages and posts that name a type or a taxonomy are rewritten.
* **Screen options:** hidden columns and items per page of the list screens move to the new screen names.
* **Transients** with the old prefixes (`lh_areas_`, `lh_fb_`, `lh_preview_`) are deleted; they are caches.
* **Addresses:** the slugs of the addresses do not change (`/handbook/…`, `/learning-path/…`). The query variables and the request parameters do: `?handbook=`, `?lh_training=`, `?handbook_set=`, `lh_s`, `lh_type`, `lh_topic`, `lh_role`, `lh_audience`, `lh_path`, `lh_status`, `lh_source` have `living_handbook_` names now. The old ones are still read, and an old link on the front end answers with a 301 to the new address (`Support\LegacyArgs`). `lh_file` is read but not redirected, because the server rules of the protected folder name it.
* **What a site has to check itself:** CSS or code that names the old body classes (`single-handbook`, `single-lh_training`, `tax-handbook_set`), REST clients of `/wp/v2/handbook` and the other old bases (now `/wp/v2/living_handbook_page` and so on), and bookmarks to admin screens (`edit.php?post_type=handbook`). The bundle format keeps its keys (`handbook_type` and the others), so bundles travel between 0.83.0 and older versions in both directions.

### Fixed

* **The core Breadcrumbs block named pages and handbooks a reader may not view.** The block, new in WordPress 7.0, walks `get_post_ancestors()` and `get_ancestors()` and prints title and address of each step, without a query the access layer could filter. A public page below a page of a restricted handbook showed a guest that page's title, a public handbook below a restricted one its name. `AccessController::guard_breadcrumbs()` on `block_core_breadcrumbs_items` drops the items that link to something the reader may not view. `BreadcrumbsAccessTest`.
* **Categories, Tag Cloud and Terms Query listed every handbook.** Pointed at the handbook taxonomy they printed name, address and page count of all handbooks, restricted ones included, for a guest as well. The handbooks cannot be taken out of every term query, because the plugin's own lookups, the scheduled sync and the import ask for a handbook by name as a guest. So the rule holds exactly while one of these blocks renders (`render_block_data`, `render_block`, `pre_get_terms`), and not for a query that asks which handbook a page is in. `TermListBlocksAccessTest`.
* **A Markdown file that is not UTF-8 was a fatal error.** league/commonmark throws on any byte outside UTF-8. A file in Windows-1252 ended a ZIP import with an error page, and a scheduled GitHub sync stopped at that page on every run, so the pages after it were never refreshed. `MarkdownConverter::to_utf8()` reads such text as Windows-1252. Beyond that, nothing the library throws leaves the converter uncaught any more: the sync records an error on the page and goes on, the ZIP import leaves the file out and says so, and a page created a moment earlier is removed again instead of staying behind published, empty and under its placeholder title. `ImportEncodingTest`.
* **`MarkdownConverter` needed a caller to load the libraries first.** `to_html()` now loads them itself; `available()` remains the question to ask before offering an import.
* **Plugin Check is without warnings.** The table of failed searches goes into its statements as an identifier (`%i`), the list of handbook ids as placeholders, and the three `exclude` arguments of term queries, which the check takes for post queries, say what they are.
* **The settings tab "Classification" scrolled sideways on a phone.** `SettingsScreenTest` now renders every tab of the settings screen, which no test did before.
* **README.md still said the plugin was for single sites only,** and a comment in `Plugin::activate()` said the uninstall cleans one site. Both describe 0.82.0 now.

### Added

* **Front matter.** The YAML block at the top of a Markdown file, as MkDocs, Docusaurus, Hugo, Jekyll and Obsidian write it, fills the fields of the page (`Import\FrontMatter`). The labels of the transport block are read there, and the names these tools use (`description`, `weight`, `sidebar_position`, `nav_order`, `tags`, `owner` and others). The transport block wins where both name a field; `title` is used only when the text has no heading. Up to 0.82.0 the block was thrown away. A site that syncs such files sees fields filled on the next sync. `FrontMatterTest`.
* **Breadcrumbs in the templates.** On WordPress 7.0 and newer the single page and the learning path templates carry the core Breadcrumbs block above the title, and `Frontend\Breadcrumbs` puts the overview page and the handbook, with the handbooks above it, into its trail. On 6.8 and 6.9 the templates go without. The website export leaves the block out. `BreadcrumbsTest`.
* **Public handbooks in the sitemap**, switchable under **Settings → Access**, off by default (`Frontend\Sitemap`). With the switch on, `wp-sitemap.xml` lists pages, learning paths and entry pages of handbooks set to public, and nothing else. `SitemapTest`.
* **A warning in the editor when the parent page is in a stricter handbook** (`Admin\ParentNotice`). The parent's slug is part of the page's address, so readers of the page see it; the warning comes after every save, through a read-only REST field in the edit context. `ParentNoticeTest`.
* **Learning paths: sections, reading time, progress with the account.** A lesson can carry a section heading, which groups it with the lessons after it on the path's page; the headings travel in the bundle (`sections`). Every lesson and every path shows its reading time, from a word count kept when a page is saved (`Training\ReadingTime`, 200 words a minute, prose only). A signed-in reader's progress is kept with the account (`Training\Progress`, `POST /living-handbook/v1/path-progress`), on every device, in the privacy export and eraser, and removed on uninstall; a guest's stays in the browser. `TrainingProgressTest`, `BundlePathsTest`.
* **Site Health:** checks for the scheduled sync (planned, and WP-Cron runs it), the protected files (the last self-test) and the Markdown libraries, and a section of facts on the Info tab (`Setup\SiteHealth`). `SiteHealthTest`.
* **Block "Previous and next page"** (`living-handbook/page-nav`, `Frontend\PageNav`), in the shipped single-page template below the text. The order is the navigation with every branch open, read from top to bottom. The neighbours are found with a few queries for ids below one parent rather than by building the whole page tree a second time. Renders nothing on a lesson of a learning path. `PageNavTest`.
* **The learning path bar a second time, below the text** (`{"position":"bottom"}`), under its own landmark name. The bar above the title alone meant scrolling back up after every lesson.
* **English labels for the transport block:** `## Transport metadata`, `Page type`, `Responsible role`, `Topic`, `Audience`, `Handbook`, `Parent page` (`top level`), `Order`, `Excerpt`, `Last reviewed`, `Review interval`, and `[ASSUMPTION: …]`. Read on every site whatever its language; the German labels win where a block carries both, and the Markdown export keeps writing them, so an exported file still loads on an older installation.
* **Print rules.** A handbook page on paper or as a PDF is the page, its badges and its dates. Navigation, search, table of contents, feedback and review button stay out, closed `<details>` sections are opened for the print and closed again, and the address is printed behind a link that leads elsewhere.
* **`@since` on all 28 filters,** taken from the history of the repository, and a test that keeps it that way (`HookDocumentationTest`).
* **Labels:** every post type label for handbook pages and learning paths, so the editor says "Handbook page published." and a screen reader "Handbook pages list"; the field descriptions of the handbook form, which says that access is not inherited from a parent handbook.

### Changed

* **A lesson counts as read once its end is reached,** that is when the path bar below the text comes into view, not when it is opened.
* **The setup notice ticks off what is done** and goes by itself once both steps are. `SetupNoticeTest`.
* **The import routes describe their parameters** (`/convert`, `/create`, `/finalize`, `/import-github`); a value of the wrong kind answers 400 before the callback runs.
* **`GitSync` is split** into `SyncSchedule`, `FolderPlan`, `RateLimit`, `CurrentArchive`, `SourceAdmin` and `FolderImport`; `GitSync` keeps the sync of a single page. No hook and no stored value changed.
* **PHPStan 2** at level 6, with `treatPhpDocTypesAsCertain` off, because values that pass through WordPress filters are checked on purpose. The CI runs the unit tests on PHP 8.1 to 8.5 and the integration suite on WordPress 6.8.12 and 7.1.4, one row on PHP 8.5.
* **No more references to internal decision numbers** in code, documentation and readme; they named documents nobody outside the project can open.
* **Page list:** each filter has a name for screen readers (axe reported seven nameless combo boxes), the title column keeps a quarter of the width, and the author and comments columns are hidden by default for people who never used Screen Options there.
* **Target size:** the page titles in a handbook card are 24 pixels high (WCAG 2.5.8).
* **A body class `living-handbook-learning-path`** on the page of a learning path.
* **Docs:** the import pages name the English labels, the block and template pages the new block and the second bar, and the code overview the classes it had left out (`Support/`, `ArchiveSource`, `Headings`, `Appearance`, `RenderedContent`, `TextConverter`). The English template page now mentions the comments block, as the German one did.

## [0.82.0] - 2026-11-10

Multisite per site: Living Handbook runs on any site of a network that activates it, each site with its own handbooks, settings, failed searches and protected files. Network-wide activation stays refused, because the setup belongs to one site.

### Added

* **Uninstall across the network.** `uninstall.php` walks every site (`get_sites()`, `switch_to_blog()`) and cleans those that carry `living_handbook_db_version`, each by its own "remove everything" setting; a site that never ran the plugin is left alone. Tables of failed searches whose site no longer exists are dropped at the end. On a test network of 50 sites with about 1000 pages it took under 4 seconds.
* **A deleted site takes its table along:** `SearchLog::drop_with_site()` on `wpmu_drop_tables`, named from the deleted site's own prefix. When the plugin does not run where the site is deleted, the uninstall drops the table later.
* **Protected files on a network with subdirectories:** on every site but the main site the rule sends the browser to the site's own `index.php` (`R=302,NE`), because the folder lies outside the site's path and an internal rewrite would reach the main site. On nginx the rule ends with `redirect`, guards the folder below the document root rather than the address with the site's path, and each site has its own internal location `/lh-protected-internal-<ID>/`. Checked on Apache and nginx, with subdirectories and with subdomains.
* **Tests:** `MultisiteTest` (membership, the rule of a site in a subdirectory, the table of a deleted site, the uninstall across sites, orphaned tables), and a CI row that runs the whole integration suite on a network (WordPress 7.1.3, `WP_MULTISITE=1`).
* **Docs:** multisite in the installation, visibility, settings and file protection pages of the app handbook, and in the technical pages on access, protected files, uninstalling and hooks, both languages.

### Changed

* **"All members" on a network means members of the site.** `AccessController::evaluate_term()` asks `is_user_member_of_blog()` right after `reads_everything()`: an account on another site of the network no longer opens a handbook, nor does a name on a restricted handbook without an account on the site. Super admins read everything as before. The cache of `can_view_term()` is keyed by site as well.
* **The X-Accel-Redirect header** takes its location from `ServerRules::internal_path()`.

### Fixed

* **Plugin Check** found no direct-access guard in `src/Plugin.php`: it reads the first 50 lines of a file with a namespace, and the guard stood below the imports. It now stands right after the namespace, and `DirectAccessGuardTest` checks every shipped file for it in its first 50 lines.

## [0.81.0] - 2026-11-10

The version of each handbook: it is always clear which state of a handbook is on the site, in an export or in a bundle. This is the version of the content; the plugin version stays apart.

### Added

* **Handbook version** (`Handbook\HandbookVersion`), such as "2.1.14": an edition and a count. The edition is set on the handbook's edit screen, one to three numbers; the count goes up by one on every day the published content of the handbook changes: a page published, changed in title or text, taken back, moved to another handbook or deleted. Drafts, excerpts, order, review confirmations and addresses the file protection corrects do not count. A new edition starts the count at 0, and the next change counts even on the same day. Existing handbooks start at 1.0.
* **Edition from the GitHub tag**, chosen per handbook when it has pages from GitHub, with the repository to follow when there are several. If the pages follow a version tag, the tag in their raw address is the edition without asking GitHub; otherwise the scheduled sync reads the repository's tags once at the end of each pass, and the highest tag that names a version (`v2.1` becomes `2.1`) wins. While the tag decides, the edition field is locked. When GitHub does not answer, the edition stays and the edit screen says why.
* **Where it shows:** below the entry page and in the footer of every page, for every reader and without a date, on a line apart from the plugin version; in the footer of every page of the website export, as it was when the export started; in `EXPORT.txt` and `mkdocs.yml` (`extra.handbook_version`) of the Markdown export; in the bundle (`handbook.version`), which a new handbook created by the import takes over; in the `list-handbooks` ability; in a Version column of the handbook list.
* **Docs:** a page on the version of a handbook in the app handbook, the term meta, the bundle field and the tag request in the technical documentation, both languages.

## [0.80.0] - 2026-11-09

The Markdown export: the way out of the plugin and back in. A handbook is no longer only portable to another WordPress site (bundle) or readable without one (website); it can leave as text files and come back from them.

### Added

* **Markdown export** (`Export\MarkdownExport`), the third section of the export screen. A handbook or one of its areas becomes a ZIP with `mkdocs.yml` (navigation in the handbook's order), `docs/` (a folder with `README.md` for a page with subpages, a `.md` file for every other page), `docs/assets/` (the files from the uploads folder the pages refer to, protected ones included, after the website export's path check) and `EXPORT.txt` (what the export is, how it goes back in, what it left out). The selection and the permission are the bundle's; pages with a password are left out and their subpages move up.
* **Transport block** at the end of each page, in the German labels the import reads: page type, slug, role, topic, audiences, parent, order, excerpt, last update, last review, review interval.
* **`Export\MarkdownWriter`** turns the HTML of a page's blocks into Markdown written for the way back: text that Markdown would read as syntax is escaped, collapsible sections stay `<details>` with their summary, a line break is a backslash, tables are pipe tables, code is a fence. A Mermaid block becomes a `mermaid` fence; the plugin's other blocks are left out and named per page. A link to another exported page becomes a relative `.md` path with its anchor.
* **Roundtrip test:** export, read the ZIP, build the specs from the `mkdocs.yml`, create every page as the import screen does, postprocess, and compare title, structure, order, slug, classification, review data, excerpt, text, image and link. The German app handbook, loaded and exported this way, comes out as its own source files, apart from list markers, indentation, table separators and the paths of the images.
* **Docs:** a page on the Markdown export in the app handbook, a section in the technical import page, both languages.

### Changed

* `HandbookExport::target()` checks the chosen handbook and area for both downloads, and `HandbookExport::export_set()` gives both exports the same pages.

### Deviations from the plan

* The report is `EXPORT.txt`, not `EXPORT.md`: a `.md` file would become a page when the ZIP is imported without its `mkdocs.yml`.
* Only the first topic of a page travels, because the transport block carries one.

## [0.79.0] - 2026-11-09

File protection, and the plugin version where it helps. Until now the plugin guarded every way into a page, but the web server handed out its files to anyone with the address.

### Added

* **Protected folder** (`Files\ProtectedFiles`). A file whose parent is a handbook page or learning path in a handbook that is not public, or in no handbook yet, lives in `wp-content/uploads/living-handbook-protected/YYYY/MM/`, with every image size and the original of a scaled image. It moves on upload, when it gets another parent, when its page changes handbook and when the handbook's visibility changes, and after the update once for every existing file, through a queue worked off in cron passes under a lock. All files of an attachment are renamed together or none. The addresses in handbook pages and learning paths follow, `srcset` and root-relative ones included, written straight to the database without a revision, because the address changed and not the text; content outside the handbooks gets the old address replaced on output.
* **Delivery** (`Files\FileDelivery`). A server rule sends every request for the folder to `index.php?lh_file=…`. The path is taken from the request address, confined with `realpath()` to the folder and answered only for a file that belongs to an attachment. Access is the page's: `can_view_post()` of the parent, `read_post` for a page that is not published, nothing for a page with a password, and always for whoever may edit the attachment. A guest opening a file directly goes to the login, everyone else refused gets 403. Responses are `private`, with `ETag`, 304 and ranges; SVG and HTML come sandboxed. The filter `living_handbook_protected_files_handoff` hands the sending to nginx (`X-Accel-Redirect`), Apache with `mod_xsendfile` or LiteSpeed.
* **Server rules and self-test** (`Files\ServerRules`, `Files\ProtectionAdmin`). The plugin writes the `.htaccess` for Apache and LiteSpeed (locked entirely without `mod_rewrite`) and shows the block for nginx. **Test the protection** on the Access tab requests a test file without cookies and tells protected, open, locked and unreachable apart. The tab counts the files that wait to move, with **Move now**, and warns when the uploads come from another host.
* **WP-CLI:** `wp living-handbook protect-files [--dry-run]`.
* **Plugin version**: below the entry page for people who are signed in, never for guests; in the footer of every page of the website export; and in the bundle import report, from `exported.plugin_version` of the manifest.
* **Docs:** a page on protecting files in the app handbook, a page on the protected folder in the technical documentation, the new filters in the hooks, both languages.

### Changed

* The bundle import attaches each imported file to the first imported page that shows it, so a file of an internal handbook lands in the protected folder. A file already attached elsewhere keeps its page.
* A new file name is kept free in the protected folder too, so two uploads called `plan.jpg` in the same month do not collide.
* Deleting the plugin with "remove everything" first moves protected files back to the normal uploads folder and removes the rule; an ordinary uninstall and deactivating leave them locked.

### Deviations from the plan

* Files move after core made the image sizes (`wp_generate_attachment_metadata`), not through `upload_dir`: that filter does not know the page an upload belongs to, and every upload path (media modal, REST, sideload, imports) would need its own way to tell it.
* The hand-off to the web server is switched on by a filter, not detected: PHP cannot see whether nginx has the internal location, and a header the server does not understand is a broken file.
* "Move now" is one pass per click instead of a progress bar.
* No admin notice while the plugin is deactivated, because nothing of the plugin runs then; the Access tab says beforehand what deactivating does.
* Checked on Apache 2.4 and nginx with PHP-FPM; not yet on LiteSpeed.

## [0.78.0] - 2026-11-09

Two small pieces that pay straight into the plugin's promise: reviewing a page takes one click, and a new page starts with the outline of its type.

### Added

* **One-click review confirmation** (`Frontend\ReviewConfirm`). Whoever may edit a page (`edit_post`) sees **Reviewed, still current** next to the review date in the page footer. A click (`POST /living-handbook/v1/review`, with the REST nonce) sets the review date to today and the reviewer to the person who clicked, and nothing else: the page is not saved, so "last updated", the content and the revisions stay. Setting the date without the person would leave the footer naming someone who did not review. The footer's review entry is replaced from the answer and a status line announces it. The shared cache version is bumped, so cards and previews show the new status.
* A page synced from GitHub shows "Review date is kept in the source file" instead, and the route answers 409: each sync writes the review date from the file's transport block and would undo a click. The static export leaves the button out (`StaticSite::is_rendering()`), because it renders as the exporting person, who may well edit the page.
* **Seven start patterns** (`Blocks\Patterns`), one per seeded page type: guide, process description, tool overview, role / organisation, background / concept, FAQ, area overview, in the pattern category "Living Handbook". `core/post-content` in their block types and the handbook post type in `postTypes` make them start patterns, which the block editor offers when a new, empty handbook page opens (from WordPress 6.8). They hold the outline of the team's writing guide only: headings, closed details blocks titled "Category: what it is about", empty paragraphs and list items with a placeholder. Choosing one does not set the page type. The markup is built with core's serializer; the block validator of `@wordpress/blocks` 12.1 found all seven valid without a fix.
* **Docs:** confirming a review on the website and the start patterns, in the app handbook and the technical documentation, both languages.

### Changed

* `PageMeta::reviewed_html()` builds the footer's review entry, shared by the footer and the review route.
* The German pattern headings use the words of the team's templates (Schritte, Ergebnis, Auslöser, Beteiligte Rollen and so on).

## [0.77.0] - 2026-11-09

AI access, with the count of failed searches. Seven reading abilities, one access rule for all of them, and the first table of the plugin's own.

### Added

* **Seven abilities** for the Abilities API (WordPress 6.9 and later), in the category `living-handbook`: `list-handbooks`, `get-structure`, `search`, `get-page`, and for whoever has `edit_others_posts` `list-due-pages`, `list-feedback` and `list-failed-searches`. Each carries `public`, `show_in_rest` and `mcp.public` together, so the MCP Adapter's default server offers them as tools on 6.9 and on 7.1 alike, and the annotations read-only, not destructive, idempotent. On 6.8 nothing is registered and nothing else changes.
* **One access rule for all of them** (`Abilities\Pages`): a page is handed out only when it is published, has no password, `AccessController::can_view_post()` allows it and it is not marked `living_handbook_ai_exclude`. A missing handbook or page and one the account may not read give the same error. Every page in an answer carries its address and its review status.
* **`get-page`** returns the rendered content as Markdown-like text (`Abilities\TextConverter`): headings, nested lists, pipe tables, collapsible sections opened, Mermaid as a fenced block, the heading anchors left out. Outside public handbooks the addresses of uploaded files are left out, because until the file protection exists such an address opens the file for anyone.
* **Count of failed searches** (`Search\SearchLog`, table `{prefix}living_handbook_failed_searches`): term, handbook, calendar week, source (`site` or `ai`) and a count, nothing else. Counted are an empty quick search, an empty entry-page search on the first page without a facet, and an empty search ability without a filter. Terms of 3 to 100 characters, at most 500 distinct terms per handbook and week, counted in one `INSERT … ON DUPLICATE KEY UPDATE`. A daily cron run deletes weeks older than the retention period (90 days, filter `living_handbook_search_log_retention_days`, held between 7 and 365). Switch under **Settings → Feedback**, on by default. The uninstall drops the table every time. The suggested privacy policy has a paragraph on it.
* **Docs:** a technical page on AI access in both languages, and an app handbook page "Connect an AI tool" / "KI-Werkzeug anbinden" under Access.

### Changed

* `Frontend\RenderedContent` renders a page's content outside its own request; the static export and `get-page` share it. `Filters::snippet()` is public for the search ability.
* `league/commonmark` 2.10.7 (Dependabot, merged after 0.76.0) ships with this version.

### Fixed

* Two integration tests failed against WordPress trunk (7.2): they rendered a Mermaid block from hand-written markup with a literal `-->` in its attributes, which ends the HTML comment, and the block parser of 7.2 (`WP_Block_Processor`) rightly sees no block there. Core and the Markdown import both write the arrow encoded, so real content was never affected. The tests now use markup serialised by core, and a new test holds the import's encoding on every version.

## [0.76.0] - 2026-10-27

The rest of the independent review of 0.75.0: every finding that needed no product decision, and the decisions taken on 2026-10-27 for the ones that did. Each code fix comes with a test that fails against 0.75.1; those were run against the old code one at a time. The commits carry the reasoning for each one; this entry is the map.

### Fixed

**Access, the channels around the page.**

* Comments could be written on a page the writer may not read, through the comment form and through `POST /wp/v2/comments`; only the answer was a 404. `comments_open` and `pings_open` now close for every guarded type when the reader may not view the page, after the per-handbook switch, so a handbook set to "comments open" cannot reopen it.
* The previous/next links of a classic theme named pages of handbooks the reader may not view. The adjacent-post queries are filtered like the comment queries.
* The attachment page of an image on a restricted page was served; it is refused like the page, before core redirects to the file.
* A password-protected page showed its first words on cards and in search snippets, and a protected learning path listed its lessons.
* The lesson picker named any post id, private ones of other people included. It names only handbook pages the editor may read.
* Feedback took votes on drafts and on protected pages, and two votes at the same moment could count as one. Votes need a published page the reader can open, and the counters are raised in one SQL step.
* The no-access page could itself be a handbook page the visitor may not read, which sent a refused visitor round in a loop.

**Import, sync and export.**

* An import stored any file a page referenced, as long as WordPress allowed the type for the person running it: for an administrator that included HTML. Images are now checked by the name they are stored under and by their content; a bundle's documents and other media go through a separate check of WordPress's own media types. `logo.svg.` no longer slips past the SVG cleaning.
* A sync set the order and the excerpt of a page to empty when the file did not mention them, so the order of a folder import was lost at the first scheduled sync. Only fields the transport block sets are written; a field it set before and no longer does is still cleared.
* `page.md#section` links resolve and keep their anchor. The first heading inside a code block is no longer taken as the title. Images with spaces or umlauts in their name are linked. Front matter after a UTF-8 BOM is read.
* A re-import matched pages across child handbooks and by the handbook of the screen rather than the one the file names.
* A MkDocs import dropped every transport block, navigation entries without a title, and turned external navigation links into empty pages.
* A bundle did not carry the intermediate image sizes its pages show, and held all media in memory. It also had no limit on entries or unpacked size; it now has the ZIP import's.
* An imported page could be placed under any post id, and a transport block could create terms for someone without the right to manage them. The GitHub import needs `upload_files`.
* Two scheduled syncs could run at once. A lock, taken atomically, lets one run.
* A GitHub folder on a branch with a slash, or with an encoded name, was not found; a root-relative image was resolved against the page instead of the repository root.
* An archive exactly at the size limit passed; downloaded archives and export files left behind by an interrupted job were only collected by the scheduled sync.
* The static export recomputed its link table for every page (N² permalinks) and kept its search texts and media list in one growing transient; a page with the slug `index` was overwritten by the start page; the export search showed HTML entities; an exported page showed its table of contents twice.

**Front end.**

* A page turned due at midnight UTC instead of at midnight in the site's time zone.
* Heading anchors took a `data-id` for an `id` and could repeat an id set by hand.
* A handbook name with a dollar sign lost everything after it in the theme menu.
* The navigation tree loaded the post meta of every page of the handbook on every request.
* "1 matching pages" and "1 of 1 lessons read": both sentences have plural forms now.
* Navigation branches name the list they open, and stay reachable when the script does not run. The feedback buttons are grouped under their question, and two path lists on one page keep their own ids.

**Platform.**

* The scoped libraries could still collide with another plugin: the `Composer\InstalledVersions` class map entry, Composer's shared `files` keys, and an unqualified `trigger_deprecation()` in symfony/yaml. The build fixes all three and the vendor check now tests them; the ZIP no longer carries the libraries' tests and tooling.
* A block's HTML anchor was dropped on save on WordPress 6.8, and set one broke the server-side preview there.
* "Delete everything" left trashed and auto-draft pages, the templates customised in the Site Editor (stored under the theme since WordPress 6.7) and some options and transients.
* Migrations after an update by WP-CLI or auto-update waited for the next admin visit; they run on the next request now, behind a lock. Deactivation rebuilt the plugin's rewrite rules instead of removing them, and network activation is refused instead of half-working.
* The four classifying taxonomies wrote rewrite rules nobody can use, and their labels were sentence fragments that do not translate.
* The admin's inline CSS and JavaScript go through registered handles and load only where needed.
* symfony/yaml is updated to 6.4.50, past GHSA-hwfg-qwvh-2wfx: a crafted `mkdocs.yml` could keep the YAML parser busy for minutes and hold up the import.


**Found after the review, in an independent second review of the 0.76.0 changes, a browser test of 37 scenarios on a fresh site and a measurement on 2000 pages.**

* **A bundle lost the password of a protected page**, so after the import its text was public. The password now travels with the page and the learning path; the bundle holds the protected text anyway, so it is as confidential as before.
* **Saving a page in the editor made user 1 its reviewer** when the "Reviewed by" field was left alone, and the footer showed that name. Fixed; existing values are not changed, because user 1 may be the real reviewer: check pages that name user 1.
* **A cached page of a signed-in reader, served to a guest, still failed search and filters** with a refused nonce. The script now retries once without it and drops it for the page; the quick search says when it fails.
* **The accordion navigation unfolded and folded on every page view**, because the script that folds it loads deferred. One line in the head marks the page as scripted before it is painted; the website export carries it too.
* **A bundle update into a parent handbook took over pages and learning paths of its child handbooks.** The lookup stays inside the handbook named.
* **A sync lock taken over from a dead run could be released by that run**, letting a third one in; the upgrade lock was not a lock at all. Both are now held by a token and released only by their holder.
* **The plugin produced bundles it then refused to import**, because the bundle check used the limits of the Markdown ZIP import. Bundles have their own limits (1 GB, 20000 entries, a per-file limit that follows the free memory), each with a filter the message names; files left out are listed in the report. AVIF images are accepted.
* **The website export's search indexed the navigation instead of the page text**, theme fonts were not found, "1 pages found", and a password-protected page was exported as a form that only works online. Fixed; protected pages are left out, of the page list and of the navigation on every exported page.
* **Smaller:** keyboard focus stayed in the row when a lesson reached the top or bottom; an import that loads no pages shows its notes; the learning path hint says to reload after choosing a handbook; terms a GitHub sync creates follow the rights of the page's author; setting GitHub as a source needs the right to upload files; the attachment page and media item of an author's own page open for that author; the learning path switch rebuilds the rewrite rules after every plugin has registered; deleting a user no longer costs a query per page; the taxonomy label set has a name of its own; the ZIP leaves out the libraries' command-line tools; removing everything also removes the plugin's bookkeeping on images and on pages a bundle created.


**Found in a standards review of the whole code, read file by file against the WordPress coding and inline documentation standards.**

* **A cached comment list could reach a reader with another read rule.** WordPress keys its comment query cache by the query arguments only, so with a persistent object cache a guest could be handed the list a member had just loaded, comments on internal pages included. The plugin's access rule now goes into the cache key.
* **A contributor without the right to upload files could set GitHub as a page's source over REST**, and the scheduled sync then sideloaded the page's images on their behalf. The source fields are no longer exposed over REST, and writing them takes `upload_files` everywhere.
* **The website export cut content from edited templates.** Removing the parts that need a server matched across block boundaries, so a block with attributes swallowed everything up to the next one. Blocks are now removed from the parsed template.
* **A "Parent page" line in a Markdown transport block could hang a page under any page of the same title**, regardless of the right to edit it. It now takes a page the importer may edit, like the parent chosen on the screen.
* **The search field of the entry page had no border and no background**, and the learning path bar, the path list and the source note lost theirs too: the colour variables were defined only inside the plugin's other containers. Found in a browser test; the rest of the stylesheet is unchanged, checked pixel by pixel.
* **The blocks of the plugin could not be selected in the editor.** They declare API version 3 but rendered without the block wrapper, so there was no outline and no toolbar.
* **Privacy:** people named individually in a handbook's access list now appear in the personal data export; an erasure keeps the entry and says so, because removing it would silently end an active account's access; a deleted account leaves every access list.
* **Imports:** a bundle update leaves pages alone that the importer may not edit and says how many; an import as ordinary pages finds its pages again, so the run rules apply and no duplicates appear; a ZIP names the files it left out for being too large; an area the user may not view is not exported as the whole handbook; a GitHub folder import stops when GitHub's request limit is used up instead of losing pages.
* **Smaller:** the overview shows handbooks at every depth; Bulk Edit checks the reviewer like the other forms; a page deleted for good leaves the cached tiles at once; the metadata footer prints the stored review day in every server time zone and leaves out the role when the role taxonomy is switched off; the facets carry the labels of their taxonomies; the edit screen of a handbook does not offer hidden handbooks as parents; comments follow the read rule of their page in wp-admin too; the notices about pages without a handbook and failed syncs count past 50; the "Load handbook" button is locked while an import runs; both bulk action bars offer the handbook field; moving pages into a handbook no longer rebuilds the rewrite rules; a stylesheet takes only fonts and images from inside the site into the export; a render or a sync that throws leaves no filter or flag behind; the website export route validates its parameters and fails with a status; the restricted level is called "Eingeschränkt" in German throughout.

### Added

* **A warning on the handbook screens when the active theme is a classic theme**, naming the cause and the two ways out.
* **Learning paths travel in a bundle.** A bundle carries the learning paths of the handbook in a new `paths` list, with their lessons as references to the pages in the same bundle; on import they point at the imported pages. An area export keeps only lessons inside the area; an import as ordinary pages brings no paths; on a site with learning paths switched off the paths are kept for later. The manifest version stays 1, so an older plugin imports the pages and ignores the paths. The bundle export now also leaves out a page the access filter hides, as the website export did.
* **Privacy tools.** A personal data exporter for feedback votes and for reviews, an eraser that removes a person from the voter lists (the totals stay), the same on deleting a user, and a suggested text for the privacy policy covering feedback, profile pictures from Gravatar, the GitHub requests and the reading progress kept in the browser. Who reviewed a page is exported but kept, as part of the page's editorial record.
* **Reference pages** for every meta field and every REST route, in English and German.

### Changed

* **The navigation reads the titles and addresses of a handbook's pages, not their text.** On 2000 pages with realistic content the memory peak of a page view fell from 54 MB to 8 MB, which had put large handbooks within reach of a 128 MB memory limit. Lists of lessons, search hits and filter results read their parent pages at once (a learning path of 20 lessons: 31 queries to 15), the learning paths of an entry page cost the same queries however many there are, the handbook previews on the overview are cached like the area tiles (ten handbooks: 55 queries to 4), and three switches a site never saved are stored instead of being looked up on every request. A learning path now shows the navigation of its handbook, as its template always intended.
* **Whoever may edit a page gets it back in the block editor, the preview and on the page itself.** An author's own new page has no handbook yet, an author's page in a restricted handbook lies outside what the author may read, and in both cases the block editor answered 404, the preview was refused and saving reported an error although the change was stored. WordPress's edit_post right now opens that one page; lists, search, navigation and the entry page still follow the handbook.
* **A handbook can be kept to administrators, in the back end too.** Whoever may edit other people's posts, every editor, read every handbook, so no handbook could be kept from the editors; and the back end showed every page and every file to everybody who may edit posts, and let every editor change any handbook's visibility. Now only administrators read everything (the `manage_options` capability, which the new filter `living_handbook_read_all_capability` can change). Everybody else, editors included, reads what a handbook grants them, on the page and on the handbook level alike. In wp-admin, other people's pages in a handbook the user may not read are left out of the page list and the media library and cannot be opened, deleted or read; the handbook itself cannot be edited, deleted or assigned to, and is left out of the handbook list, the block editor's selection and the plugin's pickers. Imports into it and exports of it are refused, and the comment screens show only comments on pages the user may read. One's own pages stay editable wherever they are, and pages in no handbook stay open to editors, because that is where they are filed. The page counts above the list in wp-admin still count every page.
* **Loading the app handbook again names what it left behind.** Pages still tied to the shipped copy whose file is gone are listed in the result and deleted nowhere; pages loaded without the connection to the source are no longer overwritten, and the result says how to get the current version.
* **A new installation's overview page lives at `/handbooks/`.** At `/handbook/`, the base of every handbook page, a subpage of the overview answered 404. Existing overview pages keep their address.
* **Whoever builds a learning path can walk through it before publishing.** The path bar appears on the lessons of an unpublished path for people who may edit it.
* **A refused page for visitors without access says why**, on saving and, for a page that became unusable later, below the selector.

* **JavaScript and CSS follow the WordPress standards, checked in CI.** The scripts are ES2015 or newer, formatted with the WordPress Prettier configuration and documented with JSDoc; the stylesheet follows `@wordpress/stylelint-config`, with BEM class names allowed. A `package.json` pins ESLint, Prettier and Stylelint for development only: nothing is built, the plugin still serves the files in `assets/` as they are, and none of the tooling ships. CI runs `npm run lint`, and Dependabot watches npm. The scripts that lived as text inside PHP, the website export's script and the area picker of the export screen, are files now and linted with the rest; an exported website carries `assets/site-strings.js` beside `assets/site.js`. Configuration reaches scripts as data through `wp_add_inline_script()` instead of `wp_localize_script()`.
* **The inline documentation says what the code does.** Some 190 findings: docblocks and comments that still described behaviour from before a change, among them the access rules, the app handbook pages and where temporary files go; missing docblocks on constants; summaries rewritten as sentences in the third person; every `phpcs:ignore` gives its reason; counts use plural forms; history notes carry the version that fixed them.
* **mermaid.js 11.17.2**, past a published KaTeX advisory in 11.16.0, with its version and checksum recorded, a script to update it, and the licenses of the libraries bundled inside it.
* **CI and release.** Fixed WordPress releases (6.8.11, 7.1.3) instead of a trunk that called itself "latest", with trunk as an allowed failure; Actions pinned to commits; the PHP-Scoper download checked against its checksum; the release waits for the integration tests; Plugin Check runs on the built ZIP; permissions read-only unless a job needs more.
* **Documentation.** It now says that editors and administrators read every handbook, what that means for authors in the block editor, what reloading the app handbook does with removed and handed-over pages, that the media library survives an uninstall, and what the plugin contacts outside the site. The German documentation follows German spelling throughout, the reading texts describe the current state instead of its history, and the changelog in `readme.txt` keeps the last ten versions. Minimum version, settings, block count, terminology and the bundle's handling of people match the code. The German technical documentation imports with its pictures, and the technical pages load in reading order.
* `SECURITY.md` names supported versions, a response time and private vulnerability reporting.

## [0.75.1] - 2026-10-26

A maintenance release from an independent review of 0.75.0. Every fix comes with a test that fails against 0.75.0; those were run against the old code one at a time.

### Fixed

* **The bundled libraries had published vulnerabilities.** Fifteen advisories against the three libraries in the ZIP, all published after 0.75.0 was built. `enshrined/svg-sanitize` 0.22.0 let a `javascript:` link through behind a DTD entity named like an HTML character reference (`&Tab;`, CVE-2026-107380); the fix exists only in 1.x, and the constraint `~0.19` held Composer below it, so the constraint is now `^1.1`. `league/commonmark` 2.8.2 had denial-of-service bugs in the core parser and the table extension, which the GitHub sync runs on Markdown from repositories the site does not control. `symfony/yaml` 6.4.42 could be crashed by one crafted `mkdocs.yml`. Now 1.1.1, 2.10.4 and 6.4.48. Nothing tested the SVG cleaning, so a green suite said nothing about it; `SvgSanitizeTest` closes that, including the case from the advisory.
* **The website export could carry files from outside the uploads folder.** The part of a link after the uploads URL was appended to the uploads folder unchecked, so a link to `…/uploads/../../wp-config.php` put the database password into the ZIP of the next export. The path is now decoded, may not climb with `..`, has to resolve inside the uploads folder and has to be a file type the site accepts as an upload. As a side effect an image whose name needs percent-encoding, `a picture.png`, is now found and copied; before it pointed back at the site.
* **A hand-written filter URL brought down the page.** `?lh_type[a][]=x` reached `sanitize_title()` as an array, a TypeError in PHP 8, on the page and through the REST filter, for any visitor and as often as they liked. Nested values are dropped now.
* **Learning paths answered 404 until somebody saved the permalinks.** The rewrite rules were rebuilt only when the switch was updated, and the first time it is used the option is added instead. Both now schedule the rebuild, and every version update rebuilds the rules once.
* **The three learning path blocks were unknown to the Site Editor.** It showed them as unsupported, and deleting such a placeholder removed the lesson list or the path bar from the template. They are registered in the editor now, like the other blocks that render from the page being read.
* **The media, comments and oEmbed card of a learning path were not guarded.** Those channels asked whether the parent was a handbook page, not whether it was a guarded type, so `/wp/v2/media` described the images of a path in an internal handbook to anyone.
* **Search, filters and feedback failed for guests behind a page cache.** Every page carried a REST nonce, a guest's included, and core checks a nonce whenever one is sent. A cached page served a stale one, and after a day every request of a guest was refused with 403. Guests get no nonce now, and the script sends the header only when there is one.

### Changed

* **Vulnerable dependencies are looked for.** Dependabot opens pull requests for Composer packages and Actions; CI runs `composer audit` on every push, and the release workflow and `bin/check-and-build.sh` refuse to build while a shipped package has a published advisory.
* **Tested up to 7.1.** The integration suite runs green against WordPress 7.1.3, as well as against 6.8 and 7.0.4.

## [0.75.0] - 2026-08-14

### Added

* **A handbook can now put its pages in an order and call it a learning path**, under **Handbook → Learning paths**, off until a site switches it on under **Settings → Learning paths**. A path is a title, a few sentences of its own, and a chosen sequence of pages that already exist in the handbook. On the path they are a numbered list with a Start button; on a page they are a bar saying which lesson of how many this is, with the way to the previous and the next one.

  This is the first of four stages from the concept, and the only one that runs before the wordpress.org submission, because it is the one that makes onboarding possible and the only one with no personal data in it.

  **What it deliberately is not.** Not a course system: no lessons of its own, no quiz, no grade book, no certificate, no SCORM. That market is taken, ten times over, and none of those products can do the one thing this can, which is to know when a page was last changed and last reviewed. A path adds an order on top of pages that are maintained anyway; it does not become a second place where content lives. A lesson is an ordinary handbook page, and it stays one.

  **The lessons are chosen with a search field, not a list.** A handbook of two thousand pages rendered into a select box is the mistake the core page-parent dropdown makes, and it was measured on this plugin: 2441 ms against 20 ms. The field asks a REST route scoped to the handbook of the path, which checks access for every hit before it answers, so it cannot offer a page the editor may not read.

  **The order is changed with Move up and Move down, not by dragging.** A drag needs a pointer, and WCAG 2.2 asks for a single-pointer alternative anyway (SC 2.5.7), so buttons that work with a mouse, a keyboard and a screen reader alike are the whole feature rather than half of it. The focus stays on the button that was pressed, which is the part that makes it usable without a mouse at all. Dragging can be added on top later; nothing in the data model or the markup is in its way. This answers the question the concept left open for the build.

  **Nothing about the path is maintained twice.** The stored value is a list of ids and an order, and everything else is derived when the page is read: a lesson that was deleted, unpublished, moved to another handbook or hidden from this particular reader drops out of the list, out of the numbering and out of the Next link, without anybody editing the path. The consequence is deliberate: the same path can be six lessons long for one person and eight for another, and the counter says what that person sees rather than what exists.

  **How a page knows which path it is being read in:** the links out of a path carry it, as `?lh_path=<id>`. A page can sit in several paths, and nothing on the page itself could say which one the reader came through. Remembering it in the browser instead would make one URL mean different things for different people and break the moment somebody shares a link.

  **No progress is stored on the server in this stage.** What has been read is a list of ids in that browser's local storage, which is enough to tick a list off and to say "3 of 8", and gone when the browser data is cleared or the device changes. So there is nothing personal to protect, export or delete, and no privacy hooks are needed yet. The settings page and the path itself both say so in plain words rather than letting somebody discover it. A record of attendance is the second stage, and it is a different promise.

  **Access was the part that had to be got right.** A learning path is a second post type carrying the same handbook term, so every read channel that was closed for handbook pages had to be closed for it in the same movement: the coarse query layer, the precise result filter, the single-page guard and the single-item REST guard now name a list of guarded types instead of the one type they knew about. A path that slipped through any one of them would publish the table of contents of an internal handbook, which is most of what a handbook is trying to keep to itself. That list is not narrowed when the module is switched off, because a site that switches it off still has its paths in the database.

  **One thing that would have been wrong and quiet:** a handbook's card on the overview counts its pages, and core counts every published object in a term. Learning paths sit in the same term, so the card would have started reporting twelve pages for ten pages and two paths, correctly by core's reckoning and wrongly by the card's. The taxonomy counts pages itself now.

  Switching the module off hides the type, its menu entry and its pages, and deletes nothing: the same promise the taxonomy switches make, and checked the same way.

  Nineteen tests came with it, in `TrainingTest` and `TrainingAccessTest`. Five of them guard a change to code that already existed, and those five were counter-checked by putting the old code back one at a time: without the guarded type list, two access tests and the REST guard fail; without the taxonomy's own count callback, the page count fails; without the one-handbook rule extended to the new type, a path keeps two handbooks. The other fourteen cover behaviour that has no older version to revert to.

### Changed

* **The translation check now sees the gap it could not see.** `TranslationCoverageTest` compared the catalogues against themselves: every entry in a `.po` has a translation. A string that never reached the `.po` was invisible to it, and that is exactly what happens when the build runs without gettext, because `msgmerge` is what carries a new string from the template into the catalogue. English would ship on a German site and every check would stay green, which is the 0.56.0 story again with a different cause.

  Two things close it. The test compares `living-handbook.pot` against both catalogues and names what is missing. And `bin/check-and-build.sh` stops with an error when `msgmerge` is not installed, instead of printing a note and carrying on: a release must not be built from catalogues that were not refreshed. Counter-checked by removing one translated entry from `de_DE`, which fails the test with that entry named.

  This is the threshold in the build the work list asked for, arrived at differently than the `msgattrib --untranslated` proposal it suggested: counting untranslated entries measures the same blind spot, because an entry that is not in the file cannot be counted as untranslated.

## [0.74.2] - 2026-08-09

### Fixed

* **The export showed the site's frame and its own at the same time, and then painted over the theme it had just exported.** 0.74.0 said it takes the theme along and renders the site's template. It did neither, visibly. Rico sent two screenshots side by side, and every one of the four faults is mine.

  **The theme's header and footer sailed straight in.** Core blocks are serialised without their namespace: the markup says `wp:template-part`, not `wp:core/template-part`. The list of blocks to cut used the long form for the core ones, so it matched nothing and removed nothing, which is the quietest kind of wrong. Every exported page carried the site's title, its menu and its footer, all pointing at a site the reader may not be able to open. The names are the ones in the markup now, and a test against a real theme holds them there.

  **The page tree was doubled**, the export's own down the left and the template's beside it. When the render moved to the template, the frame around it should have given up its navigation; it did not. A page rendered from the template gets a frame with a title bar and a search box and nothing else.

  **The theme's colours and fonts were overwritten by the very export that fetched them.** The layout set background, colour and font on `body.lh-body`, which is more specific than the theme's own rule on `body`, so the site's palette lost against a white fallback. Nothing about colour or type is set there any more; the theme's global styles decide, and the three looks that bring their own palette set it themselves. The custom properties now fall back through the theme's presets rather than straight to white.

  **The content was squeezed into a strip**, because a two-column grid sat around a template that already brings its own columns. That grid is only used for the fallback page now.

  Why the tests said green: they ran against the empty test theme, which has no header, no footer, no palette and no fonts, so all four faults were invisible. There is now a test that switches to Twenty Twenty-Five and checks the export against a theme that actually has a frame. Counter-checked both ways: put either the wrong block names or the second navigation back, and it fails.

## [0.74.1] - 2026-08-09

### Changed

* **The export screen clears itself after the download.** The finished export left its download button standing, and that button works exactly once: the file is handed over and deleted in the same request, so a second click could only ever answer "this export is no longer available". A control whose only possible outcome is an error message should not be on screen. It disappears once the download has started, the screen says the file has been fetched, and a moment later it is back to how it started, ready for the next export.

  The message behind that link is friendlier too, and more accurate: the likely reason somebody reaches it is that the file was already downloaded, not that anything expired or broke.

## [0.74.0] - 2026-08-09

### Changed

* **The export looks like the site now, because it takes the site's own stylesheet and the site's own template.** Rico's verdict on 0.73.0 was that the looks were beside the point: why can the export not simply use the theme's colours and fonts, and why does it ignore where the blocks were placed. Both were my mistake, not a limit. I had solved "there is no theme in a ZIP" by inventing one, instead of writing the theme out of WordPress.

  **The theme travels.** `wp_get_global_stylesheet()` is the theme.json layer: the palette, the font families and sizes, the spacing scale, the layout rules, all as `--wp--preset--*` custom properties. That is exactly what the plugin's stylesheet already falls back to, so putting it in the export recolours everything without a single duplicated rule. The core block stylesheet comes with it, or a columns block is two stacked divs and a separator is an unstyled line. So do the block supports the style engine collects while rendering, which live in no stylesheet at all and are what keeps columns side by side. Every URL in the result is resolved against this installation, copied into `assets/site/` and rewritten: fonts above all, because a `@font-face` still pointing at the server turns into a fallback font on the reader's machine, silently and without an error anywhere.

  **The page is the template.** The export renders `living-handbook//single-handbook`, the edited copy when the Site Editor has one, instead of assembling a page from a layout decided in the plugin. Blocks that were moved sit where they were moved to, because it is the same markup going through the same renderers.

  That needed one thing that is easy to miss: a real single-post query around the render. Half the blocks ask `is_singular()` or read the current post, and rendered outside a query they return an empty string and nothing else, so the first attempt produced a page with an empty navigation, an empty table of contents, no badges and no metadata footer, and no error to show for it.

  What cannot travel is cut from the markup before rendering rather than rendered and hidden with CSS: the theme's header and footer template parts, whose menus lead back to a site the reader may not be able to open, and the feedback prompt, the comments and the typeahead search, which all need a server. The table of contents block is filled here, from the heading anchors, instead of in the browser, so it survives with scripting off and on paper. The people are dropped from the metadata footer; the dates and the responsible role stay.

  The hand-built page remains as the fallback for an installation whose templates cannot be read, so an export is never empty for want of a template.

  The four looks stay. "Like this site" is now what its name says; the other three are for the copy that deliberately should not look like the site.

## [0.73.0] - 2026-08-09

### Added

* **The website export gets a look, chosen when exporting.** There is no theme in a ZIP, so 0.72.0 shipped one small layout and the site's own colours, and that was the only answer it had. Four now: *like this site* (the colours and text size set under Appearance), *plain, neutral* (no house colours, usually the right choice for a copy that leaves the team), *dark*, and *paper, for printing* (serif, a narrower measure, high contrast).

  Each look is a handful of `--lh-user-*` custom properties and nothing else, which is the whole reason this is cheap: the plugin's stylesheet reads every colour through that chain, so setting four properties recolours the badges, the cards, the freshness states and the metadata footer at once. No look restyles a component, which is what keeps them from breaking when a component changes. The export's own layout now declares the same properties, because the plugin scopes them to its own classes and the layout is not one of them.

  Two decisions inside that. A look either takes the site's colours or its own, never both: a dark page carrying half a light palette is worse than either. And `site` cannot be removed by the filter, because it is what an unknown choice falls back to. `living_handbook_static_export_themes` adds a look of your own.

  Every look also carries a print stylesheet, which the export was missing entirely: on paper the page tree, the search box and the footer are gone, links to the outside world print with their address, and a heading stays with the text under it. A static export is the copy people print.

* **Mermaid diagrams are drawn in the export.** They were already in the exported files, as `<pre class="mermaid">` with the diagram source in it, waiting for a library that was not there. The library ships with the plugin, so the export now carries it and its view script. It is 3.5 MB, so it travels only with an export that holds a diagram at all, once however many follow, and it loads only on the pages that have one. The view script picks its light or dark palette from the page background, so a diagram in the dark look comes out dark without being told.

* **Images and diagrams enlarge on a click**, as they do on the site, including the focus handling and Escape. This is `assets/frontend.js`, shipped as it is: the export gives the page the `living-handbook-page` class the script scopes itself to and the three overlay labels it reads, and nothing else. Its search, filter and feedback parts look for elements an export does not have and quietly do nothing, which is why there is no REST configuration in the file either.

  Writing a second, smaller lightbox for the export would have been the safer patch and the worse decision: two implementations of the same visible behaviour drift, and the one nobody looks at is the one that rots.

## [0.72.1] - 2026-08-09

### Fixed

* **The download button of the website export answered "the link you followed has expired".** The export itself was fine, the file was written, and the link to it was broken: the URL was built with `wp_nonce_url()`, which runs its result through `esc_html()`. That is right for an `href` written into HTML and wrong for a URL that travels back as JSON and is assigned to `link.href` in the browser. The `&` arrived as `&#038;`, so the browser read everything from the `#` onwards as the fragment, and neither the job nor the nonce ever reached `admin-post.php`. WordPress then said what a missing nonce always says, which is true and points nowhere near the cause.

  The nonce is added by hand now, with `wp_create_nonce()` and `add_query_arg()`. `StaticExportTest` checks the answer for an escaped ampersand, pulls the parameters back out of the URL and verifies the nonce against the action the download handler checks; with `wp_nonce_url()` back in place, it fails.

  Found by Rico on the first real export, which is also the answer to the note in 0.72.0 about what no test here covers: the tests built the archive correctly every time, and nobody had clicked the button.

### Changed

* The release documentation now says what running the integration tests requires: `LH_INTEGRATION=1` and a `WP_TESTS_CONFIG_FILE_PATH`, set up once per machine as `CONTRIBUTING.md` describes. Without the variable, PHPUnit stops at `Class "WP_UnitTestCase" not found`, which reads like a broken installation and is not one. Where that setup does not exist, the honest instruction is to push and wait for CI to go green before tagging, and the page says that too.

## [0.72.0] - 2026-08-09

### Added

* **A handbook can leave as a website**, under **Handbook → Export**, below the bundle: a ZIP of plain HTML files that opens by double-clicking `index.html`, with no server, no installation and no network. One file per page in folders that follow the hierarchy, the uploads it references alongside, a page tree, a table of contents, and a search. For the reader who has no access to the site at all: an audit that wants the wording as it stood on a date, an external team nobody wants to hand accounts to, a copy for the archive, a laptop on a train.

  This is the export the work list has carried since the plugin got its first one, deliberately parked until it was clear what it was for. It is not the bundle: the bundle carries a handbook as data to another WordPress, this carries it as finished pages to a person. The two now sit on the same screen and say which is which.

  **Not fetched over HTTP.** The obvious implementation, and the one a comparable plugin uses, asks the site for each page with `wp_remote_get()`. That request arrives as a logged-out visitor, so against a fail-closed handbook it exports thirty pages of "no access" and reports success. The pages are rendered in process instead, and every one of them is checked with `AccessController::can_view_post()` against the person who pressed the button. An export therefore holds exactly what its author may read, which is also the only rule that can be defended: the alternative, exporting everything, would turn a static copy into a way around the access rules.

  **It runs in passes.** A handbook of two thousand pages does not render in one request, and `set_time_limit( 0 )` only moves the failure into the web server. A pass renders until its budget is up, writes what it has into the archive, saves the job and answers with how many pages are left; the browser asks for the next one and shows the count. The same shape as the folder import, and `living_handbook_static_export_time_budget` moves the budget.

  **Everything inside is a path, not a URL.** Links between pages become relative paths to the file next door, uploads are copied into `assets/media/` and pointed at from there, and a page's file sits at the slug path of its ancestors, the key the bundle export already uses. Links to the outside world stay absolute, and so does a link to a page that was not exported: better an address that still works than a file that is not there.

  **The search works without a server**, which decided its form. The index is a JavaScript file setting a global rather than JSON the page fetches, because a document opened over `file://` is its own origin in most browsers and may not read the file lying beside it. For the same reason the table of contents is built on the server from the heading anchors instead of in the browser from the DOM.

  Four things are deliberately not in the export. Comments and "Was this helpful?" need a server. The facet filters need queries. Names and avatars are dropped from the metadata footer, because the file leaves the building and an avatar is a request to an external service; the dates and the responsible role stay. And the copy says twice what it is: the screen warns before the export, and a `README.txt` in the ZIP tells whoever finds it in a year that this copy has no access rules and stops being current the moment it is made.

  One bug found while building it, worth writing down because it is not obvious. The job id was passed through `sanitize_key()`, which lower-cases. The transient name then went through a database column whose collation ignores case, so the row was still found, and through an object cache that does not, so a pass read a stale copy of its own state and rendered the same page forever. The id keeps its case now, the way the import's does, and `StaticExportTest` pins the resume across three passes.

## [0.71.2] - 2026-08-09

### Fixed

* **The build script's own output is readable again.** On PHP 8.4, wp-cli 2.12 raises `Using null as an array offset is deprecated` inside its bundled `php-cli-tools` every time it prints a table, so `bin/check-and-build.sh` buried its result under hundreds of lines from code this plugin neither owns nor ships. The danger is not the noise itself: it is that a real error, a failed `make-pot` or a Plugin Check finding, scrolls past unread in the middle of it.

  Every `wp` call in the script now goes through one function, and it does two things because either alone is not enough. It asks wp-cli to run PHP without `E_DEPRECATED`, which works wherever `wp` is a shell wrapper that passes `WP_CLI_PHP_ARGS` on and does nothing where `wp` is the phar itself; and it drops output lines whose file path lies in `php-cli-tools`, which works everywhere.

  Selecting by path is the point. `2>/dev/null` would have been one character of work and would have swallowed every warning and every error along with the noise. A deprecation raised from this plugin's own code still comes through, unchanged, and so does everything Plugin Check says. `BuildScriptTest` holds that shape: a `wp` call that bypasses the filter fails the suite, and so does a filter that silences a stream instead of choosing lines. Counter-checked, both ways.

  Two smaller decisions: the exit status of the `wp` call is captured and returned, or the status of the pipeline would be grep's and a failed `make-pot` would read as a successful one. And `WP_CLI_PHP_ARGS` set in the environment wins, so a developer who suspects the deprecations matter can see all of them without editing the script.

  The price is that a `wp` call no longer streams; its output appears when it finishes. Seconds, for a build whose result can be read.

## [0.71.1] - 2026-08-09

### Changed

* **The four groups are called the classification now, and each one says what it is for.** 0.71.0 called them "vocabularies", which was not a matter of taste: the handbook already called them "Schlagwort-Gruppen" and the technical documentation called them taxonomies, so a fifth word for the same four things arrived on the settings screen while the other names stayed. Rico said so plainly, and he was right.

  One word per audience from here on. A reader sees **Einordnung** / **Classification**: the settings tab, the handbook page "Einordnung und Rollen pflegen" / "Classification and roles", and every sentence around them. A developer sees **taxonomy**, which is what WordPress calls it; the code comments, the hook documentation and the technical handbook use that and nothing else. Where a sentence needs a generic word for one of the four, it says "group".

  The four are also described now, which is what the question underneath the naming was actually about. On the settings tab, one sentence under each checkbox with real examples: what kind of page this is (page type), what it is about (topic), which role keeps it current (responsibility), who it is written for (audience). In the handbook, a paragraph each: what the group does, what belongs in it, and when a team can switch it off. Somebody about to switch one off has to know what they are switching off, and a label alone does not say that.

  Two decisions sit in that text, because they are the ones people get wrong: audience says who *should* read a page, not who *may*, since access hangs on the handbook and not on the page; and responsibility names a function rather than a person, so the entry survives someone leaving.

  Nothing about the behaviour changed. The option key, the stored value, the filter `living_handbook_enabled_taxonomies` and the tab slug are all as they were, so a site that saved switches under 0.71.0 keeps them.

  The two handbook files keep their names, `pflege/schlagworte-und-rollen.md` and `upkeep/tags-and-roles.md`, although their titles changed. Renaming them would give every site that syncs this handbook from GitHub a second page next to the old one, which is a worse trade than a filename that no longer matches its title.

## [0.71.0] - 2026-08-09

### Added

* **The four classifying vocabularies can be switched off per site**, under **Handbook → Settings → Vocabularies**: page type, topic, responsibility, audience. Four vocabularies are more than many teams want, and a handbook that only ever uses topics still carried the other three in the editor, in the filter bar, on every card and under every page.

  A vocabulary that is off disappears in six places: the column and the filter in the page list, the facet on a handbook's entry page, the badge on a page and on a card, the field in the editor sidebar, and the line an import reads from a transport block. The parameter of a switched-off facet is not read either, so a hand-written URL cannot bring it back.

  **Nothing is deleted, and that is the point.** The taxonomy stays registered, only its `show_ui`, `show_in_rest` and `show_admin_column` go to false: the terms stay, the pages keep their assignments, and switching it back on brings all of it back exactly as it was. A switch that quietly threw away work is a switch nobody dares to touch. The settings screen says so, and shows how many terms each vocabulary holds.

  The bundle export and import are deliberately not filtered by the switches. A bundle leaves this site, and dropping data on the way because this site happens to hide it would lose it for good.

  The handbook grouping itself is not in the list and cannot be switched off: access hangs on it, and a page that belongs to no handbook is invisible on the front end. `living_handbook_enabled_taxonomies` filters the list for a site that would rather decide this in code.

  One detail worth writing down: the stored value carries all four keys, on or off, rather than a list of the ones that are on. An empty list and "nothing saved yet" would otherwise be the same value, and they mean opposite things, so switching everything off would have read as "all four".

## [0.70.0] - 2026-08-09

### Changed

* **All four handbooks have the same folder shape**, `docs/<kind>/<language>/<handbook>/`, and the technical documentation gained the level it was missing: `docs/technical/de/living-handbook-technical/` and the same under `en/`. Rico asked why `docs/user/de/living-handbook/` had one level more than `docs/technical/de/` and whether that had to do with the import. It did.

  The import reads the language folder. What lies directly in it becomes a page of its own at the top level; a subfolder with a `README.md` becomes one page with everything else below it. So the user handbook imported as a start page with its areas beneath, while the technical documentation imported as a dozen pages side by side, with its `README.md` among them rather than above them. It now imports the way the user handbook does.

  The level was added rather than removed. Taking `living-handbook/` out of the user handbook would have promoted its areas to top level and broken the parent reference in the transport block of all 56 pages: much work for a worse result.

  The `README.md` of each technical folder moved down with the rest, which is what keeps the rule the same for all four import roots: no `README.md` directly in a language folder, because the import would read it as a page. The three folders nothing imports (`docs/`, `docs/user/`, `docs/technical/`) do have one, and they now say why.

## [0.69.0] - 2026-08-09

### Changed

* **The four handbooks live under one root**: `docs/user/de`, `docs/user/en`, `docs/technical/de`, `docs/technical/en`. They used to sit in three places, `handbuch/` for the user handbook and `docs/` plus `docs-de/` for the technical documentation, which was two roots for the same kind of thing, a German folder name in an English repository, and the language once in the path and once in the folder name. That had grown rather than been designed; once all four shipped and were offered in one dropdown, the reason for it was gone. Rico asked why, which was the right question.

  Moved now rather than after the wp.org submission, because from then on there are published links pointing at `docs/…`. Relative links inside each tree survived the move (the trees moved whole); the links that had to be rewritten are the ones from the handbooks into the technical documentation, `README.md`, `CONTRIBUTING.md`, the customization link on the settings screen, and the path the hook-documentation test reads.

  Nothing changes for a WordPress site: the import offers the same four entries under the same names.

### Fixed

* **A second copy of the German technical documentation was in the package.** `docs-de/` contained a `docs-de/` of its own, nine files older than the ones beside them, from a copy command that ran twice and landed inside the folder rather than next to it. It shipped in 0.67.0 and 0.68.0, and importing the German technical documentation would have created nine duplicate pages under a folder page, because the import walks subfolders.

* **The German technical documentation shows its images again.** Its pages referenced `_attachments/…`, and that folder only ever existed next to the English text, so every image in `bloecke.md` was broken, in the workspace before the move and in the repository after it. They point at the one folder that has them now.

### Added

* **A README in every documentation folder**, so clicking into one on GitHub says what is in it rather than showing a bare file list: an index of all four at `docs/`, one for the user handbook, one for the technical documentation, and a German index beside the English one, which had none. The two import roots under `docs/user/` deliberately have none: the import reads a README at that level as a page, and an extra page called "Readme" at the top of a handbook is not what anyone wants. That reason is written in the folder above them.

## [0.68.0] - 2026-08-08

### Added

* **The overview lists the first page titles under each handbook.** A card said a handbook's name and its page count, which is what it is called and how big it is, not what is in it; three titles are what tell two handbooks apart. The length is a block setting, 0 to 10, three by default, and an "All pages" link appears exactly when there is more than is shown.

  The limit is in the query, not in the output: `PageTree::top_level()` fetches one page more than it shows, so five handbooks of two hundred pages cost fifteen rows rather than a thousand. DocsPress's "all" option is deliberately not copied, since it would put those thousand links on one page. The preview names pages, so it goes through the same access check as everything else, and it sits outside the card's own link, because a link inside a link is not markup a browser can make sense of.

* **A handbook can belong to another one, and the overview and the menu show it.** The grouping taxonomy has been hierarchical since the day it was registered and nothing read that, so a structure someone built was invisible: parent and child stood side by side as equals. Children are now set in below their parent, a child card names the handbook it belongs to, and a handbook that holds handbooks rather than pages of its own lists them instead of claiming it has nothing.

  Three rules go with it, each a decision rather than an accident. **Access is not inherited**: every handbook decides for itself who may read it, and a parent's rule says nothing about its children. **A child whose parent the visitor may not see moves up to the top level** rather than disappearing with it, because the alternative is a readable handbook nobody can reach. **The order inside a level is the name**; a sort field of its own can come when someone asks for one.

### Fixed

* **A handbook's pages are its own again.** Every query for the pages of a handbook asked WordPress for a term of a hierarchical taxonomy, and WordPress answers such a question by including the terms below it. Nothing had a term below it until now, so nothing showed; the moment a handbook got a parent, the parent's entry page, its search, its filters and its export all picked up the child's pages and filed them under the parent's name. `include_children` is off in all nine of those queries now. One page belongs to exactly one handbook, so a handbook's list is its own pages.

## [0.67.0] - 2026-08-08

### Added

* **The technical documentation ships with the plugin**, in English (`docs/`) and German (`docs-de/`), the way the user handbook already did. Decided on 2026-08-08 against loading it from GitHub, which would have given up the two reasons the app handbook ships in the first place: the version always matches the installed plugin, and no installation depends on a repository staying reachable. Measured before deciding: `docs/` is 184 KB against the 1.6 MB `handbuch/` already contributes, and of 51 links only four point at repository files that are not in the ZIP.

* **The import screen offers the four bundled handbooks instead of picking one for you.** It used to read the admin language and load the user handbook in it: right often enough to be annoying when it was wrong, with no way for a German admin to ask for the English pages, and no way to load the technical documentation at all. Now: user handbook and technical documentation, each in German and English, each into a handbook you choose. An entry whose folder is not in this build is left out rather than offered and then failing.

* **A handbook can be loaded without the connection to the shipped copy.** Tied, which stays the default, the pages are locked in the editor and a later load refreshes them, so they follow the plugin. Untied, they arrive as ordinary handbook pages, free to edit, which is what you want when a shipped handbook is the template for your own. The price is on the screen next to the checkbox: an untied copy is never refreshed again and ages with every update.

### Changed

* **The notice after a fresh install says two things instead of five.** It used to be one box holding a heading, a "start here" with a button, the overview page, a paragraph about creating a handbook, and a paragraph explaining that a page without a handbook stays invisible. Two of those were actions, one was a fact, and two explained a rule nobody had run into yet. It is now a numbered list of the two steps a new install needs, in the order it needs them, plus one line for the overview page. The rule about pages without a handbook stayed where it bites: the warning that appears on the page list when it actually happens.

## [0.66.2] - 2026-08-08

### Fixed

* **What the block settings set on the search bar and the filter bar now shows on the website.** The settings did reach the markup all along, as an inline style for a custom value and as a class such as `has-accent-background-color` for a preset one. The plugin's own defaults then overrode them: a plain `.living-handbook-filterform` rule is one class, exactly like the class WordPress adds, so which one won was decided by the order the two stylesheets happened to load. Worse, 0.66.0 shipped a rule that set `background: none` whenever `.has-background` was present, which erased a preset colour on purpose.

  The defaults of the three block roots (`.living-handbook-start__search`, `.living-handbook-filterform`, `.living-handbook-page-search`) now sit inside `:where()`, which has no specificity at all, so there is nothing left to tie with. That is the same mechanism core uses for its own block defaults.

* **A font size or a text colour set on the search bar reaches its parts.** Both arrive on the bar and travel to the label, the field and the button by inheritance, and a child with a rule of its own blocks that however the specificity is written. The label and the field were sized in `rem` and coloured explicitly; the size is now relative (`em`, inherited), and both hand their colour back as soon as the block sets one (`.has-text-color`). The button keeps its own colours: its label sits on an accent fill, and recolouring one of the two alone would break that pair.

## [0.66.1] - 2026-08-08

### Fixed

* The render callbacks of the search bar, the filter bar and the quick search asked WordPress for the block wrapper attributes unconditionally. `get_block_wrapper_attributes()` reads `WP_Block_Supports::$block_to_render`, which `render_block()` sets and which is null at any other time. WordPress 7.1 checks that property before using it; **6.8 and the current release do not**, so calling such a callback outside a block render is a fatal error there. A render callback is a public method and does get called that way, by a theme, by another plugin, and by this plugin's own tests, which is how the CI run on 6.8 found it while the sandbox on 7.1-beta stayed green.

  The check now sits in the plugin, where it does not depend on the core version: without a block being rendered there are no block settings to apply, so the markup gets the plugin's own class and nothing else. Two tests hold it, one rendering through `do_blocks()` so the settings demonstrably do arrive, one calling the callbacks directly. Counter-checked by removing the guard from the local copy of core: the previous release then fails with exactly the eight errors CI reported.

## [0.66.0] - 2026-08-08

### Changed

* **An entry page is three blocks: the search bar, the result column, the filter bar.** The entry block now renders the result column and nothing else, and the shipped "Handbook entry" template holds all three, so a fresh install has the page it had before, with the parts visible in the editor. The two columns come from the template's own Columns block rather than from a grid inside the entry block, which is what made the filter bar movable in the first place.

  This removes the two switches 0.65.0 added (*Show the search bar*, *Show the filter bar*). They existed because the entry block drew all three parts, so placing one separately would have drawn it twice; a setting whose job is to manage a weakness is worse than not having the weakness. What is placed is what renders.

  A site that has saved its own copy of the entry template in the Site Editor keeps that copy, which still has the old single block, and therefore loses the search bar and the filter bar until the template is reset or the two blocks are added. That is stated rather than worked around: guessing at a saved template is worse than one clear step.

* **The two search blocks were named a word apart** ("Handbook search" and "Handbook search bar"), and the wrong one renders nothing on an entry page, which is how it was found: inserting it produced an empty spot and no reason why. The search bar of a handbook is now **Handbook search** (`living-handbook/search-form`), and the one that lists pages as you type is **Handbook quick search** (`living-handbook/search`). The block names in post content are unchanged, so nothing has to be re-inserted.

* **The quick search renders wherever the page knows its handbook**, an entry page included, instead of bailing on anything but a single page. Rendering nothing is a fair answer when there is no handbook; it was not a fair answer here.

### Removed

* `.living-handbook-layout` and `.living-handbook-aside`. The entry block no longer draws a two-column grid with a sidebar, so both classes are gone from the markup and the stylesheet. The box the sidebar gave the facet form now sits on `.living-handbook-filterform`, which is the element that survived, and custom CSS that targeted the two should move there. Documented in `customization.md`.

## [0.65.0] - 2026-08-08

### Added

* **The search bar and the filter bar are blocks of their own** (`living-handbook/search-form`, `living-handbook/filters`). Until now `Entry::render_entry()` drew both in one fixed layout: search on top, facets on the right, cards in the middle, take it or leave it. A template can now place either control where it wants, and the entry block has two switches, *Show the search bar* and *Show the filter bar*, for leaving out what has been placed elsewhere. Existing templates are unchanged: both default to on.

  The part that decided the work was the AJAX contract. The facets replace the main column, and the script used to look up its controls inside the entry element. A control placed as its own block is not inside it, so the lookup moved to the document: a term archive shows exactly one handbook, so the document is the right scope. Without JavaScript both forms submit to the handbook as before.

* **Search results carry the sentence the words were found in**, with the words marked, under the title. Eight results whose titles all start with the same word are eight guesses; the sentence is what decides which one to open. It is the page's own text around the hit, not its excerpt, because an excerpt is the same text for every search and says nothing about why this page matched. A page that matched by its title alone shows no sentence.

  The snippet travels as segments, each saying whether it is part of the hit, and the browser builds the `<mark>` elements from text. Markup built from page content would have to be escaped correctly at every step; segments have nothing to escape. It is read from the post that already passed the access check, not from a second query.

* **Sections have an address.** h2 to h4 get an id built from the heading's own text, with a counter for repeats, and a `#` link beside the heading that appears on hover and on keyboard focus. The ids used to be made in the browser from the position of the heading (`lh-section-3`), which is not an address to pass on: inserting a heading anywhere above silently moved every link below it. Nobody outside had copied one yet, which made this the cheap moment. An id set by hand in the editor still wins, and `living_handbook_heading_anchors` switches the whole thing off.

* **The two search blocks take the visual settings the core blocks have**: colour, border, typography and spacing through block supports, plus label on or off, its wording, the placeholder, and for the search bar the button's wording and position (outside the field, inside it, or none). Deliberately not by wrapping `core/search`: it fixes `action` to `home_url()` and the field to `name="s"`, has no filter of its own, and its markup has just changed. The collapsible variant of the core block is left out until someone asks for it.

### Changed

* In wp-admin the filter bar now follows the column checkboxes **while the page stays open**. 0.64.0 decided this on the server, which could only hide a filter, never bring one back: the control was not in the document. Every filter is rendered now and hidden with `hidden` when its column is off, and a small script flips that as the Screen Options checkboxes change. Without the script the bar is still right for the columns the page was loaded with. A vocabulary with no term at all is still left out entirely, because that cannot change while the page is open, and an active filter is still never hidden.

## [0.64.0] - 2026-08-08

### Changed

* The filter bar above the handbook list follows the columns. WordPress already lets each user switch columns off under "Screen Options", this plugin's columns included, and it has nothing of the kind for filters, so a list stripped down to title and handbook still carried seven dropdowns, most of them for columns that were not on screen. A filter now goes with its column: hide **Topics** and the topic dropdown goes too. One control, two effects, and deliberately no second place to configure the same thing.

  A vocabulary with no term at all is left out as well, whatever its column does, because its dropdown could only ever offer "All topics" and selecting it changes nothing.

  One case does not follow the rule: a filter that is currently narrowing the list is drawn even when its column is hidden. The query var lives in the URL and does not care what is on screen, so dropping the control would leave a list filtered by something invisible, with no way to undo it. One dropdown too many is the smaller harm.

  `Admin/ListScreen.php` holds both questions, and `Maintenance` and `GitSync` ask it, so the review-status and source filters obey the same rule as the five taxonomy ones rather than each inventing their own.

### Fixed

* A comment in `Maintenance::register()` still claimed priority 25 for the review-status filter, which was changed to 15 in 0.62.0 when the filters were put in column order. The code was right, the comment was not.

## [0.63.1] - 2026-08-05

### Fixed

* The shipped handbook now follows the team's handbook rules in full. Every one of the 56 pages gained the two transport fields it was missing, `Eltern-Seite` and `Letzte Aktualisierung`; the twelve start pages gained the `Slug:` line, without which an imported start page would take the slug `readme` and every area would collide on it. The top-level start page carried the page type "Background / Concept" where the rule says "Area overview". Two pages in the content area both claimed order 3, so their sequence in the navigation was decided by the title rather than by intent.
* Two diagrams were drawn left to right where the rule is upright, because the content column is narrow and a horizontal diagram ends up small.
* Two alt texts still described three review states. There have been four since 0.60.0.
* `docs/customization.md` said ten colour fields; there are eleven since the fourth freshness state got its own.

## [0.63.0] - 2026-08-05

### Changed

* The bulk action for moving pages into a handbook is a single entry, **Move into a handbook…**, with the handbook chosen in a dropdown that appears beside the bulk menu. 0.62.0 put one entry per handbook into that menu, which grows with every handbook a site creates and reads as a list of unrelated actions rather than one action with a target.

  WordPress gives a bulk action one dropdown and nothing else, so the second control is added by hand. It is rendered by PHP into the filter row, which sits inside the same form, and a script moves it beside the bulk menu and shows it only while the move is selected; one copy per bar, since WordPress draws the bar above and below the table. If the script never runs, the control stays where PHP put it and still works: placement is what the script does, not function.

  An empty choice is refused by the browser's own validation, through `required` on a placeholder option with an empty value, rather than by a dialog. The server checks as well, because a submit can arrive without any of that, and answers with a notice saying nothing was moved instead of reporting a silent success over zero pages. The action is not offered at all while the site has no handbook to move into.

## [0.62.1] - 2026-08-05

### Fixed

* Plugin Check reported three findings on 0.62.0 that the plugin's own `composer lint` did not: an unsanitised `$_POST['as_pages']` in the bundle import, and the `meta_key`/`meta_value` lookup in the redirect for moved pages. The input is sanitised. The lookup stays, with the reason written where it sits: it runs on a 404 only, `meta_key` is indexed so the scan covers this site's moved pages rather than all of `wp_postmeta`, and the alternative (an autoloaded option holding every old path) would be read on every request instead of a rare one.
* The cause behind all three, which matters more than the three: `phpcs.xml.dist` used `WordPress-Extra`, and Plugin Check runs the full `WordPress` standard, which carries two rule groups Extra does not. Local lint was therefore weaker than the check that decides a wordpress.org submission, and this class of finding could only surface after a release. `WordPress.Security` and `WordPress.DB` are now in the ruleset, which brought up exactly these three across the whole codebase and nothing else, so "composer lint is green" now means "Plugin Check is green".

### Changed

* The redirect for a moved page asks the database nothing on a site where no page has ever been moved. A single option decides, set by the first move. Before this, every 404 on every installation ran a meta lookup whose answer on almost every installation is no. Counter-checked.

## [0.62.0] - 2026-08-05

### Added

* **Existing WordPress pages can be moved into a handbook**, from the bulk actions on the page list, one entry per handbook. Changing `post_type` is the whole move and is exactly why doing it by hand goes wrong, so three things happen with it. The pages get the handbook, because access is fail-closed and a handbook page without one is not moved but gone. Their old paths are remembered and answered with a 301, because WordPress does not redirect on a type change and every link, bookmark and search result pointing at `/about/` would otherwise die the day it became `/handbook/about/`. And subpages always come along, not as an option: a bulk dropdown has no room for the question, and the answer "no" leaves children whose parent is no longer a page and whose own address is built from that chain. Moved pages arrive as "Not reviewed", which is the honest state for a page that has just become documentation.
* **A bundle can be imported as ordinary WordPress pages.** The importer's reading, unpacking, sanitising, media sideload and hierarchy are all independent of the post type; one line decided it. What comes along is the text, the images, the diagrams and the structure. What does not is everything the handbook adds around a page: no handbook, so no access rule, and no navigation, table of contents, badges, feedback or source note, because those live in the handbook template and in blocks that check their context. Pages created this way are always drafts, whatever the bundle says, because a bundle exported from an internal handbook would otherwise be published by the act of importing it. Counter-checked.

### Changed

* The first level of the navigation is indented under the handbook title, like every level below it. Since 0.61.0 the title is the root of the tree, but the level under it still sat flush with it, which made the handbook name read as a label above a list rather than the top of it.
* The filters above the handbook page list follow the order of the columns they filter: handbook, the four vocabularies, review status, source. WordPress prints its own date dropdown before the hook and cannot be reordered, so the date stays first.

### Removed

* The duplicate handbook column from 0.61.0. `handbook_set` was registered with `show_admin_column`, so the list already had one; 0.61.0 added a second, in a better place and with a better empty state, and shipped both. The taxonomy's own column is switched off and the plugin's stays.

## [0.61.0] - 2026-08-05

### Added

* A **Handbook** column in the handbook page list, directly after the title. The list mixes every handbook and you could filter by handbook without ever being able to read one off a row. A page with no handbook shows a dash with a screen-reader note saying what that means, because such a page is invisible on the front end and this list is where that gets noticed.
* **Bulk Edit** for the review date, the review interval and the reviewer. Quick Edit answers "I reviewed this page today"; a handbook of two hundred pages raises a different question, "these forty are reviewed yearly by the same person", and answering it page by page is a large part of what makes a big handbook feel unmaintainable. The responsible role was already there, because WordPress offers flat taxonomies in Bulk Edit by itself; meta it offers nothing for. Every field defaults to "leave unchanged": the form submits all of them, so "not filled in" and "cleared" look identical on the wire and are told apart in the handler. Counter-checked, because that distinction is the one mistake on this screen that cannot be undone from the screen.

### Changed

* The handbook title in the navigation is an ordinary link to the handbook's start page, and the small arrow that used to lead there is gone. The arrow existed for a technical reason and testers read it as noise: the whole navigation was a native `<details>` with the title as its `<summary>`, and a `<summary>` can toggle or it can link, not both dependably. The title row now has the same shape as every other row with children, a toggle button on the left and a link beside it, so the handbook name behaves like every other name in the list. The block is no longer a `<details>`; `.living-handbook-nav.is-collapsed` marks the closed state, and `.living-handbook-nav__home` is gone.
* The freshness threshold idea from the same conversation was dropped rather than built. The measurement behind it was real (WordPress loads every page of a hierarchical post type into memory to draw the list, 2441 posts and 323 ms against 20 posts and 12 ms with an explicit sort order, `wp-admin/includes/post.php`), but the conclusion was not: 323 ms once in wp-admin is not worth trading a view for, and switching the tree off above a threshold would have removed it exactly where a large handbook needs it most.

## [0.60.0] - 2026-08-05

### Added

* A fourth freshness state, **Not reviewed**, for a page with no review date. It existed as a value (`FreshnessStatus::NONE`) but had no label, and every place that draws a badge or a dot skipped it explicitly, so a freshly imported handbook showed nothing at all where its freshness belongs and a reader could not tell "fresh" from "forgotten". It now appears in the page footer, on the card, in the status filter of the page list and as its own colour field in the settings. Neutral grey on purpose, measured at 5.59:1: a page nobody has looked at is not overdue, and colouring it like a warning would make every fresh import look like a failing handbook. The dot is an outlined circle rather than a filled one, because the four states must be told apart without relying on colour (WCAG 1.4.1), and an empty shape is the honest picture of a field nobody has filled in.
* Documentation for seven filters the plugin has been firing with no mention anywhere: `living_handbook_access_denied_title`, `living_handbook_access_denied_message`, `living_handbook_anonymous_feedback_limit`, `living_handbook_archive_allowed_hosts`, `living_handbook_archive_max_bytes`, `living_handbook_import_time_budget` and `living_handbook_export_user_identifier`. An extension point nobody can find is the same as not having one.
* `HookDocumentationTest`, which compares `docs/hooks.md` against every `apply_filters` and `do_action` in the source, in both directions, and requires each one to have a section of its own rather than a passing mention. Counter-checked. Its search matches across line breaks, because the first version of it did not and reported a clean result while seven hooks were missing.

### Changed

* `CHANGELOG.md` is now in the [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) format: `## [version] - date` instead of the readme syntax it borrowed, which left this file without structure and without a single date. Dates come from the release tag where there is one and otherwise from the commit that raised the version; four early entries carry no date at all, because the history does not record one and a plausible date would be a made-up one. Older entries keep their narrative bullets: sorting them into Added and Fixed after the fact would mean guessing. New entries group theirs, starting with this one. The file header now states what each of the two changelogs is for, and the smoke test checks that both carry an entry for the released version rather than only this one.

### Fixed

* The feature list said "a responsible role mapped to a current person", which promises more than exists: there is a responsible role per page (the `handbook_role` vocabulary) and a reviewer as a WordPress user, but no running role-to-person mapping. wp.org reads that description at submission, so it now names what is built. Rico's own framing of why the promise was wrong in the first place: the assignment has to be settled per page anyway.

### Removed

* Three hooks that were announced as planned and never built: an action after an import, a filter on the metadata output, and one on the freshness evaluation. A hook is a commitment whose signature cannot be changed later without breaking whoever relies on it, and these three came from a list rather than from a use. Kept as a note with signature and purpose in the project's own workspace, to be built when something actually needs them.

## [0.59.0] - 2026-08-05
* Three colours were fixed values in places that have no background of their own: the freshness dot on a handbook card, and the two error messages (the one the feedback block shows when its request fails, and the one the facet filter shows). Measured on a dark surface (#1e1e1e) the dots reach 2.65:1 and 2.61:1 against the 3:1 that a meaningful graphic needs, and the error text 3.07:1 against 4.5:1. Each now mixes a third of the theme's own text colour into the status colour, which darkens the hue on a light theme (8.4 to 9.0:1) and lightens it on a dark one (5.3 to 5.6:1), with one expression and no second set of values to keep in step. The hue survives, so overdue still reads as red. Measured in a browser afterwards, not only calculated: the values a real engine computes for --lh-ok-on-surface and its two siblings are the ones the arithmetic predicted. This closes the "contrast on theme colours" question from 2026-08-02 in the direction decision 42 set: what can follow the theme, follows it. What stays fixed are the badges, and they stay fixed for a reason that is now written into the stylesheet: a badge brings its own background, so its pair is self-contained and clears 4.5:1 on any theme, the tightest being 4.76:1.
* The German translations are checked by the test suite instead of by somebody remembering. 0.56.0 shipped a whole settings tab in English on a German site and nobody noticed for a release; an untranslated string is invisible to everyone except the person reading the wrong language. `TranslationCoverageTest` asserts that every entry in both shipped catalogues has a translation (bar the plugin's own URLs and the author's name), that de_DE and de_CH cover the same strings, and that de_CH really is de_DE with the sharp s resolved to ss rather than a second text drifting away from it. Counter-checked: blank one translation, or put a ß back into de_CH, and the matching test fails. It is a unit test with its own .po parser, so it runs in CI without gettext installed.
* Documentation: `docs/releasing.md` no longer claims that `Stable tag` runs ahead of what is released. It does not, and the reason is worth writing down: the version is raised in the release commit itself, so between releases `main` carries the last released version. Verified across v0.53.0 to v0.58.0, where the header, the constant and `Stable tag` all read the tag's own number at every tag. What the page now says instead is the condition under which that would stop being true. `CONTRIBUTING.md` says plainly what "welcome but not actively solicited" means in practice: open an issue before writing code, because the task list is not in this repository, so an issue tracker with nothing in it does not mean there is nothing to do.

## [0.58.0] - 2026-08-05
* Comments can be decided for a whole handbook, not only page by page. WordPress switches comments per page, which is the right size for a page and the wrong size for a handbook: turning them on across two hundred pages means opening two hundred pages. A handbook now carries a Comments setting under Handbook, Handbooks, with three values. "Each page decides" is the default and changes nothing, so an existing site notices no difference. "Open" and "Closed" override every page of that handbook. Deliberately an override and not a default: a default would have to be written onto every existing page the moment it is set, and would then be wrong for every page imported afterwards. Closing hides the comment form, exactly as closing comments on a single page does; comments already written stay readable and are not deleted, because deleting somebody's writing should be an act, not a side effect. Anything the setting does not recognise reads as "each page decides", so a stray value in the database cannot open comments on a whole handbook.
* The import no longer breaks links to other websites. `Postprocessor::convert_md_links()` matched every link whose address ends in `.md` and, finding no page of that name in the import, stripped it to plain text and listed it as a dead link. That rule is right for a relative link and wrong for an absolute one: the shipped handbook links to the developer docs on github.com, whose file names end in .md like anybody else's, so every fresh installation lost six of those links and reported them as broken. A link that names a host, whether by scheme or by a leading //, is now left exactly as it is. Three tests, all counter-checked, and the middle one guards the other direction: a relative link sitting beside an external one is still resolved.
* Documentation, the part a newcomer meets first. README and CONTRIBUTING said CI ran the coding standards, the static analysis and the unit tests; it also runs the whole integration suite against MySQL on every push and pull request, and CONTRIBUTING went as far as calling those tests "kept separate", which reads as optional for the four fifths of the suite that catches most regressions. Both now say what actually runs. New: `docs/README.md`, an index with a reading order, because the order existed only in a sentence in README and anybody arriving from a search landed in the middle of it. New: `docs/releasing.md`, because the release rules lived in two shell scripts and a workflow file, and the first thing anybody gets wrong is the version number, which sits in three files that a build script compares and then refuses to explain. New: `.github/CODEOWNERS`. The pull request checklist gained the integration tests, the counter-check rule for new tests, and the second changelog, which it had never mentioned.
* New: `.wp-env.json`, so a working WordPress with the plugin in it is `composer install` and `npx wp-env start`. There was no documented way to run the plugin at all, only to test it. Two things are set up because both look like a broken plugin rather than a missing setting: pretty permalinks, without which a handbook entry page at /handbook-set/<slug>/ cannot be served, and the note that the plugin needs a block theme, without which its templates are ignored and the front end silently falls back to the theme's own layout.

## [0.57.0] - 2026-08-05
* Comments on a handbook page work now. They never did: the post type has supported them since the beginning and the access filters cover them (comments_clauses, comment_feed_where, rest_prepare_comment), but no shipped template ever rendered a comment block, and the import wrote comment_status => closed onto every page it created, on top of the site default. So a page with comments open showed nothing, and the setting looked broken because from the outside it was. The single-page template now ends with the core comments block, which renders nothing while comments are closed, and the two import paths no longer decide about comments behind the site's back: the default comes from one place, Settings, Discussion, as it does for every other post type. Existing pages keep whatever they have; a re-import no longer forces them shut.
* Mermaid diagrams follow the page instead of always drawing light. The plugin started mermaid with nothing but startOnLoad, so it used the light default: connecting lines in #333333, which on a dark theme are all but invisible. Both the front end and the editor preview now pick the scheme from the background they are drawn on. Plain brightness decides, because the question is light or dark and the full WCAG luminance would not answer it differently.
* An imported diagram keeps its text alternative. Mermaid has accTitle and accDescr for exactly this, and the block and the viewer already read data-title and data-description, but the import threw the directives away: the accessible label then fell back to the diagram source, so a screen reader was read "graph TD; A-->B" instead of what the picture says. Affects the seven diagrams in the shipped handbook, which get their labels back on the next load.
* The Custom CSS field can no longer make every handbook page call a foreign host. It stripped "<" and nothing else, so an @import or a url(https://...) pasted from somewhere turned every reader of every handbook page into a request to a third party, with a referrer. Both are now removed unless they point at the site itself or are a data: URL. Only an administrator can write in that field, so this was never a hole another account could use; it is the accident that it prevents, and a handbook is the wrong place for that to happen unnoticed.
* Anonymous feedback has a ceiling of 200 votes per page and hour, filterable through living_handbook_anonymous_feedback_limit and switched off with 0. An anonymous vote is deliberately not tied to a person, so it cannot be deduplicated, which means each one is a database write with nothing in the way. The ceiling protects the page and says so with a 429; it is not a one-vote-per-person rule and does not pretend to be, that is what signing in is for.
* An export bundle carries the reviewer's login instead of their e-mail address. Both identifiers serve the same purpose, re-attaching the reviewer on the target site, and one of them is more personal than the other in a file that leaves the site. The importer reads both, so bundles written before this still resolve. The trade-off, stated rather than hidden: matching by login fails where the same person has a different login on the target site; living_handbook_export_user_identifier puts the old behaviour back.
* Internal: the settings page slug lived in three places (a constant in GitSync, a constant in Settings and a literal in the post type). One of them decides now.
* Corrected from the review: Navigation::branch() does not need a depth limit. A page has one parent, so a cycle in post_parent is a component with no path from the root, and the walk starts at the root. Such pages never render, which is its own kind of wrong, but it is not a recursion and no guard was added. The reasoning is written into the method so the question is not asked a third time.
* Documentation: the minimum WordPress version is 6.8 in README.md, docs/getting-started.md, docs/templates.md and CONTRIBUTING.md, which all still said 6.7 while the plugin refuses to run there. CONTRIBUTING.md now also states the spelling rule for the shipped German content.
* The German translation catches up with the settings. The template in the repository was last generated before the appearance tab existed, so the ten colour fields, the text size and every explanation beside them reached a German site in English: that is what 0.56.0 shipped, and a screenshot of the settings page is how it surfaced. The template is regenerated from source, de_DE carries the 23 strings that were missing, de_CH is derived from it with the sharp s resolved to ss, and the compiled catalogues (.l10n.php and the per-script JSON) are rebuilt from both. Checked in a running WordPress set to de_DE, not assumed from the file.
* Internal: bin/check-and-build.sh no longer rewrites the translation files when nothing about them changed. make-pot and msgmerge stamp POT-Creation-Date on every run, so a rebuild that found no new string still left the working tree differing from the commit it was built at, by one line. The script now keeps the previous file whenever everything apart from that stamp is identical, which is what makes "the zip matches the tag" a statement one can check rather than hope for.

## [0.56.0] - 2026-08-04
* The settings screen is split into five tabs: GitHub sync, Appearance, Feedback, Access, Uninstall. Each tab is its own settings group, which is not cosmetic: options.php walks the group of the submitted form and calls update_option() for every option in it, with null for the ones the form did not send, so one group across five tabs would empty the four tabs that were not on screen, on every save. A test pins that no option appears in two groups and that every registered option belongs to one, and an unknown tab in the address falls back to the first rather than rendering a form whose save writes nothing.
* Handbook → Settings → Appearance has the ten colours that matter and one text size, so a theme that gets it wrong no longer sends people to the Custom CSS field with a list of variable names. The rule the plugin is built on does not change: an empty field means the theme decides, that is the shipped state, and nothing is printed for an empty field. What is set is printed as --lh-user-* on :root, and the stylesheet reads every variable as var(--lh-user-x, <theme preset>, <fallback>), which gives three levels in the order of intent: the defaults follow the theme, the fields beat the defaults without a specificity fight, and CSS written by hand beats both because it names --lh-x directly and is printed last. The picker offers the theme's own theme.json palette as swatches, so a site picks a colour the theme already uses; a value that is not a hex colour is dropped rather than repaired, because it ends up inside a style element. Two colours are deliberately not fields: the page-type badge takes the accent, so the three chips under a page stay told apart by colour, and the topic and audience chips have a pair each. The text colour on a filled control is not a field: it is derived from the accent, black or white, whichever has the higher contrast. Text size is a percentage of the plugin's own text, not of a page's content, which belongs to the theme. Every font size in the stylesheet is now a multiple of --lh-base, which stays undeclared and therefore falls back to 1rem: at 100 percent the rendered sizes are identical to before, measured in a browser, and one value moves all 23 of them together and keeps the proportions they were tuned in. That is what a theme like Nodes needs, whose own text is 30.75px while the plugin sizes against 16px and looks small beside it. Eighteen tests, counter-checked on the failures that would be silent: a value that is not a colour getting through, a stylesheet variable renamed out from under a field, a font size left in rem, and two tabs sharing a settings group.
* Fixed: the settings a site made were missing on a handbook block rendered outside a handbook page, in a header, a footer or a template part. The Custom CSS was attached to the one place that enqueues the stylesheet on handbook views, not to the stylesheet itself, so the same block was styled one way inside the handbook and another way beside it. Both the settings and the Custom CSS now travel with the handle, like the script data since 0.56.0.
* Fixed: deleting the plugin left the no-access page setting behind in the database.
* The two page layouts the plugin ships are rearranged, and the navigation ships as an accordion. On a single page the page itself comes first, title then content, and everything about the page follows it in one block at the foot: the feedback prompt, the source note, the badges and the metadata footer. The badges used to sit above the title, where they are the first thing read on a page whose title has not been read yet; the source note was in no shipped template at all, so a GitHub-backed page said nowhere that editing it in WordPress is pointless. Two static separator blocks carry the dividers, so a divider is there whether or not its neighbour renders: a guest without public feedback gets no prompt, a page maintained in WordPress gets no source note, and the foot does not collapse either way. The handbook search moves into the left column under the navigation, because both answer the same question, and both templates ask the navigation for the accordion display: a handbook six levels deep does not fit a 22 percent column as a full menu. An installation that has saved either template in the Site Editor keeps its own version, which is the point of a plugin template; Design → Editor → Templates → Clear customizations brings the plugin's back. BlockTemplatesTest pins what a fresh installation gets, counter-checked on the three failures that say nothing at runtime: an unknown block name, a broken block comment, and a navigation that is not an accordion.
* A handbook view no longer costs a database query per page in the handbook. The reader filter runs on the_posts, which WordPress applies before it fills its own caches, so deciding access read every row back from the database twice, once for the post and once for its handbook membership. Both caches are now filled for the whole result set at once, and the membership is read through get_the_terms() instead of wp_get_object_terms(), which bypasses that cache. Measured on a seeded handbook of 2000 pages: the entry page went from 2027 queries and 1.48 seconds to 24 queries and 0.45 seconds, a single page from 2015 queries to 17, the navigation tree from 2009 to 10. The rule is unchanged, only what it costs.
* Fixed: a page could end up in two handbooks, and then showed the navigation of a handbook it is not in. The data model says one handbook per page and everything built on it assumes exactly that, but nothing enforced it: the block editor renders the handbooks as a list of checkboxes and lets you tick two. The result was not an error message but a page whose navigation tree does not contain it, whose entry page is the wrong one, and which appears in two handbooks at once. The rule is now enforced where the terms are written: ticking a second handbook moves the page instead of adding to it, because ticking a box is a deliberate act. Which handbook a page belongs to is also answered in one place now (`Handbooks::for_post()`); the three copies of that expression did not agree, they read the handbooks in name order, so renaming a handbook could move pages from one navigation tree into another. An assignment made before this stays as it is until the page is saved again, resolves to the same handbook everywhere in the meantime, and stays fail-closed for access: every handbook of a page must allow the reader.
* Exporting a handbook no longer costs four database queries per page. Each exported page was asked for its terms in the four vocabularies one page at a time, around the cache that the query fetching the pages had already filled. On a handbook of 2000 pages that was 8011 queries and 3.4 seconds, in the request that also has to build the ZIP; it is now 11 queries and 0.3 seconds, and 13 MB less memory. ExportQueryCostTest holds it there, counter-checked: with the old lookup, eight times the pages cost five times the queries and the test fails.
* The custom fields the plugin writes follow one rule now, and two of them were in the wrong place. There were three prefixes: living_handbook_ for the editorial fields, _lh_ for the plugin's bookkeeping, and _living_handbook_ for the three feedback keys, left over from an earlier rename. Worse, the two fields that say where a page comes from, living_handbook_source and living_handbook_markdown_source, carried the public prefix, which put them in the Custom Fields box of every handbook page: switching the source from GitHub to WordPress there stops the sync without a word, and the other way round hands a hand-written page to the next sync, which overwrites it. Both are now protected, _lh_source and _lh_source_url, as are the feedback counters. The rule is: a field a person fills in is public and named living_handbook_, a field the plugin keeps about a page is protected and named _lh_. Both remain readable and writable over REST, where the permission check is unchanged. Plugin::maybe_upgrade() renames the rows of an existing installation, in order, so an installation from before 0.16.0 arrives at the current name in one run; the affected pages are dropped from the object cache afterwards, because the rows changed underneath it. Four tests cover the renames, that running the upgrade twice changes nothing, that an editorial field and another plugin's key are left alone, and that the moved keys really are protected.
* An import that runs into GitHub's request limit now stops instead of carrying on. GitHub allows 60 requests an hour without a login and says with every answer how many are left and when the count resets. Those two headers were never read, so an import that ran out of quota kept going and wrote an error onto every remaining page, leaving a handbook that looks imported and is not. It now stops on a whole page, reports how many pages it managed and when the limit comes back, and tells the screen not to ask again in the meantime. Nothing is lost: starting the import again updates the pages that exist rather than duplicating them. The headers come from api.github.com; the raw file host and the archive download have their own, opaque limits and report nothing, which is one more reason the archive path exists.
* Fixed: a link to a page that the import had not created yet was turned into plain text for good. Every page resolves its links the moment it is rendered, and a link with no target becomes text, which is what keeps a handbook free of dead links. During an import that rule fired too early: page one links to page two, page two does not exist yet, so the link was defused, and the closing pass, whose entire purpose is to resolve links once every page is there, found nothing left to resolve. Whether a link survived depended on the order of the work list. While an import is creating pages, an unresolved link is now left exactly as it is, and only the closing pass decides. Covered by a test that imports four pages in a ring, each linking to the next.
* The closing pass of an import runs in the same time budget as the import itself. It resolves the links of every imported page, which on a couple of thousand pages is tens of seconds of work, and it used to run in the request that had just spent the full import budget: the one request that has to finish, or the links stay raw. It is now the second phase of the same job and pauses between two pages exactly like the import does. The import screen says what it is doing, "checking the links on 240", instead of appearing to hang after the last page.
* An import no longer resolves each internal link with its own database lookups. Every .md link asked for its target by source path, then by slug, and the link text asked for the target's handbooks on top, so the closing pass of a folder import ran thousands of queries in the one request that has to finish for the links to work at all. The handbook is now read into lookup tables once per run, and the pages of the run are cached in one go. Measured on 200 pages with 5 links each: 5807 queries and 3.6 seconds became 3607 queries and 2.4 seconds. What is left is what wp_update_post costs per changed page, about six queries, not the links. Single pages converted on their own keep the old path, where one query beats reading the whole handbook.
* Internal: the navigation cache that never was one is out of the code. The version counter was bumped on every change and read by nobody, its docblock promised a cache for later, and uninstall deleted a transient prefix (lh_nav_) that has never once been written. The counter stays, because the area cards cache really does key off it, and it is now documented where it is actually used. Why the navigation is not cached is written down with the measurement instead of left open: its markup carries the current page and its open branches, so a cache would need an entry per page and per viewer, and what the navigation costs is the query behind it, 327 of 470 milliseconds on 2000 pages, which is shared with everything else that reads the handbook.
* Internal: the performance work has a measurement now, because optimising without one is guessing. bin/seed-performance.php seeds 2000 pages by default (300 hid exactly this class of bug), sets review dates so all three freshness states really render, defers term counting while it works and takes LH_SEED_RESET=1 to clear a previous run. The new bin/measure-performance.php renders the entry page, a single page and the navigation tree from the plugin's own block templates, cold and warm, and reports queries, time and every query that repeats, which is what makes an N+1 visible. Both are documented in CONTRIBUTING.md. AccessQueryCostTest pins the result: eight times the pages must not cost eight times the queries, and a guest still gets nothing out of a members handbook.
* Accessibility: an image or diagram that can be enlarged is now a real button (a diagram's button takes the full column, because a diagram is drawn to the width it is given and would otherwise collapse), so it is reachable with the keyboard, announces what it does and takes focus; the overlay no longer closes when the enlarged picture itself is clicked, and Tab stays inside it, which is what aria-modal already claimed. The page search no longer declares role=combobox with only an Escape key behind it: it is a list of links with arrow-key navigation, Escape to close, and a status line for the number of matches, so the results keep working as links. The result column of a handbook entry is no longer one live region around two dozen cards, which read the whole list again after every keystroke; a status line repeats the count sentence the list already shows.
* Corrected from the review: the two Table of Contents landmarks are not both exposed. The mobile and desktop variants are hidden by complementary media queries with display:none, so exactly one is in the accessibility tree at any width. No change was needed.
* The blocks now declare their own assets in block.json (editorScript, viewScript, style), so WordPress loads the handbook stylesheet and script exactly where a block is rendered. Before, one place decided from the current query whether this looked like a handbook view, which a block in a template part, a header or a footer is invisible to: such a block was rendered unstyled and without its script. The two shared handles are registered once, with their endpoints and labels attached to the handle rather than to one call site, and the editor bundle is named by the blocks instead of being enqueued on every editor screen from a global hook. A page with none of the plugin's blocks loads nothing.
* Internal: the handbook access form is covered by tests, ten of them. This is where the three term meta fields the whole access model reads are written, so the tests pin the closed side: an unknown or missing visibility falls back to members and never to public, a request without a valid nonce or without manage_categories changes nothing, only roles this site has are stored, people are resolved by login or id with unknown ones dropped and duplicates collapsed, and clearing the list clears it. The capability guard is counter-checked: removing it makes the test fail.
* Internal: the freshness rule and the page tree are covered by tests, fifteen of them. FreshnessStatus gains status(), the rule without WordPress and without the clock, so the boundaries can be pinned: on the due date a page still counts as reviewed, a second later it is due, and at twice the interval it escalates. A missing or unreadable date says nothing rather than "fine". PageTree is pinned on grouping by parent, ordering by menu order then title, publish only, one handbook at a time, and on the thing that matters most: it is read through the ordinary query, so a guest gets nothing out of a members handbook.
* Internal: MarkdownImportPage is covered by tests, twelve of them. The ZIP reading is extracted into read_zip() so its bounds can be tested without a real upload (entry count, per-file and total size, hidden and __MACOSX entries, a file that is not an archive), and the page-writing endpoint is pinned on the decisions that cost content: a re-import matches by source path and updates instead of duplicating, a different path is a different page, a pasted draft never overwrites anything, a slug match stays inside its handbook, a re-import keeps the publication status, the written content is sanitized on this path too, and a contributor cannot take over a page another author published.

## [0.55.0] - 2026-08-02
* A folder import no longer has to finish inside one request. After IMPORT_BUDGET seconds (20, capped at 60 percent of max_execution_time, filter living_handbook_import_time_budget) it stops between two pages, saves the rest of its work list in a transient and answers with a job id; the import screen asks again with that id until the queue is empty. Links are resolved once at the end, over every page of the run. A paused import keeps its archive download and reopens the same file, so the repository is fetched once for the whole import, not once per pass. A job belongs to the user who started it, and an archive nobody came back for is collected on the next scheduled sync.
* A folder import of 20 pages or more (ARCHIVE_THRESHOLD) reads the files from one repository archive download instead of one request per Markdown file and per image. The file list still comes from the tree API, so a small import keeps the per-file path and does not fetch the whole repository for a handful of pages. A failed archive download is not fatal: the import falls back to single requests and notes why it is slow.
* Fixed: a MkDocs project was imported flat, with file names as titles, whenever its mkdocs.yml configured a Python plugin. The recommended Mermaid setup writes !!python/name:pymdownx.superfences.fence_code_format, a built-in YAML tag no PHP parser resolves, so Symfony YAML threw and the whole file, nav included, was discarded without a word. The nav block is now read on its own when the file as a whole cannot be parsed. That case is not reported: the navigation arrived, which is all the import wanted from the file. Reported are the cases where the structure did not arrive, no nav, an unreadable file, no YAML reader on the server, so a flat import is never a silent surprise.
* Fixed: the media endpoint described every image of an internal handbook to anyone: an attachment takes its status from its parent, the parent is published, so title, alt text and file URL were handed out in the collection and in a single read. An attachment now inherits the visibility of the handbook page it belongs to. The file in wp-content/uploads is a separate matter, the web server delivers it without asking WordPress; see the FAQ.
* Translations: the German .po is complete (26 strings filled, 25 stale fuzzy entries reviewed and confirmed), and de_CH is added, derived from de_DE with the sharp s resolved to ss. Both locales ship .po, .l10n.php and the per-script JSON.
* The bundled Composer libraries are moved into LivingHandbook\Vendor\ by PHP-Scoper during the release build, so a second plugin shipping league/commonmark, symfony/yaml or enshrined/svg-sanitize in another version can no longer decide which copy the import uses. Only vendor/ is prefixed, never src/; the three places that name a library class ask the new Support\Vendored, which answers with the prefixed name in a release and the plain one in a development checkout. The build fails without PHP-Scoper (LH_SKIP_SCOPER=1 overrides it for local tests) and verifies afterwards that the prefix took and the libraries still work, see bin/verify-vendor-prefix.php.
* Internal: uninstall.php is covered by tests, seven of them, pinning what a deletion does and what it must leave alone; its own lookups are marked internal like every other maintenance query, so the content removal cannot be narrowed by the reader filter in a context where the plugin's hooks are registered.
* Internal: the release is gated behind the full check suite, the WordPress test matrix is pinned to 6.8 and latest, and the CI actions are updated.

## [0.54.0] - 2026-08-01
* A signed-in visitor who opens a handbook they may not read now gets an explanation and the status 403 instead of a 404. New setting Access, No-access page; the built-in message is filterable through living_handbook_access_denied_title and _message. The singular main query is no longer narrowed on pre_get_posts, because that produced the 404 before the guard could decide.
* Fixed: the app-handbook import publishes at once and now requires edit_others_posts, not edit_posts.
* Fixed: oEmbed described internal pages. The type is registered with embeddable => false (honoured from WordPress 6.8) and the lookup and response are filtered. Requires at least raised to 6.8.
* Fixed: the area-card cache is keyed per viewer.
* Fixed: a cross-handbook link keeps the file name as its text instead of the target title.
* Hardening: edit_others_posts on back-end AJAX reads, JSON_HEX_TAG on the export screen, is_uploaded_file on the ZIP import, auth_callback with the object id, export bundle in the system temp directory, no wp_cache_flush on uninstall, sanitize_callback on every REST-writable meta field.

## [0.53.0] - 2026-08-01
* Fixed: the scheduled sync skipped every handbook that is not public. Cron runs without a logged-in user, and the reader filter narrowed the maintenance lookup to public handbooks, so a members or restricted handbook was never updated, silently and without an error. Internal lookups now opt out of that filter; front-end reads stay filtered exactly as before.
* Fixed: an internal link on a page of a non-public handbook could be degraded to plain text during a sync and written back, only to reappear on the next manual sync.
* Fixed: re-importing into a non-public handbook through the REST import endpoints created duplicate pages instead of updating the existing ones.
* Internal: the access layer gained AccessController::internal(), which marks the plugin own lookups, plus integration tests covering the scheduled sync across all three visibilities.

## [0.52.0] - 2026-07-28
* Mermaid diagrams can now be clicked to enlarge in the lightbox, like the images. The enlarged diagram gets a light backing so its lines and text stay readable on the dark overlay.
* The bundled app handbook now sits under a single top page, "Living Handbook", with every area and page nested beneath it, one clean tree instead of many top-level entries.
* Fixed the entry filter list on themes that render checkboxes as block or full-width elements: the checkbox is kept small and native, so its label stays beside it instead of dropping below or stretching across the column.
* During this cycle the entry list contrast was raised and then reverted, so the lists use the theme's own colours; tune them through the Custom CSS setting if you want more.

## [0.51.1] - 2026-07-27
* The bundled app handbook is now complete in German and available in English as well, translated from it. The English pages still carry the German screenshots for now; localized ones will follow.

## [0.51.0] - 2026-07-27
* Images in handbook content can now be clicked to enlarge, in a dark overlay like the core Image block's lightbox, closed by a click, the close button or Escape. This is a handbook-only feature because handbook images are stored as plain HTML, not Image blocks, so the core setting never reaches them. A raster image becomes clickable only when it is shown smaller than its real size, so small icons are left alone; an SVG is always clickable, since it stays sharp at any size.
* Mermaid diagrams now render on the bundled app handbook too. The script that draws them only loaded on GitHub-synced pages, so on a locally loaded app handbook (a WordPress-source page) the diagrams stayed as code. It now loads on any handbook page whose content holds a diagram.

## [0.50.4] - 2026-07-27
* The bundled app handbook was expanded: the German pages now carry screenshots and diagrams, and the text stresses more clearly that a page can be tailored in look and function through the blocks and templates. Reload the app handbook to get the new version.

## [0.50.3] - 2026-07-27
* An imported image is now attached to the page it belongs to, so the media library shows it as uploaded to that page instead of unattached. A shared image keeps the first page it landed on.

## [0.50.2] - 2026-07-27
* Imported SVG images now sideload even when the site does not allow SVG uploads: the plugin permits the SVG mime type only for the moment it stores its own already-sanitised SVG, not for user uploads in general. This is why the app handbook's diagram images did not appear.
* An image on a handbook page is now capped at the column width, so a large screenshot no longer overflows the page.

## [0.50.1] - 2026-07-24
* App handbook pages are now locked in the editor, like GitHub-synced pages: they are managed content that a re-load replaces, so editing them by hand would only be lost on the next load. A notice on the page says so.
* Fixed a relative image reference with a percent-encoded path (a space as %20) not resolving to the file on disk, so such an image is now sideloaded too.

## [0.50.0] - 2026-07-24
* The app handbook now ships with the plugin instead of loading from GitHub, so it always matches the installed version and no install depends on a repository staying reachable. The "App handbook" tab imports it from the bundled folder; loading again after a plugin update refreshes the pages. A fork can still point the tab at a GitHub repository through the living_handbook_app_handbook_url filter.
* The GitHub folder import now brings images along: an image a page references by a relative path (like ../assets/x.svg) is fetched from the repository and sideloaded into the media library, so it is no longer a link that 404s on the site. The same happens on every later sync, and shared images are stored once.

## [0.49.0] - 2026-07-24
* Public feedback: a new setting lets logged-out visitors vote "Was this helpful?" on public pages. To stay privacy-friendly it stores nothing personal, no cookie, no IP, no identifier, so the same visitor can vote again after reloading; the trade-off is no per-person limit. Off by default. On internal pages, logged-in users still vote once each regardless of this setting.
* Feedback can be reset per page: a "Reset feedback" action in the handbook list clears a page's counters, for a page reworked after weak feedback.
* The URL bases of a handbook page and a handbook grouping (/handbook/, /handbook-set/) can now be changed with two filters, living_handbook_post_type_slug and living_handbook_taxonomy_slug, for a site that needs a localized base. Changing them on a live site rewrites URLs and needs the permalinks flushed.
* New handbook pages default to comments closed, so a handbook is not a comment thread unless you want one. Imported pages, the app handbook included, are created with comments off; switch them on per page in the Discussion panel.
* Documented how to detach a GitHub-synced page and keep it in WordPress: switch its Source to "Maintained in WordPress" and the content stays, the sync stops and the editor unlocks.

## [0.48.0] - 2026-07-24
* Import: a "## Transport-Metadaten" heading inside a fenced code block is no longer mistaken for the page's own transport block, so a page documenting the metadata format keeps its code block instead of being cut off there.
* Import: MkDocs admonitions ("!!! note", "??? tip") now become a blockquote led by the title, instead of collapsing into stray text with lost indentation.
* The GitHub source note now links to the source file on GitHub, next to the "maintained on GitHub" line.
* Handbook tables render with visible lines between rows and columns, a wider first column and top-aligned cells, so an imported Markdown table reads as a table; a wide code block scrolls instead of stretching the page.
* The handbook navigation takes the surface background, matching the cards and the on-this-page box, and a separator line sets off the "Was this helpful?" block.

## [0.47.0] - 2026-07-24
* The import screen now shows its notes (links that resolved to no page, or an import cut short by a limit) in a highlighted block above the page list, instead of a plain line at the end where a large import buried them.

## [0.46.0] - 2026-07-24
* Internal links can no longer become 404s, by two mechanisms. First, a folder import now records each page's repository path, so an internal .md link resolves to its page exactly by path, regardless of slug; this fixes links to a folder's README, whose page takes the folder name as its slug, not "readme". Second, a link that still resolves to no page is turned into plain text instead of a raw .md link: the text stays, the dead link cannot reach the browser, and the link comes back on its own once the target page exists. The import still lists every such link so a typo or missing page stays visible.

## [0.45.0] - 2026-07-24
* Fixed internal links turning into 404s on GitHub-sourced pages. The import resolved a page's internal .md links to real pages, but every later sync re-rendered the Markdown and left the links raw again, so the first scheduled sync after an import broke every cross-link. The sync now resolves the links too, the same way the import does.

## [0.44.0] - 2026-07-23
* The GitHub folder import now reports internal .md links that point at no page. After it wires up every link whose target exists, anything left pointing at a .md file is a dead link, a typo or a page not yet written, and the result list names the page it is on and the file it points at. This makes a large handbook with many cross-references far easier to keep whole.

## [0.43.0] - 2026-07-23
* The GitHub source note ("This page is maintained on GitHub…") now reads as a note rather than body text: smaller, muted, with a subtle accent bar.
* Fixed a self-contradiction in the developer docs, where the limits section still said the folder import does not descend into subfolders, which it has since 0.40.0.

## [0.42.0] - 2026-07-23
* The GitHub folder import now respects the transport "Reihenfolge" of a page for its order, instead of overwriting it with an automatic value. Number only the pages whose order matters, keep the numbers small; everything else falls back to its import position and sorts after them. An area's order lives in its README.
* An index or README file that stands for a folder now takes its slug from the folder name, so an area page gets a clean URL instead of "readme".
* The app handbook is published on load rather than left as drafts. It is curated, editor-locked content, and its visibility is governed by the handbook it lands in, so a "members" handbook keeps it behind the login. Any other GitHub import still stays a draft for review.

## [0.41.0] - 2026-07-23
* The app handbook now comes from GitHub instead of being shipped inside the plugin. The documentation of the app lives in a public repository, so it has one source, can be read and edited where it is written, and every install pulls the current state instead of a snapshot frozen at release time. The import screen keeps its "App handbook" tab and one-click button; behind it is an ordinary GitHub folder import against a fixed URL, chosen by the admin language.
* This drops the bundled example handbook added in 0.39.0. A separate demo made little sense next to real documentation: a good handbook explains the app well enough that the reader can try it, the same way any application's manual does. The bundle export and import between sites is untouched; only the shipped copy is gone.

## [0.40.0] - 2026-07-22
* The GitHub folder import now descends into subfolders, and the folder structure becomes the page hierarchy. Previously only the files directly in the chosen folder were imported and everything landed side by side.
* A folder becomes a page: an index.md or README.md inside it becomes that folder's own page and its siblings hang under it; a folder with neither gets a page made from its name, carrying the area entries block, so a level that exists in the repository does not go missing from the navigation.
* The whole repository tree is now read in a single request to the Git trees API instead of one request per folder. Unauthenticated GitHub allows 60 requests an hour, so the old approach would have run out on any real documentation repository. At most 200 files are imported at once, and the result says so when the limit or GitHub's own tree limit was hit.
* On a re-import the repository decides the structure again, the same way it already decides the content of a synced page.

## [0.39.0]
* New: the plugin brings its own handbook along. Nine pages in three areas that document how a Living Handbook is built, written as a working handbook so it is at the same time an example: several page types, filled vocabularies and pages in every review state, so the page type, the filters and the freshness badges can be seen doing their job instead of being described. It is meant to be taken apart: read it, change it, delete it.
* It is loaded on request, on the import screen under the new tab "App handbook", and never on activation. Content that appears by itself is content nobody asked for. By default it goes into a handbook of its own with visibility "members", so nothing becomes public, and loading it twice never overwrites an edit. You can also load it into an existing handbook. The notice after activation points at it, because an empty install cannot show what a page type or a freshness badge is for.
* It can carry images: they ship in the plugin, are sideloaded into the media library on load, and are recognised again by a content hash so a second load does not duplicate them.
* It exists in English and German and follows the admin language. Its vocabulary terms attach to the seeded ones instead of creating a second set next to them, and its review dates are relative to the moment it is loaded, so it does not turn entirely overdue as the release ages.

## [0.38.1] - 2026-07-22
* Test quality: the new REST access tests got a counter-check. A test that only asserts "the answer does not contain this" passes just as happily when the answer is empty for everyone, which would prove nothing. The counter-check confirms that a content manager does get the content over the same four routes, so the negative tests fail if the routes ever stop returning anything.

## [0.38.0] - 2026-07-22
* Privacy: an export no longer writes the list of individually allowed people into the bundle. Those are e-mail addresses, and a bundle is a file that gets downloaded and passed on; the target site has its own users anyway. Visibility and allowed roles still travel. If a handbook is restricted to named people, set them again after importing.
* The separation of internal content over the REST API is now covered by tests: a logged-out guest and a subscriber get nothing from a members-only or restricted handbook, over the plugin's own filter and search routes as well as the core collection and single-item routes. Those two plugin routes are open on purpose so a public handbook stays searchable; the docblock now says so, and the tests make sure the checks inside them cannot quietly go missing.

## [0.37.0] - 2026-07-22
* Security: content that arrives already converted to blocks is now cleaned before it is stored. This closes a hole in the bundle import, where a prepared bundle could have carried active markup into the handbook and run it in the browser of every logged-in reader. Cleaning runs block by block, so the block structure is untouched; scripts, event handlers and unsafe URLs are removed. The same cleaning now also runs on the import screen's create endpoint, so it is a property of writing rather than of converting.
* This corrects an earlier decision. The bundle import used to insert content as it came, on the argument that block markup cannot pass through the HTML filter and that the required role was safeguard enough. Both were wrong: parsing the blocks first solves the first, and on a single site editors and administrators hold unfiltered_html, so the core filter does not run for exactly the people who may import. Found by a security review of 0.36.0.

## [0.36.0] - 2026-07-22
* Export moved to its own screen under Handbook, Export, the way WordPress keeps its own import and export tools apart.
* The import screen now holds everything a source needs inside that source's own tab: its field, its options and its import button. Nothing from another source is on screen, and there is only ever one button.
* Importing a bundle is now one of those tabs, next to pasted text, a ZIP and GitHub, instead of a separate block at the bottom of the page.
* The German translation of the export and import screens is complete again; the new strings had been left untranslated while the layout was still moving.

## [0.35.0] - 2026-07-22
* Tests for the bundle export and import: a round trip into another handbook, each of the three conflict rules, the protected flag, the vocabularies travelling with a page, and an area export carrying only its own subtree.
* Fixed, found by those tests: when a page was matched by slug, the restriction to the target handbook did not apply, because a query by name is treated as a lookup for a single page. An import into one handbook could therefore match a page of the same slug in a different handbook and, depending on the rule, skip or overwrite it. Both the bundle import and the Markdown re-import used that lookup and are corrected.

## [0.34.0] - 2026-07-22
* The bundle import can now be pointed at an existing handbook instead of the one named in the bundle. The chosen handbook keeps its own access configuration.

## [0.33.0] - 2026-07-22
* New: import a bundle. Upload a bundle exported from another site and choose what happens when a page already exists: skip it (the default, never overwrite), update it, or always create a new one. A page marked as protected is never overwritten either way, and nothing is ever deleted.
* On update the local upkeep stays put: the feedback counts and the review date, interval and reviewer belong to this site. A page created by the import does take those from the bundle.
* An imported handbook that did not exist here is created with visibility "members", even when the bundle says public, so an import can never silently publish content. An existing handbook keeps its own access configuration.
* Internal links between the imported pages are rewired to the new pages, GitHub-sourced pages resume syncing from their repository, and media travels with the bundle. Importing requires the content-manager role.

## [0.32.0] - 2026-07-22
* The export picker now works in two dependent steps: choose the handbook, and the second field lists only that handbook's areas. Previously it offered every handbook's areas at once, which is unusable once a site has more than a few.

## [0.31.0] - 2026-07-22
* Export now also does a single area: pick a top-level page and export just it and its subpages, instead of the whole handbook. The bundle still carries the handbook's configuration.

## [0.30.0] - 2026-07-21
* Housekeeping: the review-status filter no longer sets suppress_filters on its internal lookup, which the Plugin Check flags. No functional change.

## [0.29.0] - 2026-07-21
* New: export a handbook as a self-contained bundle (a ZIP with a manifest and the media) from Handbook, Import, at the bottom of the page. First half of the export/import feature; the matching import follows. The bundle carries the pages, the handbook configuration, the vocabularies and the freshness data, and keeps GitHub-sourced pages pointing at their repository. Requires the content-manager role.

## [0.28.0] - 2026-07-21
* The block editor now loads the handbook stylesheet only when you edit a handbook page, not in every editor. No visible change on handbook pages; other post-type editors just load a little less.

## [0.27.0] - 2026-07-21
* The handbook list now has a filter dropdown for every vocabulary too: page type, topic, responsibility and audience, next to the existing handbook and source filters, the same way the category filter works for posts. Filtering by taxonomy is standard; sorting the taxonomy columns stays off, because a page can belong to several terms.
* A review-status filter (reviewed, due, overdue, never reviewed) narrows the list by freshness. The Last reviewed column keeps sorting by date; the status, which also depends on each page's review interval, is now a filter of its own.
* Fixed the Last reviewed sort: pages without a review date used to split to both ends of the list. They now stay grouped and always follow the dated pages, in both directions.

## [0.26.0] - 2026-07-21
* The handbook list now has a Feedback column that sorts by net feedback (yes votes minus no votes), so the best and worst received pages are one click away.
* Two filter dropdowns above the handbook list: filter by handbook, and by source (GitHub or WordPress). Taxonomy columns stay unsorted on purpose, because a page can belong to several handbooks; filtering is the reliable way to group them.
* The two warnings on the handbook list, pages without a handbook and GitHub pages that failed to sync, now list the affected pages as direct links, so you reach each one in a click instead of hunting for it.

## [0.25.0] - 2026-07-21
* Fixed: the import progress messages ("Creating 3 pages", "2 links converted" and the like) are translatable again. Seven plural strings were calling the translation function without the plugin's text domain, so on a German site they stayed English; they now read in the site language.
* Access: back-end tools that run over admin-ajax, such as the classic editor's "link to existing content" search, again find handbook pages for users who may edit posts. The frontend visibility rules are unchanged; a page's content stays guarded, and comment visibility keeps its stricter rule.

## [0.24.0] - 2026-07-21
* Every handbook block now offers an HTML anchor and an additional CSS class under the block's Advanced panel. The anchor becomes the id of the block's root element and the class is added to it, so you can link to a block or target a single instance from the Custom CSS field or your theme.

## [0.23.1] - 2026-07-21
* Packaging: the build now strips every hidden file from the release ZIP, so a stray .fuse_hidden orphan from a network or FUSE mount, which the plugin repository check rejects, never ships. Silenced a false-positive lint warning on the one-time feedback-meta migration. No functional change.

## [0.23.0] - 2026-07-21
* Code review F7 completed: the Mermaid diagram block and the GitHub source-note block now also take their metadata from a block.json file, so every handbook block uses the same single-source registration. The render callbacks are unchanged, so nothing changes on the page. The Mermaid block shows a sample diagram in the inserter preview, and an empty Mermaid block no longer loads the diagram library until it has code.

## [0.22.0] - 2026-07-21
* Code review F7: the nine handbook blocks now take their metadata (title, category, icon, attributes, supports, keywords) from a block.json file each, a single source, instead of duplicating the definitions between the PHP registration and the editor script. The server render callbacks are unchanged, so nothing changes on the page, and the blocks gain a preview in the inserter.

## [0.21.0] - 2026-07-21
* The ZIP import's uncompressed size limit is now adjustable in code through the `living_handbook_zip_max_bytes` filter (default 100 MB), and the "too large" message reflects the active limit. It stays a safety limit; the real ceiling is the server's PHP upload and memory configuration.
* Code review F9: the navigation-injection helpers use the HTML API (WP_HTML_Tag_Processor) to add classes instead of regular expressions on core markup, so a change to the core navigation block's attribute order no longer silently breaks the handbook submenu. Inserting the submenu container stays a string operation, which the HTML API does not cover.

## [0.20.0] - 2026-07-21
* Code review round 3. Import errors that abort a whole operation (CommonMark missing, an unreadable or oversized ZIP, a GitHub API failure) are now returned as WP_Error with an HTTP status, so a failure shows up as a failed request in logs and dev tools instead of a 200 with an error field. Per-page failures within a batch still list the page and let the rest continue.
* Imported images are reused only when the plugin imported them before and their content is unchanged (matched by an import marker and a content hash), so a foreign upload that happens to share a file name is never picked up, and an updated source image is re-imported.
* The result count and pagination on a handbook now reflect the pages actually shown after the access filter, so the number matches the cards on a single page.
* The ZIP import limit is raised to 100 MB uncompressed. A GitHub file URL that cannot be fetched now reports the error on the import screen and creates no page, instead of leaving an empty draft that only reveals the sync error once opened.

## [0.19.0] - 2026-07-21
* Access-control hardening (code review F1): a coarse pre_get_posts layer now restricts handbook queries to the handbooks the current user may view. A third-party query that sets suppress_filters (the get_posts default), or a front-end read over admin-ajax, can no longer list the titles or excerpts of handbooks the user may not read. The precise, fail-closed per-page check on the display path is unchanged; this closes the two channels that bypassed it.

## [0.18.0] - 2026-07-21
* Security hardening from the 0.16.0 code review. GitHub fetches now use wp_safe_remote_get with redirects disabled, so a redirect cannot lead the sync to an unchecked host. Imported SVG images are sanitised (enshrined/svg-sanitize) before they reach the media library. The HTML sanitiser no longer allows raw input elements from imported Markdown.
* Fixed the background sync follow-up: a large sync continues on its own one-off event instead of a guard that never matched, so a full pass no longer stalls until the next scheduled run.
* Uninstall uses the plugin's own option-name constants and flushes the object cache, so versioned caches are also cleared on sites with Redis or Memcached.
* Housekeeping: the build verifies that the version matches in the header, the constant and the readme, and a redundant weekly-schedule shim was removed (WordPress ships it since 5.4).

## [0.17.0] - 2026-07-21
* Internationalisation of the JavaScript now follows the WordPress standard: translations load through wp_set_script_translations() and per-script JSON files generated from the .po at build time, replacing the previous hand-maintained bridge and its two string lists.
* The importer's counts use plural forms (_n): pages, images, drafts and converted links each read correctly in the singular or plural, in German and any other language.
* No visible change on an English site. On a translated site the block editor labels, the import screen and the progress messages read correctly.

## [0.16.0] - 2026-07-21
* Appearance: the handbook now follows your theme's colours. Surfaces, text and accent default to the theme's colour presets, and borders and secondary text are derived from them, so a dark theme, or a dark style variation a visitor selects, turns the cards, navigation and table of contents dark on their own. The stylesheet is consolidated and its breakpoints are documented.
* The entry search and the on-page search field now take the surface colour with a thin border, matching the navigation and the table of contents, and stay legible on a dark theme.
* Quick Edit: the last-reviewed date, the reviewer and the review interval can be set straight from the handbook page list, without opening each page.
* The metadata footer places each person below its date instead of beside it.
* Performance: the navigation and the area tiles load a whole handbook in a single query instead of one query per branch, and the shared list of readable handbooks is built in one place; the navigation cache is refreshed only for handbook changes.
* Continuous integration runs the integration test suite automatically on push and pull request; the database service, WordPress core and the test config are set up in the workflow.
* Privacy and housekeeping: the feedback counters use hidden meta keys (migrated automatically), the readme notes that a logged-in voter's user ID is stored, and the GitHub sync clears all of its scheduled events on deactivation.
* Inserter and internationalisation: the handbook blocks carry a description and search keywords, and small fixes ("OK" now shows the sync date, the sync-failed marker is translatable).

## [0.15.0] - 2026-07-20
* The import screen is reorganised into two steps: choose the target handbook, then pick one source in a tabbed switcher (paste, ZIP, or GitHub). Only the chosen source is shown, with a single import button, and the explanation moved into a collapsible help section.
* New "Handbook search" block: a search-as-you-type box for a single page. It shows matching pages as links, so the visitor jumps straight there without leaving the page.
* New "Custom CSS" field on the settings page: style the handbook from the plugin instead of the theme, so the styling is removed when the plugin is deleted.
* The default background sync frequency for a new install is now weekly (was daily). Existing sites keep their configured setting.
* The handbook admin menu shows a divider between the three usage pages and the six configuration pages.
* Polish: the import explanation is now a screen Help tab; live search on the entry page is debounced and shows real results (title and body matches); importing without a target handbook asks first; the review column is sortable and shown in the site date format; the overdue dashboard caps its list with a link to all pages; and small controls meet the minimum touch-target size.

## [0.14.0] - 2026-07-20
* Security: closed several access side-channels so per-handbook visibility holds beyond the single page. Reading the handbook list over REST is limited to editors; comments on a handbook you may not read are hidden from comment queries, feeds and single REST reads; and a page's visibility is combined fail-closed across every handbook it belongs to. The Markdown sync source is restricted to https hosts.
* The settings page now uses the WordPress Settings API: it posts to options.php (no resubmit on reload), validates through a sanitize callback, and shows the standard settings notice.
* Navigation is now self-contained and needs no other plugin: a collapsible native page tree with a Menu or Accordion display, a title that toggles the whole tree, and a link to the handbook start page.
* Accessibility: Mermaid loads only when a diagram is present, and on demand in the editor; each diagram carries a title and a text alternative for screen readers.
* Import: each source (paste, ZIP, GitHub) has its own button, per-page failures are listed with their reason, and a ZIP is read within bounded limits (2000 entries, 5 MB per file, 50 MB total).
* Terminology: the grouping is shown as "Handbooks", the cross-cutting filter taxonomy as "Topics", and the escalated freshness state as "Review overdue". The transport block now prefers "Thema" for the topic field; "Bereich" and "Themengebiet" keep working.
* Uninstall also removes the seeded vocabulary terms when you opt in to full content removal.
* Performance: fixed an N+1 query in the maintenance dashboard widget.
* Documentation: new getting-started and maintenance guides (English and German), plus corrections to the blocks, hooks and contributing docs.
* Tests: added REST permission and access-chain integration tests, and tests for the GitHub source allowlist and the HTML sanitizer.

## [0.13.0] - 2026-07-17
* First run: activating the plugin now creates the handbook overview as a normal page, so a fresh install shows something instead of nothing. A one-time notice points to it and explains the next step, and the page list warns about pages that stay invisible because they have no handbook. Nothing is created twice, and a page you delete does not come back.
* Fixed: the release build never shipped uninstall.php, so the uninstall cleanup could not run in an installed copy. It ships now.
* The handbook overview block now defaults to a list, which reads better for the handful of handbooks most sites have. The card/list switch is unchanged.
* Facet filters for hierarchical taxonomies (areas, page types, audiences) are shown as an outline: children are indented under their parent instead of being listed flat and alphabetically, which used to put a sub-area above its own parent.
* Re-importing the same source now refreshes the matching pages instead of creating duplicates, matched by source path, by slug within the chosen handbook, or by GitHub source URL. Slug and publication status are kept. A pasted draft still always creates a new page.
* Accessibility: visible focus outlines on all interactive elements, the table of contents moves keyboard focus to the target heading, reduced-motion preferences are respected, the feedback confirmation is announced, and the muted text colour now meets WCAG AA.
* Security: the feedback endpoint now only accepts votes from users who are allowed to read that page, not from any logged-in user.
* The transport block accepts "Bereich" next to the older "Themengebiet" for the area taxonomy; both are read, existing drafts keep working.
* Removed a leftover overview template that could never apply since the post type archive was switched off, and moved an inline script into a properly enqueued file.
* The developer documentation in docs/ was rewritten and corrected, including how to put the handbooks into your theme's navigation.

## [0.12.0] - 2026-07-14
* Interface polish: the admin menu is ordered and clearly labelled, taxonomy edit screens use the right labels, the handbook list shows each handbook's access, the on-this-page block is titled "Table of Contents", and the overview and entry blocks can show their items as cards or as a list. Block controls that had no effect were removed, and a body class lets a site style the handbook without affecting the rest.
* Facets now filter without a page reload through an access-checked REST endpoint, so the separate filter button is gone; search still works without JavaScript.
* New "Handbook menu" block that lists the handbooks a visitor may read, collapsing behind a toggle on small screens. Optionally, the accessible handbooks are injected into a core Navigation block, or one of its submenus, that carries the "has-handbook-menu" class, so they ride the theme's own navigation and mobile menu.
* Settings: an uninstall option to keep or delete all handbook content (including templates you edited in the Site Editor). Sync failures are surfaced as an admin notice.
* The duplicate post type archive was disabled; the overview lives on a normal page holding the overview block.
* Internationalisation: the editor labels and the import screen's status messages are now translatable in any language (English source), and the build generates the translation template (living-handbook.pot).
* Renamed the GitHub source meta keys to the living_handbook_ prefix for clean, unique naming.
* Disclosed the bundled third-party libraries in the readme (mermaid.js 11.16.0 MIT, league/commonmark BSD-3-Clause, symfony/yaml MIT).

## [0.11.0] - 2026-07-12
* GitHub sync (concept 06, way 1): a page can carry a Markdown source URL and is pulled on save, via Sync now, and on a schedule set on a new settings page (off, hourly, twice daily, daily, weekly; default daily). Its content editor is locked, the page overview shows the source, and a placeable block marks the public page. A whole GitHub folder can be imported from a tree URL via the contents API.
* Security: the handbook content type is now registered non-public (kept out of the XML sitemap, feeds and oEmbed) while single pages and the archive stay reachable and access-guarded. The feedback endpoint now requires a logged-in user and counts one vote per user and page. Synced GitHub HTML is filtered through wp_kses before it is stored.
* Robustness: the Markdown source is limited to an allowlist of hosts (raw.githubusercontent.com, filterable) to prevent server-side request forgery; the scheduled sync runs in bounded batches instead of pulling every page in one run; the folder import reports a GitHub API rate limit clearly; a versioned upgrade routine runs migrations after an update; uninstall.php clears the plugin's options and caches (content removal is opt-in via a filter). Added an "Area overview" page type for area start pages.
* The build now ships the production Composer dependencies (vendor/) so import and sync work in an installed copy.

## [0.10.0]
* Markdown import overhaul: one import UI (paste, ZIP, or a GitHub file/folder URL), support for github.com blob URLs and raw URLs, whole-folder import, and MkDocs nav-driven structure from mkdocs.yml (titles, order, parents). Transport metadata and README are applied on import and sync; internal .md links and their visible titles are resolved across a directory import; Mermaid diagrams and collapsible details render correctly. New blocks appear under a "Living Handbook" category.

## [0.9.0] - 2026-07-08
* Navigation is now available on handbook entry pages as well as single pages, and offers a Menu or Accordion display.
* Feedback and metadata are now two separate blocks.
* On-this-page is a collapsible box covering H1 to H6, with a depth setting (overridable per page), a mobile placement above the content, and smooth scrolling.
* The metadata block can show or hide the people (avatar and name); the top navigation item is bold and adjustable via CSS.
* New documentation for the blocks and templates, with CSS customization examples.

## [0.8.0]
* The navigation is rendered as a core Navigation block with a VSN block style, built fresh per handbook from the page hierarchy. Removed the single global generated menu.

## [0.7.0]
* Multi-handbook structure: the handbook archive is a chooser of readable handbooks; each handbook has its own entry page (term archive) with search, taxonomy filters, area tiles and recently updated cards.
* Single-page template with navigation, badges, an on-this-page column, feedback and a metadata footer, provided as block templates.
* Access is enforced on the handbook entry pages as well as single pages.

## [0.6.0] - 2026-07-07
* Fixed: the frontend stylesheet now loads on the overview page, so the cards are styled.
* Navigation menu generated from the page hierarchy, ready to be styled by the VSN plugin.

## [0.5.0] - 2026-07-07
* Frontend design following the prototype: overview cards with a freshness dot, a bordered navigation tree, and styled metadata footer, badges and feedback.
* Colours exposed as CSS custom properties for theme adaptation; see https://github.com/rfluethi/living-handbook/blob/main/docs/customization.md.

## [0.4.0] - 2026-07-07
* Overview and navigation blocks, and a "Living Handbook" block category.

## [0.3.0] - 2026-07-07
* Maintenance dashboard widget and handbook list columns.

## [0.2.0] - 2026-07-07
* Access configuration UI, maintenance metadata, freshness status, feedback counter, default frontend rendering, and a German translation.

## [0.1.0] - 2026-07-06
* Initial scaffold, data model, frontend access control, and internationalisation.
