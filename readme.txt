=== Living Handbook ===
Contributors: rfluethi
Tags: handbook, documentation, knowledge base, internal, maintenance
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.84.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An internal team handbook for WordPress: structured page types, clear ownership, and freshness tracking so docs don't rot.

== Description ==

Living Handbook turns WordPress into an internal team handbook that is built to stay current. Unlike customer-facing knowledge base plugins, it focuses on the thing that makes internal documentation fail over time: maintenance.

Core features:

* A dedicated handbook content type with structured page types (Diataxis plus FAQ).
* Ownership per page: assign a responsible role to every page, and a reviewer as a WordPress user.
* Freshness tracking: per-page review dates and intervals, an overdue dashboard, and escalation for pages whose review is overdue. Whoever may edit a page confirms its review with one click in the page footer.
* Start patterns: a new handbook page is offered the outline of its page type (guide, process, tool, role, concept, FAQ, area overview), headings and folded sections with placeholders, nothing that would publish by accident.
* Access per handbook: public, all members, or restricted to specific roles and/or people, on the site and in wp-admin. Administrators read every handbook; editors read what a handbook grants them, so a handbook can be kept to administrators.
* Several handbooks side by side, each with its own access group, its own entry page, and its own navigation.
* An entry page per handbook with full-text search, taxonomy filters that apply without a reload, area tiles and recently updated pages.
* A single-page layout with per-handbook navigation, badges, an on-this-page table of contents, feedback and a metadata footer, all as blocks.
* Per-handbook navigation built from the page hierarchy: a self-contained, collapsible page tree with a Menu or Accordion display, styled by the plugin. No other plugin is required.
* A handbook menu block that lists the handbooks a visitor may read; it can also be injected into the theme's own navigation.
* Markdown import: paste a document, upload a ZIP, or point at a GitHub file or folder; a folder is read with its subfolders and the folder structure becomes the page hierarchy. A MkDocs project (mkdocs.yml) keeps its page structure, titles and order. Transport metadata and README are applied, internal .md links and their titles are resolved, and Mermaid and collapsible details are converted to blocks. Re-importing the same source refreshes the pages instead of duplicating them.
* GitHub sync: a page can be sourced from a Markdown URL. It is pulled on save, on demand and on a configurable schedule; its editor is locked, the page overview shows the source, and a block marks the public page.
* Learning paths (optional, off by default): put existing handbook pages in an order for onboarding or required reading, with a numbered lesson list, a Next button and a mark for what has been read. Progress is kept in the reader's browser only; nothing personal is stored on the server.
* A version for every handbook, such as 2.1.14: an edition set by hand or taken from the GitHub tag, and a count of the days its published content changed. Readers see it, without a date; the exports carry it.
* Three exports: a bundle that moves a handbook, with its learning paths, to another site running the plugin; a static website (a ZIP of plain HTML with the pages, their images, a page list, a search and a look you pick) for readers who have no access to your site at all; and Markdown files with a mkdocs.yml that the Markdown import reads back. All three work on a single area too.
* The plugin brings a handbook of its own: the documentation of the app, written as a Living Handbook and shipped inside the plugin. One click on the import screen loads it into the site, in English or German, always matching the installed version; the living_handbook_app_handbook_url filter points it at your own GitHub repository instead.
* Access for AI tools (WordPress 6.9 and later): seven read-only abilities let an AI tool such as Claude, connected through the MCP Adapter plugin, list the handbooks, read their structure, search and read pages, always with the page address and its review status, and only what the signed-in account may read. Editors also get the pages due for review, the pages readers found unhelpful and the searches that found nothing.
* Fully translatable (English source), with a German and a Swiss German translation included.
* No external WordPress plugin is required; a block theme is. The import and sync require three Composer libraries (league/commonmark, symfony/yaml, enshrined/svg-sanitize), shipped in vendor/ together with their own dependencies. Mermaid diagrams are rendered by mermaid.js, bundled in assets/js/. All bundled code is under GPL-compatible licenses; see the FAQ for the third-party disclosure.

== Installation ==

