# Code-Übersicht

Ein Rundgang in Alltagssprache durch den Aufbau des Plugins, für alle, die den Code verstehen wollen, ohne ihn schon zu kennen. Er setzt nicht voraus, dass du je ein WordPress-Plugin geschrieben hast. Die knappe Fassung für Entwicklerinnen und Entwickler steht in [architektur.md](architektur.md); diese Seite ist die freundliche Variante.

## Was das Plugin ist, in einem Absatz

Living Handbook macht aus WordPress ein internes Team-Handbuch. Ein Handbuch ist eine Menge Seiten, die zusammengehören, mit einer zuständigen Person, einem Prüfdatum und einer Regel, wer sie lesen darf. Das Plugin ergänzt eine neue Art Seite (eine „Handbuchseite"), gruppiert diese Seiten zu Handbüchern, steuert, wer was sieht, verfolgt, wie aktuell jede Seite ist, und kann Seiten aus Markdown-Dateien oder aus einem GitHub-Repository holen. Alles, was Besuchende sehen, wird bei jedem Seitenaufruf frisch aus kleinen Bausteinen zusammengesetzt.

## Die Begriffe, die du brauchst

Eine Handvoll Begriffe kommt überall vor. Sobald die sitzen, liest sich der Rest leicht.

- **Handbuchseite** (`living_handbook_page`): eine Seite eines Handbuchs. Technisch ein „Custom Post Type" von WordPress, was schlicht heißt: eine Inhaltsart, die das Plugin selbst definiert, wie Beiträge oder Seiten, nur eigen.
- **Handbuch** (`living_handbook_set`): die Gruppe, zu der eine Seite gehört. Technisch ein „Taxonomie-Begriff", derselbe Mechanismus wie eine Kategorie. Jede Seite gehört zu genau einem Handbuch, was beim Speichern durchgesetzt wird, und jedes Handbuch hat seine eigene Zugriffsregel und seine eigene Startseite.
- **Taxonomie**: eine Art, Seiten zu klassifizieren. Neben der Handbuch-Gruppierung gibt es vier klassifizierende Taxonomien: Seitentyp, Thema, verantwortliche Rolle und Zielgruppe. Im Frontend heißen sie zusammen die Einordnung. Sie treiben die Filter und die Abzeichen.
- **Zugriff**: ob die aktuell besuchende Person ein Handbuch lesen darf. Drei Stufen: öffentlich, alle angemeldeten Mitglieder, oder beschränkt auf benannte Rollen und Personen. Konten, die fremde Beiträge bearbeiten dürfen (Redaktion, Administration), übergehen die Stufen und lesen jedes Handbuch vollständig. Geprüft wird im Frontend und bei jedem REST-Lesezugriff, also auch im Block-Editor. Das Bearbeiten folgt den normalen WordPress-Rollen, und wer eine Seite bearbeiten darf, darf sie auch lesen: eine Autorin öffnet ihre eigene Seite im Block-Editor, in der Vorschau und im Frontend, auch wenn das Handbuch sie sonst ausschließt.
- **Aktualität**: wie aktuell eine Seite ist, ermittelt aus dem letzten Prüfdatum und dem Prüfintervall. Vier Zustände: geprüft, Prüfung fällig, Prüfung überfällig, und nicht geprüft für eine Seite ohne Prüfdatum oder ohne Intervall.
- **Block**: ein Stück der Seite (Navigation, Inhaltsverzeichnis, Abzeichen und so weiter). Das Plugin bringt eigene Blöcke mit; jeder baut sein HTML auf dem Server.
- **Die drei Oberflächen**: die drei Arten Seite, die ein Handbuch hat. Die **Übersicht** listet alle Handbücher; die **Einstiegsseite** eines Handbuchs ist dessen Startseite (Suche, Filter, Bereiche, zuletzt geändert); eine **Einzelseite** ist eine Handbuchseite mit Navigation, Inhalt und Footer.

## Wie der Code aufgeteilt ist

Der ganze plugin-eigene Code liegt in `src/`, ein Ordner pro Zuständigkeitsbereich. Die Datei `living-handbook.php` im Wurzelverzeichnis ist der Einstieg: WordPress lädt sie, sie richtet einen Autoloader ein (eine kleine Funktion, die die Datei zu einer Klasse findet, sobald die Klasse zum ersten Mal gebraucht wird, sodass nichts von Hand eingebunden werden muss), und übergibt dann an `src/Plugin.php`.

`src/Plugin.php` ist die Verdrahtung. Die Methode `boot()` erzeugt ein Objekt pro Modul und ruft auf jedem `register()` auf, und dort hängt sich jedes Modul in WordPress ein. Wenn du wissen willst, was das Plugin alles tut, lies `boot()`: das ist das Inhaltsverzeichnis des Codes. `Plugin.php` hält auch die Schritte `activate()` und `deactivate()`, die beim Ein- und Ausschalten laufen.

Die Module unter `src/`:

- **`PostType/`** definiert die Handbuchseite. `Handbook.php` registriert sie und hält sie aus Suchmaschinen, Sitemaps und Feeds heraus, damit ein internes Handbuch nicht leckt; `Frontend/Sitemap.php` lässt öffentliche Handbücher wieder in die Sitemap, wenn eine Website das einschaltet.
- **`Taxonomy/`** definiert die vier klassifizierenden Taxonomien (Seitentyp, Thema, Rolle, Zielgruppe) in `Taxonomies.php`.
- **`Export/`** ist der Website-Export: `StaticSite.php` plant einen Auftrag, rendert ihn in Durchgängen mit Zeitbudget und packt das ZIP; `SiteRenderer.php` baut das HTML, den Seitenbaum, das Inhaltsverzeichnis, den Suchindex und das Stylesheet, das im Export das Theme ersetzt; `SiteThemes.php` enthält die Gestaltungen, die dieses Stylesheet bekommen kann, jede aus einer Handvoll `--lh-user-*`-Eigenschaften; `TemplateRender.php` rendert eine Seite über das Block-Template der Website, in einer Abfrage, die die Blöcke glauben. Dazu der Markdown-Export: `MarkdownExport.php` legt Ordner, `mkdocs.yml`, Transport-Blöcke und `EXPORT.txt` an, `MarkdownWriter.php` macht aus dem HTML einer Seite Markdown, das der Import wieder einliest.
- **`Handbook/`** definiert die Handbuch-Gruppierung. `Handbooks.php` registriert die Gruppierung und ihre Zugriffseinstellungen; `HandbookAdmin.php` ist der kleine Bildschirm, auf dem du Sichtbarkeit, Rollen und Personen eines Handbuchs setzt. `HandbookVersion.php` führt die Version jedes Handbuchs: Ausgabe von Hand oder aus dem GitHub-Tag, dazu ein Zähler pro Tag mit Änderungen an veröffentlichtem Inhalt. `Readership.php` stuft ein, wer ein Handbuch oder einen Beitrag lesen darf (alle, alle Angemeldeten, weniger), für die zwei Warnungen, die Leserschaften vergleichen.
- **`Access/`** ist das Tor. `AccessController.php` beantwortet eine einzige Frage, „darf diese Person diese Seite lesen?", und jeder Lesepfad im ganzen Plugin fragt hier. Es ist bewusst streng: eine Seite, die zu keinem Handbuch gehört, lesen nur die Redaktion (`edit_others_posts`) und die Administration. Es kennt zwei Abkürzungen: die Administration (`manage_options`, über `living_handbook_read_all_capability` änderbar) liest jedes Handbuch, und wer eine Seite bearbeiten darf (`edit_post`), liest diese eine Seite. Alle anderen, die Redaktion eingeschlossen, lesen, was ein Handbuch ihnen freigibt. Es schließt auch die Seitentüren, damit Kommentare und REST-Anfragen keine Seite verraten, die die besuchende Person nicht sehen darf, und es hält im Backend fremde Seiten aus Handbüchern, die jemand nicht lesen darf, aus Seitenliste, Mediathek und Editor, und solche Handbücher aus ihren Einstellungen.
- **`Meta/`** registriert die Felder pro Seite in `Metadata.php`: zuletzt geändert, zuletzt geprüft, Prüfintervall, prüfende Person, ein „vor KI verbergen"-Flag und die Tiefe von „Auf dieser Seite". Es stellt außerdem eine einzige, nur lesbare Zusammenfassung der Aktualität über die REST-Schnittstelle bereit.
- **`Frontend/`** ist alles, was Besuchende sehen. Vom `AccessController` abgesehen ist das der größte Ordner:
  - `FrontendRenderer.php` lädt Stylesheet und Skript und kann die Handbuchliste in das Menü des Themes einhängen.
  - `Templates.php` liefert die Layouts für die Einstiegsseite und die Einzelseiten; `Breadcrumbs.php` setzt die Übersicht und das Handbuch in die Spur des Breadcrumbs-Blocks.
  - `Sitemap.php` führt die Seiten, Lernpfade und Einstiegsseiten öffentlicher Handbücher in `wp-sitemap.xml` auf, wenn der Schalter in den Einstellungen an ist.
  - `Cards.php` zeichnet Karten und Kacheln (ein Handbuch, eine Seite, ein Bereich).
  - `Entry.php` baut den Rumpf der Einstiegsseite: Suche, Filter, Bereichskacheln, zuletzt geändert.
  - `Filters.php` baut Suche und Facettenfilter und den Endpunkt, der die gefilterte Liste zurückgibt.
  - `Navigation.php` baut den Seitenbaum eines Handbuchs, die einklappbare Seitenleiste.
  - `PageTree.php` lädt alle veröffentlichten Seiten eines Handbuchs in einer einzigen Abfrage und gruppiert sie nach übergeordneter Seite, sodass Navigation und Bereichskacheln ihre Hierarchie aus derselben Karte aufbauen, statt pro Zweig abzufragen.
  - `PageMeta.php` baut die Frage „War das hilfreich?" und den Metadaten-Footer.
  - `ReviewConfirm.php` ist der Button „Geprüft, Stand aktuell“ in diesem Footer und die Route dahinter.
  - `FreshnessStatus.php` ermittelt den Zustand geprüft, fällig, überfällig oder nicht geprüft und dessen Beschriftung.
  - `PageNav.php` findet die Seite vor und die Seite nach einer Seite in der Lesereihenfolge ihres Handbuchs und rendert die beiden Links unter dem Text.
  - `Headings.php` gibt den Überschriften einer Seite eine ID und einen Ankerlink; `Appearance.php` liest, prüft und rendert die Einstellungen zur Gestaltung; `RenderedContent.php` rendert den Inhalt einer Seite mit den Lesefiltern aus einer Anfrage, die nicht die der Seite selbst ist, für den Website-Export und die Ability get-page.
- **`Blocks/`** registriert die Blöcke des Plugins. `Blocks.php` registriert die meisten und rendert sie auf dem Server; `MermaidBlock.php` und `SourceNoteBlock.php` sind zwei besondere (ein lebendiges Diagramm, und ein Hinweis, der nur auf Seiten mit GitHub-Abgleich erscheint). `Patterns.php` registriert die sieben Startmuster, die eine neue Handbuchseite angeboten bekommt, eines pro Seitentyp. Die Blöcke rufen für ihr HTML nach `Frontend/`.
- **`Feedback/`** behandelt die Stimmen zu „War das hilfreich?" und ihre Zähler (`Feedback.php`).
- **`Privacy/`** bindet das Plugin an die Datenschutz-Werkzeuge von WordPress an (`Privacy.php`): Export und Löschung personenbezogener Daten, den Leitfaden zur Datenschutzerklärung und das Aufräumen, wenn ein Konto gelöscht wird. Es deckt die Abstimmungslisten, die prüfende Person, die Zugriffslisten der Handbücher und den Fortschritt in Lernpfaden ab; die Löschung lässt prüfende Person und Zugriffslisten stehen und meldet sie, und ein gelöschtes Konto verschwindet aus allen Abstimmungs- und Zugriffslisten.
- **`Abilities/`** ist der KI-Zugang (`Abilities.php` und eine Klasse pro Ability): sieben lesende Abilities für die Abilities API ab WordPress 6.9, die der MCP Adapter zu Werkzeugen eines KI-Werkzeugs macht. Jede Seite, die sie ausliefern, läuft durch eine einzige Prüfung in `Pages.php`, und `TextConverter.php` macht aus dem gerenderten HTML einen Markdown-ähnlichen Text, den ein Modell ohne die Hüllen liest. Siehe [ki-zugang.md](ki-zugang.md).
- **`Search/`** zählt die Suchen, die nichts gefunden haben (`SearchLog.php`), pro Begriff, Handbuch und Kalenderwoche, ohne etwas darüber, wer gesucht hat, und löscht sie nach 90 Tagen.
- **`Files/`** schützt die Dateien interner Handbücher. `ProtectedFiles.php` entscheidet, welche Datei in den Schutzordner gehört, und verschiebt sie samt Bildgrößen, auch die Adressen im Inhalt. `FileDelivery.php` beantwortet die Anfragen an den Ordner nach derselben Zugriffsprüfung wie die Seite. `ServerRules.php` schreibt die Regel für Apache, liefert den Block für nginx und macht den Selbsttest, `ProtectionAdmin.php` zeigt das im Reiter Zugriff, `ProtectedFileUse.php` findet geschützte Dateien auf Seiten, die mehr Leute lesen dürfen, und `ProtectCommand.php` ist der WP-CLI-Befehl. Siehe [dateischutz.md](dateischutz.md).
- **`Training/`** ist das Modul Lernpfade, ab Werk aus. `Training.php` registriert den Inhaltstyp `living_handbook_path` und den Modulschalter; `Lessons.php` liest und schreibt die geordnete Lektionsliste und beantwortet, was eine bestimmte Person davon tatsächlich sieht; `LessonPicker.php` ist der Kasten im Editor und die auf das Handbuch begrenzte, zugriffsgeprüfte Suchroute dahinter; `PathView.php` rendert die Lektionsliste mit ihren Abschnitten, die Lernpfad-Leiste auf einer Lektion und die Liste der Pfade auf der Einstiegsseite eines Handbuchs; `ReadingTime.php` zählt die Wörter einer Seite beim Speichern und macht daraus Minuten; `Progress.php` hält fest, was eine angemeldete Person gelesen hat, beim Konto, samt der Route, die es aufzeichnet. Die Lektionen sind gewöhnliche Handbuchseiten: das Modul ergänzt eine Reihenfolge, keinen zweiten Ort für Inhalte.
- **`Admin/`** ist die Wartungsoberfläche im Backend. `Maintenance.php` ist das Dashboard-Widget mit den überfälligen Seiten sowie die Spalten und die Filterleiste in der Seitenliste. `MoveToHandbook.php` ist die Mehrfachaktion, die bestehende WordPress-Seiten zu Handbuchseiten macht. `ParentNotice.php` warnt im Editor, wenn die übergeordnete Seite in einem Handbuch liegt, das weniger Leute lesen dürfen; `EditorNotices.php` bringt diese und andere Prüfungen des Servers in den Block-Editor. `FailedSearchesWidget.php` ist der Dashboard-Kasten mit den vergeblich gesuchten Begriffen. `ListScreen.php` beantwortet die zwei Fragen, die die Filterleiste stellt, bevor sie ein Bedienelement zeichnet: ist diese Spalte sichtbar, und hat diese Taxonomie überhaupt einen Begriff.
- **`Import/`** holt Markdown herein. `MarkdownImportPage.php` ist die Import-Seite und `ImportRoutes.php` ihre Endpunkte; `ZipReader.php` liest ein ZIP in festen Grenzen, und `MediaSideload.php` legt die Bilder und Dokumente, die jeder Import mitbringt, in der Mediathek ab; `MarkdownConverter.php` macht aus Markdown HTML; `TransportBlock.php` liest den kleinen Metadaten-Block, den ein Entwurf mitbringt; `FrontMatter.php` liest das YAML-Front-Matter am Dateianfang und füllt, was der Transport-Block leer lässt; `MkDocsImport.php` liest eine `mkdocs.yml`, um die Struktur eines Projekts zu erhalten; `Postprocessor.php` wendet diese Metadaten an und schreibt interne Links um, sobald die Seiten existieren; `ImageRefs.php` sammelt die relativen Bildverweise in einem Markdown-Entwurf, sowohl in Markdown-Syntax als auch als rohe `<img>`-Tags, damit die Dateien neben der Seite mitreisen; `HtmlSanitizer.php` ist die gemeinsame Positivliste, die alles Unsichere aus importiertem HTML entfernt. Zwei Dateien im selben Ordner arbeiten mit ganzen Handbüchern statt mit einzelnen Dokumenten: `HandbookExport.php` schreibt ein Handbuch, oder einen Bereich davon, in ein in sich geschlossenes Bündel, und `HandbookImport.php` liest ein solches Bündel auf einer anderen Seite wieder ein. `AppHandbook.php` ist eine kleine dritte: sie verweist die Import-Seite auf das Handbuch der App selbst, das als Markdown unter `docs/user/` im Plugin mitgeliefert und aus diesem lokalen Ordner importiert wird; ein Fork kann sie über den Filter `living_handbook_app_handbook_url` stattdessen auf ein GitHub-Repository verweisen lassen.
- **`Git/`** ist der GitHub-Abgleich. `GitSync.php` holt eine Seite von ihrer Markdown-URL, beim Speichern, auf Zuruf und nach Zeitplan, und speichert das Ergebnis sicher. Daneben seit 0.83.0: `SourceAdmin.php` (die Box Quelle im Editor, die Sperre synchronisierter Seiten, Spalte und Filter der Quelle, die Hinweise zu gescheiterten Abgleichen), `SyncSchedule.php` (der Zeitplan), `FolderImport.php` (ein ganzer Ordner, von GitHub in Durchgängen oder aus den eigenen Dateien des Plugins), `FolderPlan.php` (welche Dateien, in welcher Reihenfolge, unter welcher übergeordneten Seite; reine Pfadrechnung) und der Zustand, den ein Ordner-Import mit dem Abgleich teilt, `CurrentArchive.php` und `RateLimit.php`. `ArchiveSource.php` lädt das Archiv eines Repositorys einmal herunter und liefert die Dateien daraus, damit ein Ordner-Import nicht jede Datei einzeln holt.
- **`Support/`** enthält, was mehrere Module teilen. `Lock.php` lässt über Anfragen hinweg nur einen Lauf zur selben Zeit zu (die Migrationen, den geplanten Abgleich); `TimeBudget.php` trägt die Regeln der Aufträge, die von selbst anhalten und vom Browser fortgesetzt werden (Ordner-Import, Website-Export); `TempFiles.php` räumt die temporären Dateien des Plugins weg, sobald sie niemand mehr brauchen kann; `Vendored.php` löst den Namen einer mitgelieferten Bibliotheksklasse auf, der in einem Release-Build ein Präfix trägt; `LegacyArgs.php` hält Links mit den Adress-Parametern von 0.82.0 und früher am Leben; `PostIds.php`, `HttpHeader.php` und `ParsedBlock.php` lesen ein Abfrageergebnis, einen Antwort-Header und einen geparsten Block in der einen Form, die der Code erwartet.
- **`Setup/NameMigration.php`** bringt die Inhalte einer Installation von vor 0.83.0 auf die heutigen Namen der Inhaltstypen, Taxonomien und Meta-Felder, einmal, bei der ersten Anfrage nach dem Update.
- **`Setup/`** ist der Code für den ersten Start und die Einstellungen. `Seeder.php` füllt die vier Taxonomien bei der Aktivierung mit Startbegriffen; `Onboarding.php` legt die Übersichtsseite an und zeigt den Willkommens-Hinweis; `Settings.php` ist der Einstellungs-Bildschirm (Abgleich-Häufigkeit, Verhalten bei der Deinstallation); `SiteHealth.php` ergänzt Werkzeuge → Website-Zustand um drei Prüfungen und einen Abschnitt mit Angaben.

Der Code für den Browser liegt in `assets/`: `frontend.css` und `frontend.js` für die Besucherseiten, `blocks.js` für den Block-Editor, und ein paar kleine Skripte unter `assets/js/` für die Bildschirme der Verwaltung und die Diagramme. Eines davon, `static-site.js`, läuft nur in einem Website-Export: Es reist als `assets/site.js` ins ZIP, und seine übersetzten Beschriftungen stehen daneben in `assets/site-strings.js`. Die Übersetzungen liegen in `languages/`.

## Wie ein Seitenaufruf durch den Code läuft

Folge einer Person, die eine einzelne Handbuchseite öffnet. Der Aufruf berührt die Module in einer festen Reihenfolge, und diese Reihenfolge zu sehen ist der schnellste Weg, das Ganze zu verstehen.

1. WordPress erkennt die URL und entscheidet, dass es eine Handbuchseite ist.
2. Der **Zugriff** kommt zuerst (`AccessController`): darf diese Person das lesen? Wenn nicht, wird ein Gast zur Anmeldung geschickt, und eine angemeldete Person bekommt eine 403-Seite, die sagt, dass sie keinen Zugriff auf dieses Handbuch hat, oder wird auf die in den Einstellungen gewählte Seite bei fehlendem Zugriff umgeleitet. Weiter läuft nichts.
3. Ist der Zugriff erlaubt, legt das **Template** für eine Einzelseite (`Templates`) drei Spalten an: Navigation links, Inhalt in der Mitte, „Auf dieser Seite" rechts.
4. Jeder **Block** in diesem Template rendert nun auf dem Server und ruft dafür nach `Frontend/`: `Navigation` baut den Seitenbaum des Handbuchs, `Cards` und `PageMeta` bauen Abzeichen und Footer, der Inhaltsverzeichnis-Block gibt einen leeren Behälter aus.
5. **Stylesheet und Skript** laden (`FrontendRenderer`). Im Browser füllt `frontend.js` das Inhaltsverzeichnis aus den Überschriften der Seite, verdrahtet das Auf- und Zuklappen der Navigation und behandelt die Feedback-Buttons.
6. Stimmt die Person bei „War das hilfreich?" ab, ruft das Skript den **Feedback**-Endpunkt (`Feedback`), der den Zugriff erneut prüft, bevor er die Stimme zählt.

Eine Einstiegsseite (die Startseite eines Handbuchs) ist dieselbe Idee mit einem anderen Template: Suche, Filter, Bereichskacheln und zuletzt geändert, wobei eine Filterauswahl den **Filter**-Endpunkt (`Filters`) ruft und die Liste an Ort und Stelle austauscht.

## Wie ein Import läuft

Die Import-Seite (`MarkdownImportPage`) nimmt einen eingefügten Entwurf, ein ZIP mit Markdown-Dateien oder eine GitHub-URL. Text wird von `MarkdownConverter` in HTML verwandelt, der Browser macht aus diesem HTML bearbeitbare Blöcke, und den kleinen Metadaten-Block auf jedem Entwurf liest `TransportBlock`. Sobald die Seiten existieren, läuft `Postprocessor` ein zweites Mal darüber: er setzt Handbuch, Taxonomien, Prüfdaten und übergeordnete Seite und schreibt Links, die auf andere importierte Dateien zeigen, so um, dass sie zu den richtigen Seiten führen. Seiten aus GitHub nehmen den kürzeren Weg über `GitSync`, der gerendertes HTML speichert statt bearbeitbarer Blöcke, weil eine geplante Aufgabe keinen Browser hat, der die Umwandlung machen könnte.

Ein ganzes Handbuch auf eine andere Seite zu bringen funktioniert anders, weil es nichts umzuwandeln gibt. `HandbookExport` geht die Seiten des Handbuchs durch und schreibt sie, ihre Struktur, ihre Einordnung, ihre Prüfdaten und ihre Medien in ein ZIP mit einer `manifest.json`, dazu die Lernpfade des Handbuchs. `HandbookImport` liest diese Datei auf der anderen Seite und setzt die Seiten wieder ein, gibt jeder eine neue ID und verdrahtet Eltern, interne Links und die Lektionen der Lernpfade passend neu. Was geschieht, wenn eine Seite schon da ist, entscheidet die importierende Person; der Standard überschreibt nie etwas.

## Die eine Regel, auf die es ankommt

Es gibt eine einzige, nicht verhandelbare Regel im Code: **jedes Lesen von Handbuch-Inhalt geht durch `AccessController::can_view_post()`**. Lies nie selbst das Handbuch einer Seite und entscheide den Zugriff auf eigene Faust, und frage nie an der Prüfung vorbei in der Datenbank. Wenn du einen neuen Weg ergänzt, Handbuchseiten zu lesen oder aufzulisten (ein Widget, ein REST-Feld, eine KI-Anbindung), führe ihn durch diese Methode. Sie ist die eine Stelle, die über Sichtbarkeit entscheidet, sie ist filterbar, und sie schlägt im Zweifel zu, nicht auf. Sie zu vergessen ist der eine Fehler, der Inhalt lecken lässt.

## Wo du wofür nachsiehst

| Du willst ändern … | Sieh nach in |
| --- | --- |
| Wer ein Handbuch sehen darf | `Access/AccessController.php`, `Handbook/HandbookAdmin.php` |
| Den Seitenbaum, die Seitenleiste | `Frontend/Navigation.php`, `assets/frontend.css`, `assets/frontend.js` |
| Die Einstiegsseite (Suche, Filter, Kacheln) | `Frontend/Entry.php`, `Frontend/Filters.php`, `Frontend/Cards.php` |
| Die Aktualität (geprüft, fällig, überfällig, nicht geprüft) | `Frontend/FreshnessStatus.php`, `Meta/Metadata.php` |
| Das Dashboard für überfällige Seiten | `Admin/Maintenance.php` |
| Das Markup eines Blocks | `Blocks/Blocks.php` (Server), `assets/blocks.js` (Editor) |
| Den Markdown-Import | `Import/` (fang bei `MarkdownImportPage.php` an) |
| Ein Handbuch zwischen Seiten bewegen | `Import/HandbookExport.php`, `Import/HandbookImport.php` |
| Das App-Handbuch | `Import/AppHandbook.php` (welche Quelle genutzt wird), `Git/FolderImport.php` (`import_local_folder` für die mitgelieferte Kopie, `import_folder_complete` für eine GitHub-Übersteuerung) |
| Den GitHub-Abgleich und die Einstellungen | `Git/GitSync.php`, `Git/SourceAdmin.php`, `Git/SyncSchedule.php`, `Setup/Settings.php` |
| Was bei der Aktivierung läuft | `Plugin.php` (`activate`), `Setup/Seeder.php`, `Setup/Onboarding.php` |
| Was nach einem Update läuft | `Plugin.php` (`maybe_upgrade`, `rename_meta_keys`) |
| Wie schnell eine Seite ist, und warum | `bin/seed-performance.php`, `bin/measure-performance.php`, die `*QueryCostTest`-Dateien unter `tests/Integration/` |

## Wie sich der Code selbst dokumentiert

- Jede Klasse, Methode und Funktion trägt einen Doc-Kommentar; die Prüfung der Coding Standards (`composer lint`) schlägt fehl, wenn einer fehlt, das läuft also nie auseinander.
- Kommentare erklären die Begründung, nicht das Offensichtliche. Wo Code seltsam aussieht, sagt der Kommentar darüber, warum er so ist.
- Es gibt absichtlich fast keine Einstellungen: Gestalterisches gehört in den Site Editor, das Verhalten hat wenige begründete Optionen, und alles andere ist ein Hook (siehe [hooks.md](hooks.md)) statt einer Checkbox.
- Englisch ist die Sprache des Repositories. Die deutsche Fassung dieser Entwickler-Dokumentation liegt daneben unter `docs/technical/de/`, das deutsche Benutzerhandbuch unter `docs/user/de/`. Es sind getrennte Texte, keine aus dem Englischen erzeugten Übersetzungen; eine Änderung an der einen Sprache ist eine Änderung an beiden.

## Prüfungen vor einem Commit

Die PHP-Seite wird mit Composer geprüft, JavaScript und CSS mit npm. Beides läuft in der CI bei jedem Pull Request, eine Prüfung, die lokal fehlschlägt, schlägt also auch dort fehl.

| Was | Befehl |
| --- | --- |
| PHP Coding Standards (WordPress) | `composer lint` |
| Statische PHP-Analyse | `composer analyze` |
| Unit-Tests, samt den Skript-Tests unter `tests/js/` | `composer test` |
| JavaScript- und CSS-Standards (WordPress) | `npm run lint` (oder `npm run lint:js`, `npm run lint:css`) |
| Skripte mit Prettier formatieren | `npm run format` |

Node braucht es nur für die Entwicklung. Das Plugin hat keinen Build-Schritt: Die Dateien in `assets/` sind das, was WordPress lädt und was das Plugin-ZIP ausliefert, geschrieben in modernem JavaScript, das jeder von WordPress unterstützte Browser so ausführt, wie es ist. `npm ci` installiert die Prüfwerkzeuge in genau den Versionen aus `package-lock.json`: ESLint mit `@wordpress/eslint-plugin` (Prettier eingeschlossen) und Stylelint mit `@wordpress/stylelint-config`. Nichts davon gelangt ins ZIP. `assets/js/mermaid.min.js` ist ein fremdes Bündel und von allen Prüfungen ausgenommen; es ändert sich nur über `bin/update-mermaid.sh`.

Zwei Abweichungen von den WordPress-Vorgaben stehen in der Konfiguration und sind dort begründet: Klassennamen dürfen die BEM-Trenner `__` und `--` tragen, und Stylelints `no-descending-specificity` ist ausgeschaltet. Skripte dokumentieren jede Funktion mit JSDoc (`@param`, `@return`); ESLint prüft die vorhandenen Doc-Kommentare, aber nicht, ob einer da ist, dieser Teil ist also eine Vereinbarung.

## Transport-Metadaten
* Seitentyp: Hintergrund / Konzept
* Zielgruppe: Technik
* Reihenfolge: 1
* Letzte Aktualisierung: 2026-11-14
