# Templates

Living Handbook registriert Block-Templates (WordPress 6.8 und neuer, nur Block-Themes). Sie fügen sich automatisch in die Template-Hierarchie ein und nutzen Kopf- und Fußbereich des aktiven Themes, das Handbuch passt sich also in den Rest deiner Website ein. Öffnen und bearbeiten kannst du sie im Website-Editor unter **Design → Editor → Templates**.

Drei davon machen die Arbeit:

| Template | Gilt für |
| --- | --- |
| **Handbuch-Einstieg** | Die Einstiegsseite jedes Handbuchs, das Term-Archiv von `living_handbook_set`, zum Beispiel `/handbook-set/allgemein/` |
| **Handbuch-Seite** | Eine einzelne Handbuch-Seite, zum Beispiel `/handbook/onboarding/` |
| **Lernpfad** | Ein einzelner Lernpfad, zum Beispiel `/learning-path/onboarding/`, sobald das Modul eingeschaltet ist |

Für die **Übersicht gibt es kein Template**. Die Übersicht ist eine normale WordPress-Seite mit dem Block „Handbuch-Übersicht" darauf; die Aktivierung legt eine für dich an, und du kannst sie verschieben, umgestalten oder ersetzen. Siehe [bloecke.md](bloecke.md).

Ein Hinweis zum Bearbeiten: Sobald du Änderungen an einem dieser Templates im Website-Editor speicherst, behält WordPress deine gespeicherte Fassung und nutzt die mitgelieferte des Plugins nicht mehr, auch über Plugin-Updates hinweg. Wirkt ein Template nach einem Update veraltet, öffne es im Website-Editor und wähle **Anpassungen löschen**, um auf die aktuelle Fassung des Plugins zurückzufallen.

## Handbuch-Einstieg

Gilt für die Einstiegsseite jedes Handbuchs. Ihr Aufbau:

- der Titel des Handbuchs (`core/query-title`) und seine Beschreibung (`core/term-description`),
- eine zweispaltige Zeile: die Handbuch-Navigation (`living-handbook/navigation`, auf *Akkordeon* gestellt) in einer schmalen linken Spalte, und in der breiten rechten Spalte die Lernpfade dieses Handbuchs (`living-handbook/paths`, das nichts rendert, wenn es keine gibt), die Suchleiste und der Einstiegs-Block (`living-handbook/entry`, mit Filtern, Bereichen und zuletzt aktualisierten Seiten).

## Handbuch-Seite

Gilt für eine einzelne Handbuch-Seite. Ein dreispaltiger Aufbau, 22 / 54 / 22 Prozent:

- **Links (schmal):** die Handbuch-Navigation (`living-handbook/navigation`, auf *Akkordeon* gestellt) und darunter die Handbuch-Suche (`living-handbook/search`).
- **Mitte (breit):** ab WordPress 7.0 die Brotkrumen-Navigation (`core/breadcrumbs`, siehe unten), die Lernpfad-Leiste (`living-handbook/path-nav`, die nichts rendert, solange die Seite nicht aus einem Lernpfad geöffnet wurde), der Titel (`core/post-title`), das mobile Inhaltsverzeichnis (`living-handbook/toc` auf *mobil* gestellt, auf kleinen Bildschirmen über dem Inhalt) und der Inhalt (`core/post-content`). Unter dem Inhalt der Weg weiter: die Lernpfad-Leiste ein zweites Mal (auf *unten* gestellt) und die Links zur vorherigen und zur nächsten Seite (`living-handbook/page-nav`); auf einer Seite rendert höchstens eines von beiden. Danach alles, was über die Seite Auskunft gibt, am Fuß: die Feedback-Frage (`living-handbook/feedback`), eine Trennlinie, der Herkunftshinweis (`living-handbook/git-source-note`), die Badges (`living-handbook/badges`), eine zweite Trennlinie, der Metadaten-Footer (`living-handbook/pagemeta`) und zuunterst der Kommentarblock des Kerns (`core/comments`), der nichts rendert, solange die Kommentare einer Seite geschlossen sind.
- **Rechts (schmal):** das Desktop-Inhaltsverzeichnis (`living-handbook/toc`, klebend, auf breiten Bildschirmen sichtbar).

Die beiden Trennlinien sind statische `core/separator`-Blöcke mit der Klasse `living-handbook-divider`. Statisch sind sie mit Absicht: zwei ihrer Nachbarn rendern in manchen Fällen nichts, eine Besucherin ohne öffentliches Feedback bekommt keine Frage und eine in WordPress gepflegte Seite keinen Herkunftshinweis, und der Fuß soll in beiden Fällen gleich aussehen.

Die beiden Inhaltsverzeichnisse sind derselbe Block mit unterschiedlicher Einstellung **Platzierung**; CSS zeigt nur das, welches zur aktuellen Bildschirmbreite passt, du musst dich also nicht entscheiden.

## Lernpfad

