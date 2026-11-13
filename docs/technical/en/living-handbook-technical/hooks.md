# Hooks

Living Handbook exposes extension points so you can adjust behaviour without patching the plugin. Hook names are documented here as they are added. The data the plugin keeps is listed in [meta-fields.md](meta-fields.md), and its REST endpoints in [rest-routes.md](rest-routes.md).

## Filters

### `living_handbook_can_view_post`

Filters the final decision on whether a user may view a handbook page. This is the single access decision used by every front-end read path (single pages, handbook entry pages, result sets, the facet filter endpoint, the feedback endpoint, single REST reads, the comment form and single comments over REST), and by the website export and the bundle export, which leave out what it hides from the exporting person, so a filter here takes effect everywhere.

Parameters:

- `bool $allowed` Whether access is granted by the built-in rules.
- `int $post_id` The handbook page ID.
- `int $user_id` The user ID (0 for a guest).

The built-in rules start with the capabilities, not with the handbook. Whoever reads every handbook, by default an account with `manage_options` (Administrator, see `living_handbook_read_all_capability`), is allowed every page, restricted handbooks included and pages without a handbook too; for such an account `$allowed` arrives as `true`. A page without a handbook is also readable for accounts with `edit_others_posts` (Editor), and for nobody else. For every other page the handbook's visibility, roles and people are consulted, for editors too: an editor reads a restricted handbook only when their role or they themselves are listed on it. Returning `false` here removes the page for that person from lists, search, navigation and exports. One exception lies outside this filter: whoever may edit a page under the WordPress rules (`edit_post`), so an author their own pages and a contributor their own drafts, gets that one page in the block editor, the preview and the single view, whatever the filter says. Otherwise a filter could take somebody's own work away from them. For other people's pages in a handbook the person may not read, the plugin itself denies `edit_post` (through `map_meta_cap`), so the exception opens such a handbook only for one's own pages.

The filter runs once for every page the navigation shows, so it has to be cheap. The navigation reads only the titles and addresses of a handbook's pages, not their content, and does not put them in the post cache: a callback that calls `get_post()` there costs one database query per page, a few thousand on a large handbook. Decide from the ID, the user and data you can cache, such as term meta.

The handbook-level check, `AccessController::can_view_term()`, which decides the entry page, the overview, the menu, the learning paths and the search and filter endpoints, does not run this filter, and neither does the protection in the back end that builds on it (page list, media library, editor, comments, handbook settings, the choice of handbook for import and export). Without a grant from the handbook it lets through only whoever reads every handbook. The right to edit a single page means nothing to it: that right opens the one page, not the handbook, and lists, search and navigation still follow the handbook's rules for an author. Nor do the comment lists and the comment feeds run it: they are narrowed in SQL, which cannot call a filter, so a callback that widens access does not reach them and they keep the stricter built-in answer.

Return a boolean. Example, grant a service account read access to every page. This does not open entry pages, the overview or the back end; for an account that should really read everything, use `living_handbook_read_all_capability`.

```php
add_filter(
	'living_handbook_can_view_post',
	function ( bool $allowed, int $post_id, int $user_id ): bool {
		if ( user_can( $user_id, 'read_all_handbooks' ) ) {
			return true;
		}
		return $allowed;
	},
	10,
	3
);
```

If you write your own read path, call `AccessController::can_view_post()` rather than reading the term meta yourself. It is the only supported way to ask the question, and it is memoized per request.

### `living_handbook_read_all_capability`

Filters the capability with which an account reads every handbook, whatever its visibility says. Whoever has it reads every page, every entry page, every learning path and every comment, sees every page, file and handbook in the back end, and can configure, export and import into every handbook, as far as their other WordPress capabilities reach. Everyone else, editors included, reads what a handbook grants them. The question is answered in one place, `AccessController::reads_everything()`; ask there rather than checking the capability yourself.

Parameters:

- `string $capability` The capability. Default `'manage_options'`, so administrators.

Return a string. An empty string means nobody reads everything, administrators included. The handbook grants then apply to every account, to a handbook's settings too: whoever may not read a handbook can no longer open it either.

Example, let editors read every handbook again, as before 0.76.0:

```php
add_filter(
	'living_handbook_read_all_capability',
	function (): string {
		return 'edit_others_posts';
	}
);
```

The filter runs on every access decision; return a fixed value, not a decision per person. If only a single account should read everything, a service account for instance, return a capability of your own such as `'read_all_handbooks'` and grant it to that account and to the Administrator role, because whoever lacks it reads only what the handbooks grant from then on. Pages without a handbook do not depend on this filter: they are read by whoever has `edit_others_posts` and by whoever reads every handbook.

### `living_handbook_sync_allowed_hosts`

Filters the hosts a Markdown source URL may point at. The GitHub sync fetches a URL that an editor typed in, so the host is restricted to an allowlist; without it, someone with edit rights could aim the server at an internal address (server-side request forgery).

Parameters:

- `string[] $hosts` Allowed host names. Defaults to `array( 'raw.githubusercontent.com' )`.

Return an array of host names. Example, also allow a self-hosted Git service:

```php
add_filter(
	'living_handbook_sync_allowed_hosts',
	function ( array $hosts ): array {
		$hosts[] = 'git.example.com';
		return $hosts;
	}
);
```

Only add hosts you control or trust. Every host you add is a host your server can be told to fetch from, and it counts as a trusted fetch source from then on: the plugin will pull Markdown from it and store the result as page content. The second safety net stays in place either way, because `wp_safe_remote_get` still refuses internal and private addresses, but a public host under someone else's control is reachable once you list it.

### `living_handbook_nav_label`

Filters the label of the handbook submenu that is injected into a core Navigation block carrying the `has-handbook-menu` class. It only applies to that one case: when you put the class on a navigation link or on a submenu, the item keeps its own label and this filter is not involved. See [blocks.md](blocks.md).

Parameters:

- `string $label` The menu label. Defaults to the translated "Handbooks".

Return a string. Example:

```php
add_filter(
	'living_handbook_nav_label',
	function ( string $label ): string {
		return 'Knowledge base';
	}
);
```

### `living_handbook_uninstall_remove_content`

Filters whether deleting the plugin also removes all handbook content. By default the uninstall keeps your content and only removes the plugin's own options and caches; the same choice is offered as a checkbox on the settings page. This filter is OR-combined with that checkbox, so returning `true` forces the full removal even when the option is off: the handbook pages, the handbooks and their metadata, the four seeded classifying taxonomies, the overview page created on activation, and any templates you edited in the Site Editor. Files in the media library stay in every case, the ones uploaded to handbook pages included.

Parameters:

- `bool $remove` Whether to remove all content. Defaults to `false`.

Return a boolean. Because it runs during uninstall, put it in a must-use plugin (`wp-content/mu-plugins/`) so it is loaded when the plugin is deleted. Example, always wipe content on uninstall:

```php
add_filter( 'living_handbook_uninstall_remove_content', '__return_true' );
```

### `living_handbook_zip_max_bytes`

Filters the maximum uncompressed total of a ZIP import, in bytes (default 100 MB). This is a safety limit against memory exhaustion, not a size the plugin can guarantee: the real ceiling for a large import is the server's PHP configuration (`upload_max_filesize`, `post_max_size`, `memory_limit`, and the execution time limit), which this filter does not change. Raise it only if the server has the memory to read that much at once, and remember that the uploaded ZIP file itself is still bounded by `upload_max_filesize` and `post_max_size`.

Parameters:

- `int $bytes` The default limit in bytes.

Return an integer. Example, raise the uncompressed limit to 250 MB:

```php
add_filter(
	'living_handbook_zip_max_bytes',
	function ( int $bytes ): int {
		return 250 * MB_IN_BYTES;
	}
);
```

### `living_handbook_bundle_max_bytes`

Filters how many bytes a handbook bundle (**Handbook → Import**, tab **Bundle**) may unpack to (default 1 GB). A bundle has its own limits, not the ZIP import's: it carries the PDFs and videos its pages link to, and the export sets no limit. Like `living_handbook_zip_max_bytes`, this guards against an archive that is small on upload and huge on reading; it is not a promise about what the server can carry. Each file of the bundle is read on its own, so the memory it needs is set by its largest file, not by this total, and that file is held to `living_handbook_bundle_max_file_bytes`. The uploaded file itself stays bounded by `upload_max_filesize` and `post_max_size`.