1. Upload the plugin to `wp-content/plugins/living-handbook`.
2. Activate it through the Plugins screen in WordPress.
3. Activation creates a page called "Handbook" at /handbooks/ holding the overview block, and a notice points you to the next step. Deactivate and reactivate once, or visit Settings then Permalinks, if the handbook URLs do not work yet.
4. Create a handbook under Handbook, Handbooks, set who may read it, and assign your pages to it. A page without a handbook stays invisible on the front end.
5. On a multisite network, activate Living Handbook on each site that needs a handbook. Every site keeps its own handbooks, settings and protected files. Network-wide activation is not supported.

== Frequently Asked Questions ==

= Do I need another plugin? =

No. The plugin works on its own; it only expects a block theme.

= Does it work on multisite? =

Yes, per site. Activate it on each site that needs a handbook; network-wide activation is not supported, because the setup (the starter terms, the overview page, the rewrite rules, the protected folder) belongs to one site. Every site keeps its own handbooks, settings and protected files. On a network, "All members" means people with an account on that site: an account on another site of the network is not enough, and super admins read every handbook. Deleting the plugin in the network admin cleans every site that ran it, each by its own uninstall setting. On a network with subdirectories, the address of a protected file of a site other than the main site answers with a redirect to that site first; on nginx each site needs its own block.

= Are images in an internal handbook protected too? =

Yes. An image or file attached to a page of a handbook that is not public lives in a protected folder, wp-content/uploads/living-handbook-protected, and the plugin hands it out only to someone who may read the page; knowing the address is not enough. On Apache and LiteSpeed the plugin writes the server rule itself; on nginx you add a block it shows you under Handbook, Settings, Access, where a self-test also tells you whether the protection works. Files of public handbooks stay where they are. Deactivating the plugin keeps protected files locked; deleting it with "remove everything" moves them back first.

= Why are my handbook pages not visible? =

Almost always one of two reasons. Either the page is not assigned to a handbook: access is granted per handbook, so a page that belongs to none belongs to nobody, and the page list warns you about it. Or the handbook itself is not visible to you: a new handbook defaults to "All members (logged in)", so logged out you see nothing.

= Does the plugin connect to any external services? =

Yes, two, and both are described under External services below: GitHub, when you import from it or sync a page with it, and Gravatar, through WordPress's own avatars in the page footer.

= What third-party libraries does the plugin bundle? =

The diagram feature bundles mermaid.js version 11.16.0 (assets/js/mermaid.min.js), an open-source diagramming library by the Mermaid project, released under the MIT license, whose full text ships as assets/js/mermaid.LICENSE.txt. Homepage: https://mermaid.js.org. Source: https://github.com/mermaid-js/mermaid. It runs in the browser to draw Mermaid diagrams and makes no network calls. The bundle contains mermaid's own dependencies under their licenses: most are MIT, the d3 modules are ISC or BSD-3-Clause, the parser library chevrotain is Apache-2.0, DOMPurify is dual-licensed under MPL-2.0 or Apache-2.0, and one small geometry module, robust-predicates, is released under the Unlicense.

The import and sync also require three PHP libraries, shipped in vendor/ with their own dependencies: league/commonmark (BSD-3-Clause license), symfony/yaml (MIT license), and enshrined/svg-sanitize (GPL-2.0-or-later license), which cleans imported SVG images before they are stored. Their dependencies are BSD-3-Clause (league/config, and nette/schema and nette/utils, which are also offered under GPL-2.0 or GPL-3.0) and MIT.

All of these licenses are compatible with the plugin's GPL-2.0-or-later. Apache-2.0 is compatible with GPL version 3, which the "or later" in the plugin's license allows.

= Who can see a handbook? =

Access is set per handbook: public (no login), all logged-in members of the site, or restricted to specific roles and/or people. It is enforced on the entry page and on single pages, in the search, the filters, the menu and the REST API. Two exceptions apply. Administrators read every handbook in full, restricted ones included; Editors read what a handbook grants them like everybody else, so a handbook can be kept to administrators, and in wp-admin other people's pages of such a handbook, its files and its settings stay closed to them. And anyone who may edit a page under the WordPress rules may also open it in the block editor, preview it and read it on the site, even when its handbook otherwise excludes them; for Authors that means their own pages, for Contributors their own drafts. Other people's pages, lists, search and navigation still follow the handbook's rules.