Gilt für einen einzelnen Lernpfad und existiert als erreichbare Seite nur, solange das Modul eingeschaltet ist (**Handbuch → Einstellungen → Lernpfade**). Zwei Spalten, 22 / 78 Prozent:

- **Links (schmal):** die Handbuch-Navigation (`living-handbook/navigation`, auf *Akkordeon* gestellt), derselbe Baum, in dem die Lektionen stehen.
- **Rechts (breit):** ab WordPress 7.0 die Brotkrumen-Navigation (`core/breadcrumbs`), der Titel (`core/post-title`), der eigene Text des Pfads (`core/post-content`) und die Lektionsliste (`living-handbook/lessons`).

Eine Inhaltsverzeichnis-Spalte gibt es bewusst nicht: ein Pfad ist eine Liste, und eine Liste seiner eigenen Überschriften wäre eine Liste einer Liste. Die Lernpfad-Leiste fehlt hier aus demselben Grund, aus dem sie auf jeder Lektion steht: wer den Pfad ansieht, ist noch nicht in ihm drin.

### Die Brotkrumen-Navigation

Den Breadcrumbs-Block bringt WordPress seit 7.0 mit. Bei einem hierarchischen Inhaltstyp baut er die Spur nur aus den übergeordneten Seiten, „Startseite / Installation / Server“, das Handbuch der Seite fehlte also. Ab 0.83.0 setzt `Frontend\Breadcrumbs` die Übersichtsseite und das Handbuch, mit den Handbüchern darüber, zwischen „Startseite“ und den übergeordneten Seiten: „Startseite / Handbücher / Betrieb / Installation / Server“. Das geschieht über `block_core_breadcrumbs_items` mit Priorität 5, vor `AccessController::guard_breadcrumbs()` mit 10, damit ein Handbuch, das die lesende Person nicht sehen darf, wie jeder andere Eintrag wieder herausfällt. Was der Block schon hat (mit **Taxonomie bevorzugen** das Handbuch), wird nicht wiederholt.

Im mitgelieferten Template steht der Block nur, wo WordPress ihn hat: `Templates::breadcrumbs()` fragt die Block-Registry, denn unter 6.8 und 6.9 rendert ein unbekannter Block auf der Seite nichts, steht im Website-Editor aber als Fehler da. Ein Template, das vor 0.83.0 im Website-Editor gespeichert wurde, behält seine gespeicherte Fassung; **Anpassungen zurücksetzen** bringt die Spur hinein. Der Website-Export lässt den Block weg (`TemplateRender::DROP`): Seine Links führen auf die Website.

## Startmuster für den Inhalt

Die Templates ordnen, was um eine Seite herum steht. Womit eine neue Seite beginnt, ist ein Pattern: Das Plugin registriert sieben, eines pro mitgeliefertem Seitentyp, in der Pattern-Kategorie **Living Handbook** (`src/Blocks/Patterns.php`). Sie tragen `core/post-content` in ihren Blocktypen und den Inhaltstyp der Handbuchseiten in `postTypes`, deshalb bietet der Block-Editor sie an, wenn eine neue, leere Handbuchseite geöffnet wird. Sie enthalten nur die Gliederung, Überschriften, geschlossene Aufklappbereiche und leere Absätze und Listenpunkte mit Platzhalter, und die Wahl eines Patterns setzt den Seitentyp nicht. `PatternsTest` hält sie daran fest.

## Umstellen

Das sind gewöhnliche Block-Templates, du kannst sie im Website-Editor also umstellen: die Navigation nach rechts verschieben, das Desktop-Inhaltsverzeichnis weglassen, den Inhalt verbreitern und so weiter. Die Blöcke sind eigenständig und rendern dort, wo du sie platzierst, solange sie in ihrem vorgesehenen Zusammenhang bleiben (siehe „Erscheint auf" in [bloecke.md](bloecke.md)).

Woher die mitgelieferten Fassungen kommen: `src/Frontend/Templates.php`, als Block-Markup in `entry_content()` und `single_content()`. Das ist der Aufbau, den eine frische Installation bekommt, und der, auf den **Anpassungen löschen** zurückfällt. Wer ihn dort ändert, ändert also den Ausgangspunkt für jede Website, die das Template nicht selbst bearbeitet hat. `BlockTemplatesTest` bewacht das Markup, weil es sonst niemand tut: ein falsch geschriebener Blockname rendert als nichts, ein kaputter Block-Kommentar schluckt den Rest des Templates, beides zur Laufzeit ohne ein Wort.

## Die Templates wieder entfernen

Wenn du das Plugin löschst und auf der Einstellungsseite „Auch alle Handbuch-Inhalte löschen" gewählt hast, werden auch alle Fassungen dieser Templates entfernt, die du im Website-Editor gespeichert hast. Ohne diese Option bleiben deine gespeicherten Templates erhalten, was der sichere Standard ist. Zum Verhalten beim Deinstallieren siehe [import-und-sync.md](import-und-sync.md).

## Transport-Metadaten
* Seitentyp: Tool-Übersicht
* Zielgruppe: Technik
* Reihenfolge: 4