Parameters:

- `int $bytes` The default limit in bytes.

Return an integer. Example, raise the limit to 4 GB:

```php
add_filter(
	'living_handbook_bundle_max_bytes',
	function ( int $bytes ): int {
		return 4 * GB_IN_BYTES;
	}
);
```

### `living_handbook_bundle_max_entries`

Filters how many entries a handbook bundle may have (default 20000). A bundle is the manifest plus one entry per media file its pages use.

Parameters:

- `int $entries` The default limit.

Return an integer.

### `living_handbook_bundle_max_file_bytes`

Filters how large a single file of a handbook bundle may be, unpacked, for the import to read it (default: the smaller of 128 MB and a quarter of the PHP memory still free; without a `memory_limit` the 128 MB apply). The import reads each file into memory whole, and a single large video would otherwise stop the import half-way at `memory_limit`. A larger file is not read, and the import's report names it. Raise it only together with `memory_limit`.

Parameters:

- `int $bytes` The default limit in bytes.

Return an integer.

### `living_handbook_app_handbook_url`

Filters where the **App handbook** tab loads from. The default is an empty string, which means "use the copy bundled with the plugin". Return a GitHub tree URL to load from a repository instead: a fork with its own documentation points the tab at its repository this way, without editing the plugin, and any install that would rather pull the latest state from GitHub than the bundled copy can too.

Parameters:

- `string $default` The default, an empty string (use the bundled copy).
- `string $locale` The current admin locale.

Return a `github.com/.../tree/<branch>/<path>` URL, or `''` to keep the bundled copy. Example, pull from your own repository instead of the bundle:

```php
add_filter(
	'living_handbook_app_handbook_url',
	function ( string $default, string $locale ): string {
		return 0 === strpos( $locale, 'fr' )
			? 'https://github.com/me/my-docs/tree/main/handbook/fr'
			: 'https://github.com/me/my-docs/tree/main/handbook/en';
	},
	10,
	2
);
```

### `living_handbook_post_type_slug`

Filters the URL base of a handbook page. The default is `handbook`, so a page lives at `/handbook/<slug>`. It is English and fixed by default, so permalinks stay stable and do not collide. Set to `handbooks`, it makes activation create the overview page at `handbook-overview` instead of `handbooks`, so the two do not get in each other's way. Change it only with care: on a live site a new base rewrites every page URL, so flush the permalinks afterwards (Settings, Permalinks) and redirect the old links, or existing bookmarks and inbound links break.

Parameters:

- `string $slug` The rewrite base. Default `'handbook'`.

```php
add_filter(
	'living_handbook_post_type_slug',
	function (): string {
		return 'handbuch';
	}
);
```

### `living_handbook_taxonomy_slug`

Filters the URL base of a handbook grouping term (`living_handbook_set`), at `/handbook-set/<slug>` by default. Same reason and same caveat as `living_handbook_post_type_slug`.

Parameters:

- `string $slug` The rewrite base. Default `'handbook-set'`.

```php
add_filter(
	'living_handbook_taxonomy_slug',
	function (): string {
		return 'handbuecher';
	}
);
```

### `living_handbook_access_denied_title`

Filters the title of the page a signed-in visitor lands on when they open a handbook they may not read. The built-in message is used unless the settings name a page of your own; this filter changes the built-in one without needing a page.

Parameters:

- `string $title` The built-in title.

Return a string.

### `living_handbook_access_denied_message`

The same for the body of that page. Use it to say who grants access on your site, which the plugin cannot know.

Parameters:

- `string $message` The built-in message, already escaped for output.
- `WP_User $user` The signed-in user who was refused.

Return a string. Anything you return is printed as it is, so escape it yourself.

### `living_handbook_anonymous_feedback_limit`

Filters how many anonymous votes one page accepts per hour (default 200). Anonymous feedback is deliberately not tied to a person, so it cannot be deduplicated; the ceiling exists so an unattended script cannot fill the counter, and it answers with HTTP 429 once reached. It is not a one-vote-per-person rule and cannot be made into one. Return `0` to switch the ceiling off.

