# Create learning paths

Somebody joins, and you would rather not say "read the handbook". A learning path is the answer to that: an ordered selection of pages that already exist in your handbook, with a Next button from one to the following. "Read the handbook" becomes "work through these nine pages in this order".

<details>
<summary>Concept: why this is not a course system</summary>

A learning path puts an order on top of pages that are maintained anyway. It copies nothing, it invents no second place for content, and a lesson stays an ordinary handbook page: same address, same navigation, same review status, same access rules.

What this module deliberately is not: a learning management system. There are no lesson texts of its own, no exams, no grades, no certificates. Anybody who needs those is better served by one of the large LMS plugins. What an LMS cannot do, on the other hand, is know when a page was last changed and last reviewed. That is exactly where the next stage will start.

</details>

## Switching it on

Learning paths are off out of the box. Tick the box under **Handbook → Settings → Learning paths**. The handbook menu then gains a **Learning paths** entry.

Switching it off hides everything again and deletes nothing. Your paths, their texts and their lesson lists stay, and they are there unchanged as soon as you tick the box again.

## How it works

1. Open **Handbook → Learning paths → New learning path**.
2. Give it a **title** ("Editorial onboarding"), pick the **handbook** it belongs to on the right, **save once and reload the page**. Only then does the path know which handbook to search for lessons in, and only after the reload does the **Lessons** box show the search field.
3. Write a few sentences into the text area: who the path is for, what should stick at the end, roughly how long it takes. This text is the entry page.
4. In the **Lessons** box, type into the search field. It offers published pages of this handbook. Clicking a result appends it to the list.
5. **Move up** and **Move down** put the list in the right order, **Remove** takes a lesson out again. The buttons work with a mouse and with the keyboard alike.
6. Optional: give a lesson a **section heading**. The field sits above each lesson in the list. The heading stands above that lesson on the entry page and groups it with the lessons after it, up to the next heading: "Basics", "Daily work", "Special cases". The numbering runs on across the sections. A heading belongs to its lesson and moves with it.
7. **Publish.**

## What readers see

The entry page of the path shows your text, then the numbered list of lessons, grouped by your section headings, and a **Start** button. Next to every lesson stands its reading time, and at the top the total: "9 lessons, about 40 minutes". The time is worked out from the number of words at 200 words a minute; images, diagrams and code blocks do not count, so take it as a lower bound. The entry page of the handbook shows the total next to each path too. On every lesson a slim bar appears above the title: the name of the path, "Lesson 3 of 9", and the way to the previous and the next page.

A lesson counts as read once its end has been reached, that is when the lower path bar below the text comes into view. Opening it is not enough. Somebody who has read a few sees those lessons ticked off, "3 of 9 lessons read" at the top, and **Start** becomes **Continue**, which leads straight to the first lesson still open.

Paths are found on the entry page of their handbook: they sit at the top, with the number of lessons. A handbook without paths looks exactly as it did.

> **Where the progress is kept.** For people who are signed in, it is stored with their user account since plugin version 0.83: which lessons they read and when. It is there on every device, nobody else sees it, and the WordPress privacy tools export and erase it. For guests it stays in the browser: anybody who clears their browser data or changes device starts over. Either way it is no proof of who read what, and there is no overview for whoever runs the training. The interface tells readers which of the two applies to them.

## Access

A learning path belongs to exactly one handbook and is as visible as that handbook. For an internal handbook that means: whoever may not read the handbook does not see the path either, neither in the list nor through its address.

Lessons go through the same check. A page somebody may not see appears for that person neither in the list nor in the counter. That makes the path a different length for two people, and it is meant to: the alternative would be to reveal in the counter how much somebody is missing.

A path in draft is seen only by those who may edit it. In the preview of a learning path draft the lessons show the path bar, so you can click through the route before publishing. Learners do not see drafts.

## When the handbook changes

There is nothing to maintain on the path. What is stored is a set of references and an order; everything else is worked out when the page is read. A lesson drops out of the list, the numbering and the Next button by itself as soon as it is deleted, set back to draft, or moved to another handbook. Pages that were renamed or moved simply appear with their new title.

What the path does **not** do in this stage: tell anybody that a lesson has changed substantially and should be read again. That is the second stage.

## Limits of this stage

* Progress on the server only for people who are signed in, and only for themselves: no overview of who is how far.
* A path can only hold pages from its own handbook.
* At most 200 lessons per path.
* No knowledge questions and no badges.

## When moving to another website

When you [move a handbook](move-a-handbook.md), its learning paths travel along in the bundle. On the target site the lessons point at the imported pages. The rules:

* With the whole handbook, every path travels along, drafts and paths without lessons included.
* If you export only an area, a path keeps only the lessons in that area. A path without a lesson in the area stays behind.
* A lesson the bundle does not contain is dropped. The import points this out.
* If the path already exists on the target site, the same choice applies to it as to the pages: skip, update or create anew.
* If the learning paths module is off on the target site, the paths are imported anyway. They appear as soon as you switch it on.
* If you import the bundle as ordinary WordPress pages, no paths come along.

## Related pages

* [Writing content](writing-content.md)
* [Set visibility](../access/set-visibility.md)

## Transport-Metadaten
* Seitentyp: Guide
* Slug: learning-paths
* Verantwortliche Rolle: Handbook editors
* Thema: Content
* Zielgruppe: All members
* Eltern-Seite: Content
* Reihenfolge: 6
* Textauszug: An ordered selection of existing handbook pages for onboarding and required reading, with sections, reading times, next-lesson navigation and progress kept with the account or in the browser.
* Letzte Aktualisierung: 2026-10-27
* Letzte Prüfung: 2026-08-14
* Prüfintervall: 180 Tage
