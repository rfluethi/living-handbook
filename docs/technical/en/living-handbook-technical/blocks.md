# Blocks

Living Handbook ships seventeen blocks, grouped under the **Living Handbook** category in the block inserter, each with its own `block.json` under `blocks/`. They are server-rendered: each one builds its markup on page load from the current context. Most only output something in the context they are meant for; placed anywhere else they render nothing at all.

Every one of them also offers an **HTML anchor** and an **Additional CSS class** under the block's **Advanced** panel: the anchor becomes the id of the block's root element and the class is added to it, so you can link straight to a block or style one single instance. See [customization](customization.md#classes).

![Living Handbook Blocks](_attachments/living-handbook-blocks.png)

## The three surfaces

Before the individual blocks, it helps to know the three pages a handbook has. Almost every block belongs to exactly one of them.

| Surface | What it is | URL |
| --- | --- | --- |
| **Overview** | Lists all handbooks a visitor may read. A normal WordPress page holding the overview block; activation creates one for you, and you can move, restyle or replace it. | Whatever you choose; activation creates it at `/handbooks/` |
| **Entry page** | The start page of one handbook: search, filters, areas, recently updated. Created automatically for every handbook. | `/handbook-set/<handbook-slug>/` |
| **Single page** | One handbook page: navigation, content, table of contents, badges, feedback, metadata. | `/handbook/<page-slug>/` |

The entry page and the single page come with block templates that already place the right blocks, so you rarely need to build them by hand. The overview is a normal page: activation creates one called "Handbook" with the "Handbook overview" block already on it, so a fresh install shows something instead of nothing. Its slug is `handbooks`, or `handbook-overview` when `living_handbook_post_type_slug` puts the handbook pages themselves at `handbooks`. Installations from before 0.76.0 keep their overview at `handbook`; there a subpage of the overview cannot be reached, because WordPress reads `/handbook/<slug>/` as a handbook page. The remedy is to change the overview's slug. Because it is an ordinary page, you can move it, restyle it, or build your own instead. There is deliberately no automatic archive at `/handbook/`, because that would be a second, competing overview you cannot style.

## Handbook overview (`living-handbook/overview`)

![](_attachments/handbook-overview-en.png)

Lists every handbook the current visitor may read: name, description and page count, each linking to that handbook's entry page. Handbooks the visitor may not read are left out entirely.

Under each one it lists the first few page titles, which is what tells two handbooks apart: a name and a page count say what a handbook is called and how big it is, not what is in it. A "All pages" link appears exactly when there is more than is shown.

A handbook that belongs to another one is set in below it and says which one ("in Company"), at every level: the overview shows handbooks at any depth, each set in under the handbook it belongs to, the same way the handbook menu nests them. The grouping taxonomy is hierarchical, and this block shows the structure. Three rules go with it, and they are deliberate: **access is not inherited**, every handbook decides for itself who may read it; a child whose parent the visitor may not see moves up to the top level rather than disappearing with it, because the alternative is a readable handbook nobody can reach; and the order inside a level is the name.

**Settings:** *Display* switches between **List** (default) and **Cards**. A list reads better for the handful of handbooks most sites have; cards suit a page where the overview is the main visual element. *Page titles under each handbook* is the length of the preview, 0 to 10, three by default; 0 turns it off.

**Renders on:** any page or template you place it on. Unlike the other blocks it does not need a special context.

## The entry page is three blocks

An entry page has three parts, and each is its own block: the **search bar**, the **result column** (the entry block), and the **filter bar**. The shipped "Handbook entry" template holds all three; in the editor you can see them, move them, and leave one out.

So there are no switches in the entry block for turning the search bar or the filter bar off: whoever does not want a bar leaves its block out. What you place is what renders.

The three find each other through the handbook id on the result column, so the search bar and the filter bar work wherever on the page they sit.

## Handbook entry, results (`living-handbook/entry`)

![](_attachments/handbook-entry-en.png)

The result column of a handbook's start page: the areas of the handbook (its top-level pages, with a subpage count) and the most recently updated pages, or the matching pages while a search or a filter is active.

**Settings:** *Display* switches the cards between **Cards** (default) and **List**.

**Renders on:** a handbook entry page only (the `living_handbook_set` term archive, for example `/handbook-set/general/`). It reads which handbook to show from the URL, so it outputs nothing anywhere else.

## Handbook search (`living-handbook/search-form`)

The search bar of a handbook. It submits to the handbook and narrows the result column, carrying the active facet selections as hidden fields so a search does not silently drop the filters. With JavaScript the column updates as you type; without it, the form submits and the page reloads with the search in the URL.

**Settings:** *Show the label* and its wording, the placeholder, the button text, and where the button sits (outside the field, inside it, or no button at all). Without a button the form still submits with Enter. The label is in the document either way, shown or not: a search field with nothing but a placeholder loses its accessible name as soon as something is typed into it.

Colour, border, typography and spacing are not settings here, they are the block's own supports in the sidebar, the same ones the core blocks use. The one thing the core search block has and this does not is the collapsible variant, left out until someone asks for it.

**Renders on:** a handbook entry page, a single handbook page and a learning path (where it searches the handbook that page or path belongs to).

## Handbook filter bar (`living-handbook/filters`)

The facet filter of a handbook: page type, topic, responsible role and audience. Each facet is headed by the label its taxonomy carries in the settings (Page type, Topics, Responsibility, Audiences), so the filter bar and the settings name a taxonomy the same way. It only offers terms that pages in this handbook actually use, so it is empty until pages carry them.

With JavaScript it filters the result column in place; without it, its submit button reloads the page with the selection in the URL. It drives the result column wherever that sits on the same page.

**Settings:** none of its own. Colour, border, typography and spacing come from the block supports.

**Renders on:** a handbook entry page, a single page and a learning path (there with the facets of the handbook of that page or path). Without a results column on the same page, its submit button sends the selection to the entry page.

## Handbook menu (`living-handbook/menu`)

A compact list of the handbooks the visitor may read, meant for a site header or a navigation area. On narrow screens it collapses behind a toggle button. Like the overview, it only lists handbooks the visitor is allowed to see.

**Renders on:** anywhere. It is the one block designed to sit outside the handbook itself.

### Putting the handbooks into your theme's navigation

Often you do not want a separate block, you want the handbooks inside the theme's own menu, so they ride along in the mobile hamburger. The plugin can inject them into a core **Navigation** block for you.

You mark the target with the CSS class **`has-handbook-menu`**.

**Where to type it:** select the block in the editor. In the right-hand sidebar, open the **Settings** tab (the gear). Scroll to the bottom of that tab, past the block's own fields, and expand the collapsed **Advanced** panel. Enter `has-handbook-menu` in **Additional CSS class(es)**, then save. The panel is easy to miss because it sits below everything else. The class has to match exactly; `has-handbook-menu-alt` and the like are ignored.

There are three places you can put that class, and they behave differently:

1. **On a single navigation link (recommended).** The link turns into a submenu whose children are the handbooks. It keeps its own label and its own destination, so a link labelled "Handbook" pointing at your overview page still works when clicked, and opens the handbook list as a submenu.
2. **On a navigation submenu.** The submenu's children become the handbooks. It keeps its own label and link, so you decide what it is called and where it points. Use this if you already have a submenu in place. It also works for a submenu nested inside another submenu, and for one that is still empty.
3. **On the whole Navigation block.** A submenu labelled "Handbooks" is added as the first item, pointing at the overview page that was created on activation. Change the label with the `living_handbook_nav_label` filter (see [hooks.md](hooks.md)). If that overview page no longer exists or is not published, nothing is injected: a menu entry leading nowhere would be worse than none.

Recommendation: use option 1 or 2. Both keep a parent link that you control and that does not depend on the overview page the plugin created.

**This only works with the block Navigation.** The classic menu editor under Appearance → Menus is not touched, so a CSS class entered there has no effect.

Two more caveats. The injection reproduces the markup of the core Navigation block, so a future WordPress release could change that markup and require an adjustment. And the handbook list is built per visitor, because it depends on who may read what, which is why it cannot simply be a static menu you edit by hand.

## Handbook navigation (`living-handbook/navigation`)

![](_attachments/handbook-navigation-en.png)

The page tree of the current handbook, rendered as a self-contained, collapsible list styled by the plugin. No other plugin is required. The title row is the handbook name: a toggle on its left opens and closes the whole navigation, on desktop and on narrow screens (where it starts collapsed), and the name itself is a link to the handbook's start page, exactly like every other entry in the list is a link to its page. The tree is scoped to the current handbook, so it never lists pages of another one, it is built fresh on every request, and the current page is marked automatically.

**Settings:** *Display* chooses between **Menu** (the whole tree is shown at once, nothing collapses) and **Accordion** (each branch with children collapses; the branch leading to the current page starts open, the rest closed, and a toggle on the left of a branch opens or closes it).

**Renders on:** single handbook pages, handbook entry pages and learning paths. On a learning path it shows the tree of the path's handbook, the one its lessons stand in, and marks no page as current, because the path is none of the pages.

## Handbook badges (`living-handbook/badges`)

![](_attachments/handbook-badges-en.png)

The badge row for a single page: page type, topic and audience.

**Renders on:** single handbook pages and handbook entry pages.

## Table of Contents (`living-handbook/toc`)

![](_attachments/table-of-contents-en.png)

A table of contents for the current page. The block outputs an empty, hidden container; a small script fills it from the headings of the content, up to the configured depth, and highlights the current section while you scroll. Clicking an entry jumps to the heading and moves the keyboard focus there, so keyboard and screen-reader users land at the section rather than back at the top. If the page has no headings within the depth, the container stays hidden.

**Settings:** *Placement* (desktop or mobile) and *Heading depth* (H1 to H6). A single page can override the depth in its "Handbook maintenance" meta box.

The templates place two instances: a sticky desktop one in the side column and a mobile one above the content. CSS shows only the one that fits the screen, so you do not have to choose.

**Renders on:** single handbook pages and handbook entry pages.

## Handbook feedback (`living-handbook/feedback`)

![](_attachments/handbook-feedback-en.png)

The "Was this helpful?" prompt with Yes and No buttons. By default a vote counts once per user and page, and only users allowed to read the page vote, so the buttons show to logged-in visitors only. Turn on **Public feedback** in the settings and the buttons also show to logged-out visitors on public pages; those votes store nothing personal (no cookie, no IP) and so have no per-person limit. The maintenance dashboard reports the totals.

**Renders on:** single handbook pages and handbook entry pages.

## Handbook page meta (`living-handbook/pagemeta`)

![](_attachments/handbook-page-meta-en.png)

The metadata footer of a single page: created, last updated, last reviewed and the responsible role, each with the person (avatar and name) where one is assigned. The role line is left out while the responsibility taxonomy is switched off (`living_handbook_enabled_taxonomies`); the terms stay on the page. The review date carries a freshness badge with one of four states:

| Badge | Meaning |
| --- | --- |
| **Review overdue** | Twice the interval has passed, the escalation state. |
| **Review due** | The interval has passed. |
| **Reviewed** | The last review is within the page's review interval. |
| **Not reviewed** | No review date or no interval yet. Neutral, not a warning. |

**Settings:** *Show people* toggles the avatar and name.

**Renders on:** single handbook pages and handbook entry pages.

## Mermaid diagram (`living-handbook/mermaid`)

![](_attachments/mermaid-en.png)

Renders a diagram written in [Mermaid](https://mermaid.js.org/) syntax, drawn in the browser. The import creates this block automatically from a ```` ```mermaid ```` code fence; you can also insert it by hand and paste the diagram source. A **Diagram title** shows as a caption, and a **Diagram description** becomes the diagram's text alternative for screen readers. Unlike the other blocks it is not context-bound, so it renders wherever you place it, including inside the page content.

## GitHub source note (`living-handbook/git-source-note`)

![](_attachments/github-source-notes-en.png)

A short note marking a page as maintained on GitHub and updated automatically, with a link to the source file on GitHub next to it (the stored raw URL is turned into the matching github.com/blob URL). It only appears on a page whose source is GitHub; on a page maintained in WordPress it renders nothing, so you can place it in the single template once and forget about it.

**Settings:** the note text is editable.

## Handbook quick search (`living-handbook/search`)

A search-as-you-type box for the current handbook, meant for a single page. As you type, it lists the matching pages of the handbook as links in a dropdown, so you jump straight to a page without leaving the current one. The results are scoped to the current handbook and access-checked, so they never surface a page you may not read. It is not the search bar: it jumps to a page rather than narrowing the result column. It renders wherever the page knows its handbook, on single pages, entry pages and learning paths alike.

Under each result stands the sentence the words were found in, with the words marked. That is the page's own text around the hit, not its excerpt: an excerpt is the same text for every search and would not say why this page matched. A page that matched by its title alone shows no sentence, because there is none to show. The pieces travel as text, not as markup, and the browser builds the `<mark>` elements from them, so nothing from a page's content is ever parsed as HTML on the way.

**Settings:** *Show the label* and its wording, and the placeholder. Colour, border, typography and spacing come from the block supports.

**Renders on:** single handbook pages, handbook entry pages and learning paths.

## Learning path lessons (`living-handbook/lessons`)

The numbered lessons of a learning path, with a Start button and, once something has been read, the count and a tick beside what is done. Every link carries the path along as `?living_handbook_path_id=<id>`, which is how the next page knows which path it is being read in.

The list is resolved for the person reading it: a lesson that was deleted, unpublished, moved to another handbook or is not visible to them drops out of the list and out of the count. Two people can therefore see a different number of lessons, and each sees a count of what they actually have.

**Renders on:** a single learning path. Nothing anywhere else.

## Learning path bar (`living-handbook/path-nav`)

On a handbook page that was opened from a learning path: the name of the path, "Lesson 3 of 9", and the way to the previous and the next lesson. It stands in the shipped single-page template twice, above the title and, since 0.83.0, again below the text (`{"position":"bottom"}`), so the way on is where the lesson ends; the two navigation landmarks carry different names. It renders nothing at all unless the URL names a path, that path exists, the reader may view it, and this page is one of its lessons for this reader. A stale or guessed `living_handbook_path_id` therefore produces an ordinary page rather than an error. A draft path is visible to everyone who may edit it: in the preview of a learning path draft the lessons show the bar, while learners do not see drafts.

**Renders on:** single handbook pages opened through a learning path.

## Previous and next page (`living-handbook/page-nav`)

Below the text of a handbook page: the page before it and the page after it in the reading order of the handbook. The reading order is the navigation with every branch open, read from top to bottom: a page is followed by its first child, then by its next sibling, then by the next sibling of the nearest ancestor that has one. Within one parent the pages follow the menu order and then the title, as in the navigation.

`Frontend\PageNav` does not read the neighbours off the whole page tree, which the navigation block on the same page has just built. It asks for the first child, the siblings of the page and, only where a branch ends, the siblings of an ancestor: a few queries for ids below one parent, whatever the size of the handbook. Every one of them passes the access layer, and each neighbour is checked with `AccessController::can_view_post()` before it is linked.

The block renders nothing on a page without a neighbour, on a page in no handbook, and while the page is read as a lesson of a learning path: there the learning path bar says what comes next. Since 0.83.0.

**Renders on:** single handbook pages.

## Learning paths of this handbook (`living-handbook/paths`)

The learning paths of the handbook whose entry page this is, each with the number of lessons it holds for this reader. It stands at the top of the shipped entry template. A learning path has no archive and appears in no navigation, so without this list a path could only be reached by somebody sending its link around. A handbook with no paths renders nothing.

**Renders on:** handbook entry pages.

## Nothing shows up?

Three causes account for almost every "the block is empty" report:

- **The page has no handbook.** Access is deliberately fail-closed: a handbook page that is not assigned to a handbook is invisible on the front end. Assign it in the editor sidebar.
- **The handbook is not visible to you.** A new handbook defaults to "All members (logged in)", so logged out you see nothing. Change it on the handbook itself (Handbook → Handbooks → edit).
- **The block is in the wrong context.** Most blocks only render on a single page or an entry page. See "Renders on" above.

## Where the styles and scripts come from

Every block names its own assets in its `block.json`: `style` and `viewScript` point at the shared front-end handles, `editorScript` at the editor bundle. WordPress then loads the handbook stylesheet and script exactly where a block is rendered, and a page with none of the plugin's blocks loads nothing extra. This matters for blocks placed outside a handbook page, in a header, a footer or another template part: deciding from the current query whether a page "looks like" a handbook view cannot see those, and such a block would come out unstyled and without its script. The two shared handles are registered once, on `init`, with their REST endpoints and translated labels attached to the handle rather than to one call site.

## Styling the blocks

All blocks use CSS custom properties and stable class names, so you can restyle them without touching the plugin. The full reference, the `--lh-*` variables, the class names per block, and what not to remove for accessibility, lives in [customization.md](customization.md).

## Transport-Metadaten
* Seitentyp: Tool overview
* Zielgruppe: Tech
* Reihenfolge: 5
* Letzte Aktualisierung: 2026-10-27