= What happens when I uninstall the plugin? =

By default your content is kept and only the plugin's own settings and caches are removed. On the settings page you can opt in to remove everything the plugin created, including any templates you edited in the Site Editor. Even then, files in the media library stay, including the ones uploaded to handbook pages; protected files move back to the normal uploads folder first. Delete them in the media library if you no longer want them.

= What does the plugin store about visitors? =

Very little. The "Was this helpful?" feedback records which logged-in users voted on a page (their user IDs) so it can count one vote per user. By default it accepts no vote from logged-out visitors. If you switch on Public feedback under Handbook, Settings, Feedback, logged-out visitors can vote on pages of public handbooks; such a vote stores no cookie, no IP address and no identifier, it only raises the page's counter. To keep a script from filling that counter, anonymous votes are counted per page and hour in a transient (living_handbook_fb_ followed by the page ID and the hour) that expires after two hours, and a page accepts 200 of them per hour by default. The counts and the voter list are stored as post meta in your own database and are removed with the content option when you delete the plugin.

When a search finds no page, the search term is counted, so editors see what readers miss: the term in lower case, the handbook, the calendar week and whether the search came from the site or from the search ability, nothing about the person (no user ID, no IP address, no time of day, no cookie). Terms shorter than three or longer than 100 characters are not stored. The counts sit in the plugin's own table, are deleted after 90 days and whenever the plugin is deleted, and can be switched off under Handbook, Settings, Feedback.

Learning paths remember which lessons someone has read in that person's browser (localStorage), never on the server. The page footer shows avatars, which WordPress may load from Gravatar; see External services.

== External services ==

The plugin connects to two external services. Neither is contacted unless the feature that needs it is used.

= GitHub =

Used by the Markdown import from GitHub, by pages whose source is set to "Synced from GitHub", and by the App handbook tab only if a developer has pointed it at a repository with the living_handbook_app_handbook_url filter (by default the app handbook is read from the plugin folder and nothing is fetched).

* raw.githubusercontent.com: the Markdown file of a page and the images it references are downloaded when you import it, when you save a synced page, when you press Sync now, and on the background schedule you choose under Handbook, Settings (weekly by default, or off).
* api.github.com: when you import a folder, the repository's file list is read in one request, and for a folder of more than about twenty files the address of the repository archive is requested. For a handbook whose edition you set to come from the GitHub tag, the repository's tags are read once at the end of each background sync pass and when you switch it on.
* codeload.github.com: that archive is then downloaded once, instead of one request per file.

What is sent: the repository owner, name, branch and file paths contained in the URLs you enter, and a User-Agent header naming the plugin. No content of your site, no user data and no access token is sent; only public repositories can be read. GitHub's terms of service: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service. GitHub's privacy statement: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement.

= Gravatar =

The page footer of a handbook page (the Handbook page meta block) shows the people who created, last updated and last reviewed the page, each with an avatar. The avatar comes from WordPress's own get_avatar(), which by default loads the image from Gravatar (secure.gravatar.com), a service by Automattic. Each reader's browser then requests the image, and the request carries a hash of that person's e-mail address. It happens every time such a page is viewed. To avoid it, untick Show Avatars under Settings, Discussion, which switches avatars off for the whole site, or switch off "Show people (avatar and name)" in the settings of the Handbook page meta block. Gravatar's terms of service: https://wordpress.com/tos/. Automattic's privacy policy: https://automattic.com/privacy/.

== Screenshots ==

1. The handbook overview: a card for each handbook a visitor may read.
2. A handbook entry page with search, facet filters, area tiles and recently updated pages.
3. A single handbook page: navigation, on-this-page, badges and the metadata footer.
4. The maintenance dashboard listing pages whose review is overdue.
5. The Markdown and GitHub import screen.