Parameters:

- `int $limit` The default ceiling.
- `int $post_id` The page being voted on.

Return an integer. Example, a stricter ceiling on a busy public handbook:

```php
add_filter(
	'living_handbook_anonymous_feedback_limit',
	function ( int $limit, int $post_id ): int {
		return 50;
	},
	10,
	2
);
```

### `living_handbook_archive_allowed_hosts`

Filters the hosts the repository archive may be downloaded from. A GitHub folder import above about twenty files fetches the repository once as a zipball instead of one request per file, and GitHub answers that with a redirect to `codeload.github.com`. This list is deliberately separate from `living_handbook_sync_allowed_hosts`: it applies to the archive path only, so widening it does not widen the general source check. Both are part of the SSRF protection; add a host only if you host your own Git service and know what you are adding.

Parameters:

- `string[] $hosts` The allowed hosts.

Return an array of host names.

### `living_handbook_archive_max_bytes`

Filters the maximum size of that downloaded archive, in bytes. The same reasoning as `living_handbook_zip_max_bytes`: a guard against memory exhaustion, not a promise about what the server can carry.

Parameters:

- `int $bytes` The default limit in bytes.

Return an integer.

### `living_handbook_import_time_budget`

Filters how long one import batch may run, in seconds, before it pauses and continues in the next request. The default is 60 percent of `max_execution_time`, which leaves room for the response itself. Lower it on a host that cuts requests short, raise it on a machine you control. A large import is not lost when a batch ends: it resumes at the stored offset.

Parameters:

- `float $budget` The default budget in seconds.

Return a float.

### `living_handbook_export_user_identifier`

Filters how a reviewer is named in an export bundle. The default is the user's login, which is less personal than the e-mail address in a file that leaves the site. The importer reads either, so a bundle naming e-mail addresses resolves too. The trade-off, stated rather than hidden: matching by login fails where the same person has a different login on the target site; returning the e-mail address here matches by address instead.

Parameters:

- `string $identifier` The default, the user's login.
- `int $user_id` The reviewer.

Return a string.

### `living_handbook_heading_anchors`

Filters whether the h2, h3 and h4 of a handbook page get an id built from the heading text and a small link to that section. Default true.

Switching it off leaves the headings exactly as the editor wrote them, which also means links into a section stop working: the table of contents then falls back to ids made in the browser from the heading's position, which are not addresses to pass on. An id set by hand in the editor always wins over the generated one, so a single collision is better solved there than with this filter.

Parameters:

- `bool $enabled` Whether to add ids and anchor links.

Return a bool.

### `living_handbook_enabled_taxonomies`

Filters which of the four classifying taxonomies this site uses: page type, topic, responsibility, audience. The default is whatever the checkboxes under **Handbook → Settings → Classification** say, and all four when nothing has been saved.

A taxonomy that is not in the list disappears from the column and the filter in the page list, the facet on a handbook's entry page, the badge on a page and on a card, the "Responsible role" line in the page footer (for the responsibility taxonomy), the field in the editor sidebar, and the line an import reads from a transport block. It is still registered, and nothing is deleted: the terms stay, the pages keep them, and putting it back brings every assignment back as it was.

The handbook grouping (`living_handbook_set`) is deliberately not among them and cannot be switched off. Access hangs on it, and a page that belongs to no handbook is invisible on the front end.

Parameters:

- `array<int, string> $enabled` Taxonomy names that are in use.

Return an array of taxonomy names; anything not one of the four is ignored.

### `living_handbook_training_enabled`

Filters whether the learning paths module is active. The default is the checkbox under **Handbook → Settings → Learning paths**, which is off.

Switching the module off hides the post type, its menu entry and its pages, and deletes nothing: the paths, their texts and their lesson lists stay, and switching it back on brings them back unchanged. Note what it does not touch: the access rules keep guarding learning paths either way, because a site that switches the module off still has its paths in the database.

Parameters:

- `bool $enabled` Whether the module is switched on.

Return a boolean.

```php
add_filter( 'living_handbook_training_enabled', '__return_true' );
```

### `living_handbook_training_slug`

Filters the URL base of a learning path, at `/learning-path/<slug>` by default. Same reason and same caveat as `living_handbook_post_type_slug`.

