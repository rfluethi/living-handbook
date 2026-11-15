# Blöcke

Living Handbook bringt siebzehn Blöcke mit, im Block-Einfüger unter der Kategorie **Living Handbook** gruppiert, je mit einer eigenen `block.json` unter `blocks/`. Sie werden auf dem Server gerendert: jeder baut sein Markup beim Seitenaufruf aus dem aktuellen Zusammenhang. Die meisten geben nur in dem Zusammenhang etwas aus, für den sie gedacht sind; woanders platziert rendern sie gar nichts.

Jeder von ihnen bietet außerdem einen **HTML-Anker** und eine **zusätzliche CSS-Klasse** im Bereich **Erweitert** des Blocks: der Anker wird zur ID des Wurzelelements, die Klasse wird ihm hinzugefügt. So kannst du direkt auf einen Block verlinken oder eine einzelne Instanz gestalten. Siehe [Anpassung](anpassung.md#klassen).

![Living Handbook Blocks](_attachments/living-handbook-blocks.png)

## Die drei Oberflächen

Vor den einzelnen Blöcken hilft es zu wissen, welche drei Seiten ein Handbuch hat. Fast jeder Block gehört zu genau einer davon.

| Oberfläche | Was sie ist | URL |
| --- | --- | --- |
| **Übersicht** | Listet alle Handbücher, die eine Person lesen darf. Eine gewöhnliche WordPress-Seite mit dem Übersichts-Block; die Aktivierung legt dir eine an, und du kannst sie verschieben, umgestalten oder ersetzen. | Was du wählst; die Aktivierung legt sie unter `/handbooks/` an |
| **Einstiegsseite** | Die Startseite eines Handbuchs: Suche, Filter, Bereiche, zuletzt geändert. Wird für jedes Handbuch automatisch erzeugt. | `/handbook-set/<handbuch-slug>/` |
| **Einzelseite** | Eine Handbuchseite: Navigation, Inhalt, Inhaltsverzeichnis, Abzeichen, Feedback, Metadaten. | `/handbook/<seiten-slug>/` |

Die Einstiegsseite und die Einzelseite kommen mit Block-Templates, die die richtigen Blöcke bereits setzen, du musst sie also selten von Hand bauen. Die Übersicht ist eine gewöhnliche Seite: die Aktivierung legt eine namens „Handbuch" an, mit dem Block „Handbuch-Übersicht" bereits darauf, damit eine frische Installation etwas zeigt statt nichts. Ihre Titelform ist `handbooks`, oder `handbook-overview`, wenn `living_handbook_post_type_slug` die Handbuchseiten selbst auf `handbooks` legt. Installationen von vor 0.76.0 behalten ihre Übersicht unter `handbook`; dort ist eine Unterseite der Übersicht nicht erreichbar, weil WordPress `/handbook/<slug>/` als Handbuchseite liest. Abhilfe ist, die Titelform der Übersicht zu ändern. Weil es eine gewöhnliche Seite ist, kannst du sie verschieben, umgestalten oder durch eine eigene ersetzen. Ein automatisches Archiv unter `/handbook/` gibt es bewusst nicht, denn das wäre eine zweite, konkurrierende Übersicht, die du nicht gestalten kannst.

## Handbuch-Übersicht (`living-handbook/overview`)

![](_attachments/handbook-overview-en.png)

Listet jedes Handbuch, das die aktuell besuchende Person lesen darf: Name, Beschreibung und Seitenzahl, jeweils verlinkt auf die Einstiegsseite dieses Handbuchs. Handbücher, die sie nicht lesen darf, fehlen vollständig.

Darunter stehen die ersten Seitentitel, und die sind es, die zwei Handbücher unterscheidbar machen: Name und Seitenzahl sagen, wie ein Handbuch heißt und wie groß es ist, nicht was darin steht. Ein Link „Alle Seiten" erscheint genau dann, wenn es mehr gibt als gezeigt wird.

Ein Handbuch, das zu einem anderen gehört, steht eingerückt darunter und nennt es („in Firma"), auf jeder Ebene: Die Übersicht zeigt Handbücher jeder Tiefe, jedes eingerückt unter seinem übergeordneten Handbuch, so wie das Handbuch-Menü sie verschachtelt. Die Gruppierungs-Taxonomie ist hierarchisch, und dieser Block zeigt die Struktur. Drei Regeln gehören dazu, alle bewusst: **Zugriff wird nicht vererbt**, jedes Handbuch entscheidet für sich, wer es lesen darf; ein Kind, dessen Elternteil die Besucherin nicht sehen darf, rückt auf die oberste Ebene statt mit ihm zu verschwinden, denn sonst gäbe es ein lesbares Handbuch, das niemand erreicht; und die Reihenfolge innerhalb einer Ebene ist der Name.

**Einstellungen:** *Darstellung* wechselt zwischen **Liste** (Standard) und **Karten**. Eine Liste liest sich besser für die Handvoll Handbücher, die die meisten Websites haben; Karten passen auf eine Seite, auf der die Übersicht das tragende visuelle Element ist. *Seitentitel pro Handbuch* ist die Länge der Vorschau, 0 bis 10, standardmäßig drei; 0 schaltet sie ab.

**Rendert auf:** jeder Seite oder jedem Template, auf das du ihn setzt. Anders als die übrigen Blöcke braucht er keinen besonderen Zusammenhang.

## Die Einstiegsseite besteht aus drei Blöcken

Eine Einstiegsseite hat drei Teile, und jeder ist ein eigener Block: die **Suchleiste**, die **Ergebnisspalte** (der Eintrags-Block) und die **Filterleiste**. Das mitgelieferte Template „Handbuch-Einstieg" enthält alle drei; im Editor siehst du die Teile, kannst sie verschieben oder einen weglassen.

Schalter, die im Eintrags-Block die Suchleiste oder die Filterleiste abschalten, gibt es deshalb nicht: wer eine Leiste nicht will, lässt ihren Block weg. Was gesetzt ist, wird gezeichnet.

Die drei finden einander über die Handbuch-ID an der Ergebnisspalte, Suchleiste und Filterleiste wirken also unabhängig davon, wo auf der Seite sie stehen.

## Handbuch-Einstieg, Ergebnisse (`living-handbook/entry`)

![](_attachments/handbook-entry-en.png)

Die Ergebnisspalte der Startseite eines Handbuchs: die Bereiche des Handbuchs (seine Seiten oberster Ebene, mit der Zahl der Unterseiten) und die zuletzt geänderten Seiten, oder die passenden Seiten, solange eine Suche oder ein Filter aktiv ist.

**Einstellungen:** *Darstellung* wechselt zwischen **Karten** (Standard) und **Liste**.

**Rendert auf:** nur auf einer Handbuch-Einstiegsseite (dem Term-Archiv von `living_handbook_set`, zum Beispiel `/handbook-set/allgemein/`). Er liest aus der URL, welches Handbuch gemeint ist, und gibt darum sonst nirgends etwas aus.

## Handbuch-Suche (`living-handbook/search-form`)

Die Suchleiste eines Handbuchs. Sie sucht im Handbuch und grenzt die Ergebnisspalte ein; die gesetzten Facetten reisen als versteckte Felder mit, damit eine Suche die Filter nicht stillschweigend verwirft. Mit JavaScript aktualisiert sich die Spalte beim Tippen, ohne wird das Formular abgeschickt und die Seite lädt mit der Suche in der URL neu.

**Einstellungen:** *Beschriftung anzeigen* samt Wortlaut, Platzhaltertext, Text des Buttons und dessen Position (neben dem Feld, im Feld, oder keine). Ohne Button sucht die Eingabetaste. Die Beschriftung steht in jedem Fall im Dokument: ein Suchfeld mit bloßem Platzhalter verliert seinen zugänglichen Namen, sobald etwas hineingeschrieben wird.

Farben, Rahmen, Schrift und Abstände sind keine Einstellungen dieses Blocks, sondern seine `supports` in der Seitenleiste, dieselben, die die Kern-Blöcke nutzen. Was der Kern-Suchblock hat und dieser nicht, ist die ausklappbare Variante; sie bleibt weg, bis jemand sie verlangt.

**Rendert auf:** einer Handbuch-Einstiegsseite, einer Einzelseite und einem Lernpfad (dort sucht sie im Handbuch dieser Seite oder dieses Pfads).

## Handbuch-Filterleiste (`living-handbook/filters`)

Der Facettenfilter eines Handbuchs als eigener Block: Seitentyp, Thema, verantwortliche Rolle, Zielgruppe. Jede Facette trägt als Überschrift die Bezeichnung ihrer Taxonomie aus den Einstellungen (Seitentyp, Themen, Verantwortung, Zielgruppen), Filterleiste und Einstellungen nennen eine Taxonomie also gleich. Angeboten wird nur, was die Seiten dieses Handbuchs wirklich tragen; solange nichts gesetzt ist, bleibt der Block leer.

Mit JavaScript filtert er die Ergebnisliste an Ort und Stelle, ohne lädt sein Absende-Button die Seite mit der Auswahl in der URL neu. Er steuert die Ergebnisspalte des Einstiegs-Blocks, auch wenn dieser an einer anderen Stelle derselben Seite sitzt.

**Einstellungen:** keine eigenen. Farben, Rahmen, Schrift und Abstände kommen aus den Block-`supports`.

**Rendert auf:** einer Handbuch-Einstiegsseite, einer Einzelseite und einem Lernpfad (dort mit den Facetten des Handbuchs dieser Seite oder dieses Pfads). Ohne Ergebnisspalte auf derselben Seite schickt sein Absende-Button die Auswahl an die Einstiegsseite.

## Handbuch-Menü (`living-handbook/menu`)

Eine kompakte Liste der Handbücher, die die besuchende Person lesen darf, gedacht für einen Seitenkopf oder einen Navigationsbereich. Auf schmalen Bildschirmen klappt sie hinter einen Umschaltknopf. Wie die Übersicht listet er nur Handbücher, die sie sehen darf.

**Rendert auf:** überall. Er ist der eine Block, der dafür gemacht ist, außerhalb des Handbuchs zu stehen.

### Die Handbücher in die Navigation deines Themes bringen

Oft willst du keinen eigenen Block, sondern die Handbücher im Menü des Themes, damit sie im mobilen Hamburger mitfahren. Das Plugin kann sie für dich in einen Core-Block **Navigation** einhängen.

Du markierst das Ziel mit der CSS-Klasse **`has-handbook-menu`**.

**Wo du sie einträgst:** wähle den Block im Editor aus. Öffne in der rechten Seitenleiste den Reiter **Einstellungen** (das Zahnrad). Scrolle ganz nach unten, an den eigenen Feldern des Blocks vorbei, und klappe den eingeklappten Bereich **Erweitert** auf. Trage `has-handbook-menu` unter **Zusätzliche CSS-Klasse(n)** ein und speichere. Der Bereich wird leicht übersehen, weil er unter allem anderen sitzt. Die Klasse muss genau stimmen; `has-handbook-menu-alt` und Ähnliches wird ignoriert.

Es gibt drei Stellen, an die du diese Klasse setzen kannst, und sie verhalten sich unterschiedlich:

1. **An einen einzelnen Navigationslink (empfohlen).** Der Link wird zu einem Untermenü, dessen Kinder die Handbücher sind. Er behält seine eigene Beschriftung und sein eigenes Ziel, ein Link namens „Handbuch", der auf deine Übersichtsseite zeigt, funktioniert beim Klick also weiterhin und öffnet die Handbuchliste als Untermenü.
2. **An ein Navigations-Untermenü.** Die Kinder des Untermenüs werden die Handbücher. Es behält Beschriftung und Link, du entscheidest also, wie es heißt und wohin es zeigt. Nimm das, wenn du bereits ein Untermenü hast. Es funktioniert auch für ein Untermenü, das in einem anderen liegt, und für eines, das noch leer ist.
3. **An den ganzen Navigations-Block.** Ein Untermenü namens „Handbücher" wird als erster Eintrag ergänzt und zeigt auf die Übersichtsseite, die bei der Aktivierung entstanden ist. Die Beschriftung änderst du über den Filter `living_handbook_nav_label` (siehe [hooks.md](hooks.md)). Gibt es diese Übersichtsseite nicht mehr oder ist sie nicht veröffentlicht, wird nichts eingehängt: ein Menüeintrag, der ins Leere führt, wäre schlimmer als keiner.

Empfehlung: nimm Variante 1 oder 2. Beide behalten einen Elternlink, den du steuerst und der nicht von der Übersichtsseite abhängt, die das Plugin angelegt hat.

**Das funktioniert nur mit dem Block Navigation.** Der klassische Menü-Editor unter Design → Menüs wird nicht angefasst, eine dort eingetragene CSS-Klasse hat also keine Wirkung.

Zwei weitere Vorbehalte. Das Einhängen bildet das Markup des Core-Blocks Navigation nach, eine künftige WordPress-Version könnte dieses Markup also ändern und eine Anpassung nötig machen. Und die Handbuchliste wird pro Person gebaut, weil sie davon abhängt, wer was lesen darf. Genau darum kann sie kein statisches Menü sein, das du von Hand pflegst.

## Handbuch-Navigation (`living-handbook/navigation`)

![](_attachments/handbook-navigation-en.png)

Der Seitenbaum des aktuellen Handbuchs, als in sich geschlossene, einklappbare Liste, vom Plugin gestaltet. Ein weiteres Plugin ist nicht nötig. Die Titelzeile hat dieselbe Form wie jede Zeile mit Unterseiten: links ein Umschalt-Button, daneben der Handbuchname als gewöhnlicher Link auf die Einstiegsseite des Handbuchs. Es ist kein natives `<details>`-Element; der Umschalt-Button klappt die ganze Navigation auf oder zu, im geschlossenen Zustand trägt sie die Klasse `.living-handbook-nav.is-collapsed`. Auf dem Desktop verhält sie sich gleich wie auf schmalen Bildschirmen (dort startet sie eingeklappt). Die erste Ebene ist unter dem Titel eingerückt wie jede weitere Ebene. Der Baum ist auf das aktuelle Handbuch begrenzt und listet nie Seiten eines anderen, er wird bei jedem Aufruf frisch gebaut, und die aktuelle Seite wird automatisch markiert.

**Einstellungen:** *Darstellung* wählt zwischen **Menü** (der ganze Baum ist zu sehen, nichts klappt ein) und **Akkordeon** (jeder Zweig mit Kindern klappt ein; der Zweig zur aktuellen Seite startet offen, der Rest geschlossen, und ein Schalter links am Zweig öffnet oder schließt ihn).

**Rendert auf:** Einzelseiten, Einstiegsseiten und Lernpfaden. Auf einem Lernpfad zeigt sie den Baum seines Handbuchs, in dem die Lektionen stehen, und markiert keine Seite als aktuell, weil der Pfad keine der Seiten ist.

## Handbuch-Abzeichen (`living-handbook/badges`)

![](_attachments/handbook-badges-en.png)

Die Abzeichenzeile einer Einzelseite: Seitentyp, Thema und Zielgruppe.

**Rendert auf:** nur auf Einzelseiten.

## Inhaltsverzeichnis (`living-handbook/toc`)

![](_attachments/table-of-contents-en.png)

Ein Inhaltsverzeichnis der aktuellen Seite. Der Block gibt einen leeren, versteckten Behälter aus; ein kleines Skript füllt ihn aus den Überschriften des Inhalts, bis zur eingestellten Tiefe, und hebt beim Scrollen den aktuellen Abschnitt hervor. Ein Klick auf einen Eintrag springt zur Überschrift und setzt den Tastaturfokus dorthin, damit Menschen an Tastatur und Screenreader beim Abschnitt landen und nicht wieder zuoberst. Hat die Seite keine Überschriften innerhalb der Tiefe, bleibt der Behälter versteckt.

**Einstellungen:** *Platzierung* (Desktop oder Mobil) und *Überschriftentiefe* (H1 bis H6). Eine einzelne Seite kann die Tiefe in ihrer Metabox „Handbuch-Wartung" übersteuern.

Die Templates setzen zwei Instanzen: eine klebende für den Desktop in der Seitenspalte und eine mobile über dem Inhalt. CSS zeigt nur die, die zum Bildschirm passt, du musst dich also nicht entscheiden.

**Rendert auf:** nur auf Einzelseiten.

## Handbuch-Feedback (`living-handbook/feedback`)

![](_attachments/handbook-feedback-en.png)

Die Frage „War das hilfreich?" mit den Buttons Ja und Nein. Standardmäßig zählt eine Stimme pro Person und Seite, und nur Personen, die diese Seite lesen dürfen, stimmen ab; die Buttons erscheinen dann nur für Angemeldete. Ist in den Einstellungen **Öffentliches Feedback** eingeschaltet, sehen die Buttons auch abgemeldete Besuchende auf öffentlichen Seiten. Solche Stimmen speichern nichts Persönliches (kein Cookie, keine IP) und haben deshalb keine Begrenzung auf eine Stimme. Das Wartungs-Dashboard zeigt die Summen.

**Rendert auf:** nur auf Einzelseiten.

## Handbuch-Seitenmetadaten (`living-handbook/pagemeta`)

![](_attachments/handbook-page-meta-en.png)

Der Metadaten-Footer einer Einzelseite: erstellt, zuletzt geändert, zuletzt geprüft und die verantwortliche Rolle, jeweils mit der Person (Avatar und Name), wo eine zugewiesen ist. Die Zeile der Rolle fehlt, solange die Taxonomie Verantwortung ausgeschaltet ist (`living_handbook_enabled_taxonomies`); die Begriffe bleiben an der Seite. Das Prüfdatum trägt ein Aktualitäts-Abzeichen mit einem von vier Zuständen:

| Abzeichen | Bedeutung |
| --- | --- |
| **Geprüft** | Die letzte Prüfung liegt innerhalb des Prüfintervalls der Seite. |
| **Prüfung fällig** | Das Intervall ist abgelaufen. |
| **Prüfung überfällig** | Das doppelte Intervall ist abgelaufen, der Eskalationszustand. |
| **Nicht geprüft** | Die Seite hat kein Prüfdatum oder kein Prüfintervall. Bewusst neutral gefärbt statt alarmierend, denn eine Seite, die noch niemand angeschaut hat, ist nicht veraltet; ihr Punkt ist ein leerer Kreis statt eines gefüllten, die Farbe ist `--lh-none`. |

**Einstellungen:** *Personen anzeigen* schaltet Avatar und Name um.

**Rendert auf:** nur auf Einzelseiten.

## Mermaid-Diagramm (`living-handbook/mermaid`)

![](_attachments/mermaid-en.png)

Rendert ein Diagramm in [Mermaid](https://mermaid.js.org/)-Syntax, gezeichnet im Browser. Der Import erzeugt diesen Block automatisch aus einem ```` ```mermaid ````-Codeblock; du kannst ihn auch von Hand einfügen und den Diagrammtext hineinkopieren. Ein **Diagrammtitel** erscheint als Bildunterschrift, eine **Diagrammbeschreibung** wird zur Textalternative für Screenreader. Anders als die übrigen Blöcke ist er nicht an einen Zusammenhang gebunden und rendert überall, wo du ihn hinsetzt, auch mitten im Seiteninhalt.

## GitHub-Quellhinweis (`living-handbook/git-source-note`)

![](_attachments/github-source-notes-en.png)

Ein kurzer Hinweis, der eine Seite als auf GitHub gepflegt und automatisch aktualisiert kennzeichnet, mit einem Link zur Quelldatei auf GitHub daneben (die gespeicherte Raw-URL wird in die passende github.com/blob-URL gewandelt). Er erscheint nur auf einer Seite, deren Quelle GitHub ist; auf einer in WordPress gepflegten Seite rendert er nichts, du kannst ihn also einmal ins Einzelseiten-Template setzen und vergessen.

**Einstellungen:** der Hinweistext ist bearbeitbar.

## Handbuch-Schnellsuche (`living-handbook/search`)

Ein Suchfeld mit Vorschlägen beim Tippen für das aktuelle Handbuch. Während du tippst, listet es die passenden Seiten des Handbuchs als Links in einer Auswahl, du springst also direkt zu einer Seite, ohne die aktuelle zu verlassen. Die Ergebnisse sind auf das aktuelle Handbuch begrenzt und zugriffsgeprüft, sie zeigen also nie eine Seite, die du nicht lesen darfst.

Das ist nicht die Suchleiste: die grenzt die Ergebnisspalte ein, diese hier führt weg von der aktuellen Seite. Sie rendert überall dort, wo die Seite ihr Handbuch kennt, auf Einzelseiten, Einstiegsseiten und Lernpfaden.

Unter jedem Treffer steht der Satz, in dem die Wörter gefunden wurden, mit den Wörtern hervorgehoben. Das ist der Text der Seite rund um die Fundstelle, nicht ihr Textauszug: der wäre bei jeder Suche derselbe und sagte nichts darüber, warum diese Seite passt. Eine Seite, die nur über den Titel getroffen wurde, zeigt keinen Satz, weil es keinen gibt. Die Teile reisen als Text, nicht als Markup, und der Browser baut die `<mark>`-Elemente daraus; so wird der Inhalt einer Seite unterwegs nie als HTML gelesen.

**Einstellungen:** *Beschriftung anzeigen* samt Wortlaut und der Platzhaltertext. Farben, Rahmen, Schrift und Abstände kommen aus den Block-`supports`.

**Rendert auf:** Einzelseiten, Handbuch-Einstiegsseiten und Lernpfaden.

## Lektionen eines Lernpfads (`living-handbook/lessons`)

Die nummerierten Lektionen eines Lernpfads, mit Startknopf und, sobald etwas gelesen ist, dem Zähler und einem Haken neben dem Erledigten. Jeder Link trägt den Pfad als `?living_handbook_path_id=<id>` mit, und nur daraus weiß die nächste Seite, in welchem Pfad sie gelesen wird.

Die Liste wird für die lesende Person aufgelöst: eine Lektion, die gelöscht, in den Entwurf zurückgesetzt, in ein anderes Handbuch verschoben oder für diese Person nicht sichtbar ist, fällt aus Liste und Zähler. Zwei Personen können also unterschiedlich viele Lektionen sehen, und jede sieht einen Zähler über das, was sie tatsächlich hat.

**Rendert auf:** einem einzelnen Lernpfad. Sonst nirgends.

## Lernpfad-Leiste (`living-handbook/path-nav`)

Auf einer Handbuchseite, die aus einem Lernpfad geöffnet wurde: der Name des Pfads, «Lektion 3 von 9», und der Weg zur vorherigen und zur nächsten Lektion. Sie steht in der mitgelieferten Einzelseiten-Template zweimal, über dem Titel und seit 0.83.0 noch einmal unter dem Text (`{"position":"bottom"}`), damit der Weg weiter dort steht, wo die Lektion endet; die beiden Navigationsbereiche tragen verschiedene Namen. Sie rendert überhaupt nichts, solange nicht alles zutrifft: die Adresse nennt einen Pfad, dieser Pfad existiert, die lesende Person darf ihn sehen, und diese Seite ist für sie eine seiner Lektionen. Ein veraltetes oder geratenes `living_handbook_path_id` ergibt darum eine gewöhnliche Seite, keine Fehlermeldung. Einen Pfad im Entwurf sehen alle, die ihn bearbeiten dürfen: in der Vorschau eines Lernpfad-Entwurfs zeigen die Lektionen die Leiste, Lernende sehen Entwürfe nicht.

**Rendert auf:** Einzelseiten, die über einen Lernpfad geöffnet wurden.

## Vorherige und nächste Seite (`living-handbook/page-nav`)

Unter dem Text einer Handbuchseite: die Seite davor und die Seite danach in der Lesereihenfolge des Handbuchs. Die Lesereihenfolge ist die Navigation mit allen Zweigen geöffnet, von oben nach unten gelesen: Auf eine Seite folgt ihre erste Unterseite, dann ihre nächste Schwesterseite, dann die nächste Schwesterseite des nächsten Vorfahren, der eine hat. Innerhalb einer übergeordneten Seite gilt die Reihenfolge des Menüs und danach der Titel, wie in der Navigation.

`Frontend\PageNav` liest die Nachbarn nicht aus dem ganzen Seitenbaum, den der Navigations-Block auf derselben Seite eben erst aufgebaut hat. Die Klasse fragt nach der ersten Unterseite, nach den Schwesterseiten und, nur wo ein Zweig endet, nach den Schwesterseiten eines Vorfahren: einige Abfragen nach IDs unter einer übergeordneten Seite, unabhängig von der Größe des Handbuchs. Jede läuft durch die Zugriffsschicht, und jeder Nachbar wird mit `AccessController::can_view_post()` geprüft, bevor er verlinkt wird.

Der Block rendert nichts auf einer Seite ohne Nachbarn, auf einer Seite ohne Handbuch und solange die Seite als Lektion eines Lernpfads gelesen wird: Dort sagt die Lernpfad-Leiste, was als Nächstes kommt. Seit 0.83.0.

**Rendert auf:** Einzelseiten.

## Lernpfade dieses Handbuchs (`living-handbook/paths`)

Die Lernpfade des Handbuchs, dessen Einstiegsseite das ist, je mit der Anzahl Lektionen, die es für diese Person hat. Der Block steht zuoberst in der mitgelieferten Einstiegs-Template. Ein Lernpfad hat kein Archiv und steht in keiner Navigation, ohne diese Liste wäre er also nur erreichbar, wenn jemand seinen Link herumschickt. Ein Handbuch ohne Pfade rendert nichts.

**Rendert auf:** Handbuch-Einstiegsseiten.

## Es erscheint nichts?

Drei Ursachen erklären fast jede Meldung „der Block ist leer":

- **Die Seite hat kein Handbuch.** Der Zugriff ist bewusst fail-closed: eine Handbuchseite, die keinem Handbuch zugewiesen ist, ist im Frontend unsichtbar. Weise sie in der Editor-Seitenleiste zu.
- **Das Handbuch ist für dich nicht sichtbar.** Ein neues Handbuch steht standardmäßig auf „Alle Mitglieder (angemeldet)", ausgeloggt siehst du also nichts. Ändere das am Handbuch selbst (Handbuch → Handbücher → bearbeiten).
- **Der Block steht im falschen Zusammenhang.** Die meisten Blöcke rendern nur auf einer Einzelseite oder einer Einstiegsseite. Siehe „Rendert auf" oben.

## Woher die Styles und Skripte kommen

Jeder Block benennt seine eigenen Assets in seiner `block.json`: `style` und `viewScript` zeigen auf die gemeinsamen Frontend-Handles, `editorScript` auf das Editor-Bundle. WordPress lädt Stylesheet und Skript des Handbuchs dann genau dort, wo ein Block gerendert wird, und eine Seite ohne Blöcke des Plugins lädt nichts zusätzlich. Das ist wichtig für Blöcke, die außerhalb einer Handbuchseite stehen, in einem Kopfbereich, einem Fußbereich oder einem anderen Template-Teil: aus der aktuellen Query zu entscheiden, ob eine Seite „wie eine Handbuchansicht aussieht", erfasst diese nicht, und ein solcher Block käme so ohne Stile und ohne sein Skript heraus. Die beiden gemeinsamen Handles werden einmal auf `init` registriert, mit ihren REST-Endpunkten und übersetzten Beschriftungen am Handle statt an einer einzelnen Aufrufstelle.

## Die Blöcke gestalten

Alle Blöcke nutzen CSS-Custom-Properties und stabile Klassennamen, du kannst sie also umgestalten, ohne das Plugin anzufassen. Die vollständige Referenz, die `--lh-*`-Variablen, die Klassennamen pro Block, und was du der Barrierefreiheit zuliebe nicht entfernen solltest, steht in [anpassung.md](anpassung.md).

## Transport-Metadaten
* Seitentyp: Tool-Übersicht
* Zielgruppe: Technik
* Reihenfolge: 3
* Letzte Aktualisierung: 2026-10-27