== Changelog ==

= 0.84.0 =
* New: the dashboard shows editors what readers searched for and did not find: the terms searched at least three times in the last 30 days, per handbook, without dates.
* New: the editor warns when a page shows a protected image or file from a handbook fewer people may read, because those readers see it missing. Settings, Access checks the recently changed public pages on demand.
* Fixed: the buttons "Test the protection" and "Move now" under Settings, Access answered with an error page instead of doing their work.
* Fixed: a search result ran a heading into the paragraph after it ("StepsOpen the page").
* Improved: the German translation and the German docs follow the glossary of WordPress more closely (Footer, Button, slug as Titelform, übergeordnete Seite, Template).
* Developers: the Markdown import page is split into the screen, its REST routes, the ZIP reader and the media sideload; PHPStan runs at level 7.

= 0.83.0 =
* Changed: every type, taxonomy and field of the plugin now carries the prefix living_handbook_ (for example the post type handbook is now living_handbook_page). The update moves content, templates, menus and settings over by itself, and old links keep working through a redirect. Check custom CSS, code and REST clients that name the old names; see the changelog for the list.
* New: the YAML front matter at the top of a Markdown file (MkDocs, Docusaurus, Hugo, Obsidian) fills the fields of the page. The data sheet at the end wins where both say something.
* New: on WordPress 7.0 and newer, a breadcrumb trail above every handbook page, with the overview and the handbook in it.
* New: a switch to list public handbooks in the XML sitemap, off by default.
* New: learning paths have sections and show a reading time per lesson and per path. People who are signed in keep their progress with their account, on every device; it is part of the privacy export and eraser.
* New: Site Health checks the scheduled sync, the protected files and the Markdown libraries.
* New: the editor warns when a page's parent lies in a handbook fewer people may read, because the parent's address is part of the page's.
* Changed: a lesson counts as read once its end is reached, not when it is opened.
* Improved: the setup notice ticks off what is done and goes by itself.
* Fixed: three kinds of core blocks showed a visitor the names of handbooks or pages they may not read: Breadcrumbs (the page above a public page, the handbook above a public handbook), and Categories, Tag Cloud and Terms Query pointed at the handbooks. They now leave out what the visitor may not view.
* Fixed: a Markdown file that is not UTF-8, as older Windows editors save it, ended a ZIP import with an error and stopped the scheduled GitHub sync at that page. Such a file is now read as Windows-1252.
* New: links to the previous and the next page below every handbook page, in the order of the navigation, as a block of their own.
* New: on a lesson of a learning path, the way to the next lesson also stands below the text.
* New: the data sheet at the end of a Markdown file can be written with English labels ("Page type", "Review interval", heading "Transport metadata"). The German labels keep working.
* New: a handbook page prints as the page itself, without navigation, search and feedback, and with its closed sections opened.
* Improved: the filters above the page list have names for screen readers, the title column keeps its width, and the author and comments columns are hidden until asked for.
* Improved: WordPress names handbook pages and learning paths in its own messages ("Handbook page published.").
* Developers: every filter says since which version it exists.

= 0.82.0 =
* New: multisite networks are supported per site. Each site that runs the plugin keeps its own handbooks, settings, failed searches and protected files. Deleting the plugin cleans every site of the network that ran it, each by its own uninstall setting, and a deleted site takes its table of failed searches along.
* Changed: on a network, "All members" means people with an account on the site. An account on another site of the network no longer opens a handbook; super admins still read every handbook.
* New: on a network with subdirectories, the rule of the protected folder sends the browser to the site's own index.php, because the folder lies outside the site's path. On nginx each site has its own internal location for the X-Accel-Redirect hand-off.
* Fixed: Plugin Check found the direct-access guard of src/Plugin.php below its first 50 lines.

= 0.81.0 =
* New: every handbook carries a version, such as 2.1.14: an edition you set on the handbook, or that comes from the highest version tag of its GitHub repository, and a count that goes up by one on every day its published content changes. Readers see it on the entry page and below every page, without a date; the website export, the Markdown export, the bundle and the list-handbooks ability carry it. It is the version of the content, not of the plugin.