Parameters:

- `string $slug` The rewrite base. Default `'learning-path'`.

```php
add_filter(
	'living_handbook_training_slug',
	function (): string {
		return 'lernpfad';
	}
);
```

### `living_handbook_static_export_time_budget`

Filters how many seconds one pass of a static website export may spend rendering, before it saves its place and lets the browser ask for the next one. The default is 15 seconds, capped at 60 percent of `max_execution_time` where there is one. Lower it on a host that cuts requests short; raising it above what the host allows only turns a paused export into a failed one.

Parameters:

- `float $budget` The default budget in seconds.

Return a float.

### `living_handbook_static_export_page`

Filters the complete HTML document of one page in a static website export, after the links and images in it have been pointed at the files inside the ZIP. This is where a site adds its own header, a confidentiality note, a print stylesheet or an analytics-free footer to an export without touching the plugin.

The document is written to the archive exactly as returned, so whatever is added here is not escaped, sanitised or checked afterwards.

Parameters:

- `string $html` The complete document.
- `WP_Post $post` The page it was built from.
- `string $path` Its path inside the export, for example `upkeep/review-pages.html`.

Return a string.

### `living_handbook_static_export_themes`

Filters the looks offered on the export screen for a static website. Each entry is keyed by a slug and carries a `label` and a block of `css` that is appended after the export's own stylesheet, so a site can add its own look, rename the built-in ones, or drop the ones it does not want.

Setting the `--lh-user-*` custom properties is enough to recolour everything the plugin renders: the badges, the cards, the freshness colours and the metadata footer all read them through a fallback chain. A theme that restyles individual components instead will need revisiting whenever those components change.

The `site` entry cannot be removed. It is what an unknown or missing choice falls back to, and a screen with no valid option would be worse than an unwanted one.

Parameters:

- `array<string, array{label: string, css: string}> $themes` The available looks.

Return an array of the same shape; an entry without a label is dropped.

### `living_handbook_search_log_retention_days`

Filters how many days the count of failed searches is kept (default 90). The plugin counts each search that found no page per term, handbook, calendar week and source, and a daily cron run deletes every week whose first day is older than this. The value is held between 7 and 365, so a search is never kept longer than the number of days returned. What is counted and why is in [ai-access.md](ai-access.md).

Parameters:

- `int $days` Days to keep. Defaults to `90`.

Return an integer. Example, keep the counts for 30 days:

```php
add_filter(
	'living_handbook_search_log_retention_days',
	function (): int {
		return 30;
	}
);
```

### `living_handbook_protected_files_handoff`

Filters how the web server takes over sending a protected file. By default PHP reads the file itself, in blocks. With one of these values the plugin sends only the headers and leaves the content to the server: `x-accel-redirect` (nginx, with the internal location from [protected-files.md](protected-files.md)), `x-sendfile` (Apache with `mod_xsendfile`) or `x-litespeed-location` (LiteSpeed, untested). Switch it on only when the server is set up for it: a header it does not understand gives an empty file.

Parameters:

- `string $way` The way, or `''` for PHP. Default `''`.

Return a string. Example for nginx:

```php
add_filter(
	'living_handbook_protected_files_handoff',
	function (): string {
		return 'x-accel-redirect';
	}
);
```

### `living_handbook_protected_files_internal_path`

Filters the internal nginx location that holds the protected folder for `X-Accel-Redirect`. It has to match the `location` block with `internal;` that the **Access** tab shows.

Parameters:

- `string $path` The location, with a leading and a trailing slash. Default `'/lh-protected-internal/'`, on a site of a network other than the main site `'/lh-protected-internal-<site ID>/'`, so the sites of one `server` block do not share a location.

Return a string.

## Actions

_None. A hook is a commitment whose signature cannot be changed later without breaking whoever uses it, so one is added when something actually needs it, not from a list. Three candidates, after an import, on the metadata and on the freshness evaluation, are kept as a note in the project's own workspace, with signature and purpose._

## Transport-Metadaten
* Seitentyp: Tool overview
* Zielgruppe: Tech
* Reihenfolge: 8
* Letzte Aktualisierung: 2026-11-10