= 0.80.0 =
* New: export a handbook or an area as Markdown, under Handbook, Export. The ZIP holds one file per page in folders that follow the structure, the images, a mkdocs.yml with the navigation and the metadata of each page in its transport block, and the Markdown import reads it back. Blocks of the plugin without a Markdown form, learning paths and pages with a password are left out and named in EXPORT.txt.

= 0.79.0 =
* New: files of handbooks that are not public are protected. They live in their own folder and reach only those who may read the page, also when someone knows the address. Files move with their page and with the handbook's visibility, in the background, and the addresses in the pages follow. A self-test under Settings, Access shows whether the server rule works; nginx needs a block the tab shows. WP-CLI: wp living-handbook protect-files.
* New: signed-in people see the plugin version below the entry page; the website export names it in every page, and the bundle import report names the version the bundle was made with.
* Changed: a bundle import attaches each imported file to the first page that shows it.

= 0.78.0 =
* New: "Reviewed, still current" in the page footer. Whoever may edit the page sets the review date to today and themselves as reviewer with one click, without saving the page. Not on pages synced from GitHub, whose review date comes from the file, and not in the website export.
* New: seven start patterns, one per page type. A new handbook page offers them; they bring the outline only and do not set the page type.

= 0.77.0 =
* New: access for AI tools. On WordPress 6.9 and later, seven read-only abilities (list handbooks, structure, search, read a page, pages due for review, unhelpful pages, failed searches) work with the MCP Adapter plugin. Each answer follows the access rules of the signed-in account, leaves out pages excluded from AI use and pages with a password, and names the page address and its review status. The app handbook explains how to connect a tool.
* New: searches that find nothing are counted per term, handbook and week, without anything about the person, and deleted after 90 days. On by default, switchable under Settings, Feedback.
* Updated: league/commonmark 2.10.7.

= 0.76.0 =
* Security: comments can only be written by people who may read the page; previous/next links, attachment pages, cards and search snippets respect access rules and passwords.
* Security: imports store only real images (and, in bundles, ordinary media files); an imported page cannot be placed under a page you may not edit.
* Security: the bundled YAML library is updated past a published vulnerability that let a crafted mkdocs.yml stall an import.
* New: a bundle carries the handbook's learning paths, pointing at the imported pages.
* New: WordPress's privacy tools export and erase the plugin's personal data, with a suggested privacy policy text.
* Changed: whoever may edit a page gets it in the block editor and the preview, even in a handbook they may not read. Only administrators read every handbook; editors read what a handbook grants them, on the site and in wp-admin.
* Changed: loading the app handbook again lists pages that are no longer shipped and leaves pages loaded without the source connection alone. A new installation's overview page lives at /handbooks/.
* Fixed: a scheduled sync keeps the page order and excerpts the file does not set; links to sections of other pages work; MkDocs imports keep their metadata.
* Fixed: "delete everything" removes trashed pages, customised templates and every setting; the media library stays. Updates migrate without an admin visit.
* Fixed: a bundle keeps the password of a protected page; saving a page no longer makes user 1 its reviewer (check pages that name user 1).
* Security: a cached comment list is kept per read rule; setting GitHub as a source needs the right to upload files over REST too; a transport block cannot hang a page under one you may not edit.
* Fixed: the website export keeps content of edited templates; the entry page's search field has its border again; the plugin's blocks can be selected in the editor.
* Faster: the navigation of a large handbook needs a fraction of the memory, and lists, learning paths and the overview need fewer queries.
* Fixed: dates turn at midnight in the site's time zone, plural forms, anchors on WordPress 6.8, and many smaller things listed in the changelog.

= 0.75.1 =
* Security: the bundled libraries for SVG cleaning, Markdown and YAML are updated past published vulnerabilities.
* Security: the website export copies only media from the uploads folder; a crafted link could pull a file from outside it into the ZIP.
* Fixed: a hand-written filter URL could put a handbook page on the "critical error" screen.
* Fixed: learning paths work right after switching them on or updating, without saving the permalinks; their blocks are known to the Site Editor; their images and comments follow the access rules of the handbook.
* Fixed: search, filters and feedback no longer fail for visitors on sites with a page cache.

= 0.75.0 =
* New: learning paths. Put existing handbook pages in an order, and people read them one after another with a Next button, a numbered list and a mark for what they have already read. For onboarding, or for a piece of required reading. Off by default, switched on under Settings, Learning paths.
* The pages stay ordinary handbook pages: a path only says which of them to read in which order, so nothing is copied and nothing has to be maintained twice.
* The build now refuses to produce a release when the translation tools are missing, instead of quietly shipping new text in English on a German site.
* This first stage stores no progress on the server. How far somebody has read is remembered in their browser and nowhere else, so nothing personal is stored, and it is gone when they clear their browser data or change device.

= 0.74.2 =
* Fixed: the website export showed your site's header, footer and menu, a second page tree beside the one from the template, and a white page in the plugin's own font instead of your theme's colours and type. 0.74.0 promised the theme and painted over it.

= 0.74.1 =
* The export screen goes back to how it started once the file has been downloaded, instead of leaving a button that can only answer with an error.

= 0.74.0 =
* The website export now looks like your site: it takes your theme's colours, fonts and spacing along, and it renders the pages through the same block template the site uses, so blocks you moved in the Site Editor sit where you put them in the export too.

= 0.73.0 =
* The website export gained three things: a look you choose when exporting (like this site, plain, dark, or paper for printing), Mermaid diagrams that are actually drawn, and images and diagrams that enlarge on a click, as they do on the site.

= 0.72.1 =
* Fixed: the download button of the website export led to "the link you followed has expired" instead of the file.

= 0.72.0 =
* New: export a handbook as a website. A ZIP of plain HTML files that opens by double-clicking index.html, with the pages, their images, a page list and a search, and no server or internet connection needed. For readers who have no access to your site. It contains what you can read, and it carries no access rules of its own, so pass it on the way you would pass on a printout.

= 0.71.2 =
* Nothing changed in the plugin: this release only makes the build script readable again, which on PHP 8.4 drowned in deprecation warnings from wp-cli itself.

Older versions are listed in [CHANGELOG.md on GitHub](https://github.com/rfluethi/living-handbook/blob/main/CHANGELOG.md).

== Upgrade Notice ==

= 0.84.0 =
Coming from 0.82.0 or earlier, read the notice of 0.83.0 first: it renames and migrates the plugin's types and fields. Makes the buttons of the protected files tab work again.

= 0.83.0 =
Renames all types, taxonomies and fields to living_handbook_ and migrates them on update; back up first, and check custom CSS, code and REST clients that name the old names. Closes a way for core blocks to name handbooks and pages a visitor may not read.

= 0.82.0 =
On a multisite network, a handbook set to All members now closes to people without an account on that site. Add them to the site if they should keep reading. On nginx with subdirectories, replace the block under Settings, Access.

= 0.81.0 =
Adds a version to every handbook. Existing handbooks start at 1.0.

= 0.80.0 =
Adds a Markdown export that the Markdown import reads back.

= 0.79.0 =
Protects the files of internal handbooks. After the update, existing files move into the protected folder in the background. On nginx, add the block shown under Handbook, Settings, Access, and run the self-test there.

= 0.78.0 =
One-click review confirmation in the page footer for whoever may edit the page, and start patterns for new handbook pages.

= 0.77.0 =
Adds read-only access for AI tools through the MCP Adapter (WordPress 6.9 and later) and a count of searches that find nothing, without personal data. Review the new paragraph of the suggested privacy policy.

= 0.76.0 =
Closes an independent review: access on comments, attachments and protected pages, safer imports, privacy tools, learning paths in bundles, and authors can edit their own pages again. Editors now read only the restricted handbooks that name them: check the roles of each one.

= 0.75.1 =
Security and bug fix release, recommended for every site: updated libraries with published vulnerabilities, a website export that cannot carry files from outside the uploads folder, and learning paths that work without saving the permalinks.
