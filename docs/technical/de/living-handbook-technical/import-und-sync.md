# Import und GitHub-Sync

Wie Markdown ins Handbuch kommt und wie eine Seite aus einem GitHub-Repository synchron bleibt.

## Der Import-Bildschirm

Unter **Handbuch → Import** hat jede Quelle ihren eigenen Reiter, und alles, was diese Quelle braucht, steht darin: das Feld, ihre Optionen und ihr Import-Button. Nur die gewählte Quelle ist sichtbar. So wird ein eingefügter Entwurf nie übergangen, weil noch eine URL in einem anderen Feld steht, und es gibt immer nur einen Button. Ein kurzer Abschnitt „Wie der Import funktioniert" zuoberst erklärt die Einzelheiten bei Bedarf.

Die Quellen sind:

1. **Text einfügen**: einen Markdown-Entwurf einfügen, dann **Markdown importieren**.
2. **ZIP-Datei**: ein ZIP mit `.md`-Dateien hochladen, dann **ZIP importieren**. Das ZIP kann eine flache Sammlung von Dateien sein oder ein strukturiertes MkDocs-Projekt (siehe unten).
3. **GitHub**: eine GitHub-URL eingeben, dann **Von GitHub importieren**. Es funktioniert eine einzelne Datei wie ein ganzer Ordner:
   - eine Datei, entweder als `raw.githubusercontent.com`-URL oder als `github.com/.../blob/...`-URL (die Blob-URL wird automatisch in die Raw-Form gebracht);
   - ein Ordner, als `github.com/.../tree/...`-URL. Jede `.md`-Datei unter diesem Ordner wird importiert, Unterordner eingeschlossen, und die Ordnerstruktur wird zur Seitenhierarchie (siehe unten).
4. **Bündel**: ein Bündel hochladen, das auf einer anderen Seite mit dem Plugin exportiert wurde (siehe unten). Verlangt `edit_others_posts`, also Redaktion oder höher.
5. **App-Handbuch**: das eigene Handbuch der App, die mit dem Plugin ausgelieferte Kopie, mit einem Klick laden (siehe unten). Verlangt `edit_others_posts`, also Redaktion oder höher: der Reiter erscheint für alle, die importieren dürfen, aber das Laden selbst veröffentlicht ein ganzes Handbuch und weist geringere Rollen ab.

Seiten, die ohne Handbuch landen, lesen im Frontend nur Redaktion und Administration, denn der Zugriff ist fail-closed.

Als Ziel-Handbuch bietet der Bildschirm nur Handbücher an, die die importierende Person lesen darf, und `/import-github` und `/create` lehnen ein anderes mit „Du darfst nicht in dieses Handbuch importieren." ab: wer ein Handbuch nicht lesen darf, schreibt auch nicht hinein. Das gilt für jede Quelle, das App-Handbuch eingeschlossen. Der geplante Sync und WP-CLI laufen ohne Benutzer und sind davon ausgenommen (`AccessController::may_use_handbook()`).

**Wie die Umwandlung abläuft:** league/commonmark rendert das Markdown zu HTML, und die eigene Einfüge-Umwandlung von WordPress macht daraus bearbeitbare Blöcke. Ein ```` ```mermaid ````-Codeblock wird zu einem live gerenderten Mermaid-Block, aufklappbare `<details>`-Abschnitte werden zu Details-Blöcken, und Bilder aus einem `assets`-Ordner werden in die Mediathek übernommen. Sobald alle Seiten existieren, wendet ein gemeinsamer Nachbearbeiter die Transport-Metadaten an und löst übergeordnete Seiten und interne `.md`-Links auf, sowohl das Linkziel als auch den sichtbaren Linktext.

### Einen Ordner mit Unterordnern importieren

Ein Ordner-Import liest den ganzen Repository-Baum in **einer** Anfrage an die Git-Trees-API, nicht in einer Anfrage pro Ordner. Die nicht angemeldete GitHub-API erlaubt 60 Anfragen pro Stunde, ein Durchlauf mit einer Anfrage je Ordner ginge bei einem Doku-Repository jeder Größe mittendrin aus.

Die Ordnerstruktur wird zur Seitenhierarchie, und ein Ordner wird zu einer Seite:

- Ein Ordner mit einer **`index.md`** (ersatzweise **`README.md`**) wird durch diese Datei vertreten: sie wird die Seite des Ordners, alles andere im Ordner hängt darunter.
- Ein Ordner **ohne** beides bekommt eine Seite aus seinem Namen, mit dem Block Bereichs-Einträge, listet also auf, was darin steckt. Eine Ebene, die im Repository existiert, aber nicht im Handbuch, würde sonst ein Loch in der Navigation lassen.
- Die **`README.md` des Ordners, auf den du zeigst**, bleibt eine gewöhnliche Seite. Über ihr gibt es keine Ordnerseite, die sie ersetzen könnte.
- Ebenen, die nur als Pfadsegment existieren, werden aufgefüllt, `docs/one/two/three/page.md` ergibt also drei Ebenen und nicht eine.

Höchstens **200 Dateien** werden auf einmal importiert. Ist diese Grenze erreicht, oder ist das Repository zu groß, als dass GitHub seinen Baum in einem Stück zurückgibt, sagt die Ergebnisliste das; importiere die übrigen Unterordner einzeln.

**Ein Ordner-Import läuft in Durchgängen.** Eine einzelne Anfrage würde ein paar hundert Seiten nicht überstehen, der Import hört deshalb nach `IMPORT_BUDGET` Sekunden auf (20, gedeckelt auf 60 Prozent von `max_execution_time`, filterbar über `living_handbook_import_time_budget`), sichert den Rest seiner Arbeitsliste in einem Transient und antwortet mit einer Job-ID; der Import-Bildschirm fragt mit dieser ID nach, bis die Warteschlange leer ist. Er hört zwischen zwei Seiten auf, nie mitten in einer, und ein Job gehört der Person, die ihn gestartet hat.

Das Auflösen der internen Links ist die **zweite Phase desselben Jobs**, kein abschließender Schritt. Es läuft, wenn jede Seite des Imports existiert, und pausiert nach demselben Budget, mit der Meldung `phase: links`, damit der Bildschirm sagen kann, was er gerade tut. Solange noch Seiten angelegt werden, bleibt ein Link, dessen Ziel noch nicht existiert, unangetastet, statt zu Text zu werden; erst die Schlussphase entscheidet. Sonst behielte eine Seite, die vor ihrem Ziel importiert wurde, für immer einen toten Link, und ob ein Link überlebt, hinge von der Reihenfolge der Arbeitsliste ab.

**Das GitHub-Anfragekontingent** wird aus jeder API-Antwort gelesen (`X-RateLimit-Remaining`, `X-RateLimit-Reset`). Ist es aufgebraucht, hält der Import auf einer ganzen Seite an und meldet, wie viele Seiten er geschafft hat und wann die Grenze zurückgesetzt wird, statt weiterzumachen und auf jede verbleibende Seite einen Fehler zu schreiben. Die Antwort trägt `retry_after`, damit der Bildschirm aufhört nachzufragen. Ein erneut gestarteter Import aktualisiert die vorhandenen Seiten, statt sie zu verdoppeln. Diese Header kommen von `api.github.com`; der Raw-Datei-Host und der Archiv-Download haben eigene, undurchsichtige Grenzen und melden nichts, was ein weiterer Grund dafür ist, dass es den Archiv-Weg gibt.

Bei einem erneuten Import bestimmt wieder das Repository die Struktur, eine von Hand gesetzte übergeordnete Seite wird also zurückgesetzt. Das ist derselbe Handel wie beim Inhalt einer abgeglichenen Seite: für den Ordner-Import ist das Repository das Original.

**Reihenfolge.** Die Reihenfolge von Seiten und Bereichen kommt aus den Transport-Metadaten: Eine Seite mit einer Zeile `Reihenfolge` in ihrem Transport-Block (siehe unten) wird nach dieser Zahl einsortiert. Eine Seite ohne fällt auf ihre Position im Import zurück, die tief-zuletzt und alphabetisch ist, und steht immer hinter den nummerierten Seiten. Nummeriere also nur die Seiten, deren Reihenfolge zählt, halte die Zahlen klein (1, 2, 3), und lass den Rest. Die Reihenfolge eines Bereichs steht in seiner `README.md`; ein Bereichsordner ohne eine solche ordnet sich über den Rückfall ein.

Eine `index.md` oder `README.md`, die für einen Ordner steht, nimmt ihre Titelform vom **Ordnernamen**, nicht vom Dateinamen, die Bereichsseite bekommt also eine saubere URL statt `readme`.

**Bilder.** Ein Bild, das eine Seite über einen relativen Pfad referenziert (etwa `../assets/x.svg`), wird aus dem Repository geholt und in die Mediathek eingespielt, die gespeicherte Seite zeigt also auf die Mediathek-Kopie statt auf einen Pfad, der auf der Website ins 404 liefe. Das passiert beim Import und bei jedem späteren Sync; das Einspielen dedupliziert über Dateiname und Inhalt, ein gemeinsam genutztes Bild wird also einmal gespeichert und wiederverwendet. Eine absolute Bild-URL bleibt unangetastet.

## Dieselbe Quelle zweimal importieren

Ein erneuter Import derselben Quelle **aktualisiert die vorhandenen Seiten, statt Duplikate anzulegen**. Woran eine Seite erkannt wird, hängt vom Import ab:

- **ZIP- und MkDocs-Importe** werden über den gespeicherten Quellpfad zugeordnet. Hat eine Seite keinen Quellpfad, wird sie über die Titelform innerhalb des gewählten Handbuchs zugeordnet.
- **GitHub-Importe** werden über die Markdown-Quell-URL zugeordnet.
- **Ein eingefügter Entwurf legt immer eine neue Seite an.** Er trägt weder Quellpfad noch ausdrückliche Titelform, und eine vorhandene Seite still zu überschreiben, nur weil ein Titel passte, wäre schlimmer als ein Duplikat.

Wird eine Seite so aktualisiert, behält sie **Titelform und Veröffentlichungsstatus**, damit URLs stabil bleiben und eine veröffentlichte Seite nicht heimlich zum Entwurf zurückfällt. Titel, Inhalt und übergeordnete Seite kommen frisch aus der Quelle.

## Ein Handbuch exportieren

Unter **Handbuch → Export** kann jede Person mit `edit_others_posts` (Redaktion oder höher) ein Handbuch, das sie lesen darf, **als Bündel exportieren**; andere stehen nicht zur Wahl, und ein trotzdem übergebenes lehnt der Export mit 403 ab. Das Bündel ist ein einzelnes ZIP mit einer `manifest.json` und einem Ordner `media/`. Wähle zuerst das **Handbuch**; das zweite Feld führt dann dessen **Bereiche** auf (ein Bereich ist eine oberste Seite und wird zusammen mit ihren Unterseiten exportiert). Lass es auf *das ganze Handbuch*, um alles zu exportieren. Dann **Bündel exportieren**, und das ZIP wird heruntergeladen. Es ist selbsttragend und lässt sich deshalb auf eine andere Seite mit dem Plugin übertragen, ohne auf diese hier zurückzugreifen. Auch ein Bereichs-Bündel trägt die Konfiguration des Handbuchs mit, damit die Zielseite weiß, wohin die Seiten gehören. Einen Bereich, den die Person nicht sehen darf oder der im Papierkorb liegt, lehnt der Export mit 403 ab („Dieser Bereich kann nicht exportiert werden.“), statt auf das ganze Handbuch auszuweichen.

Das Bündel enthält die Konfiguration des Handbuchs (Sichtbarkeit und erlaubte Rollen), jede Seite als Abbild ihres Block-Markups samt Platz in der Hierarchie, die vier Einordnungs-Taxonomien, die Prüf-Metadaten und die referenzierten Medien. Es trägt bewusst **nicht** die Liste einzeln erlaubter Personen: Das sind E-Mail-Adressen, ein Bündel ist eine Datei, die heruntergeladen und weitergegeben wird, und die Zielseite hat ohnehin andere Benutzer. Ist ein Handbuch auf benannte Personen beschränkt, setze sie nach dem Import neu. Eine aus GitHub gespeiste Seite behält ihre Quell-URL und nimmt auf der Zielseite den Sync aus demselben Repository wieder auf. Lokale, seitenspezifische Daten bleiben draußen: Die Feedback-Zähler und der Sync-Status gehören der jeweiligen Seite.

**Lernpfade.** Das Bündel nimmt die Lernpfade des Handbuchs mit, in jedem Status (veröffentlicht, geplant, Entwurf, ausstehend, privat), im Manifest-Feld `paths`. Jeder Eintrag trägt `key` (`path:<slug>`, bei einer Kollision mit angehängtem `-<ID>`), `origin_id`, `title`, `slug`, `status`, `content`, `excerpt`, `lessons`, die Lektionen als geordnete Liste der Seiten-Keys des Bündels, und `media` wie bei einer Seite. Die `version` des Manifests bleibt 1; ältere Plugin-Versionen ignorieren `paths`. Beim Export des ganzen Handbuchs bleibt auch ein Pfad ohne Lektionen drin. Bei einem Bereichs-Export behält ein Pfad nur die Lektionen im Bereich, und ein Pfad ohne Lektion im Bereich fehlt im Bündel.

**Passwortgeschützte Seiten.** Eine Seite oder ein Lernpfad mit Passwort trägt im Bündel das Feld `password` mit dem Passwort im Klartext; ohne Passwort fehlt das Feld, wie in älteren Bündeln. Der geschützte Text steht ohnehin lesbar im Bündel, das Passwort macht die Datei also nicht schutzwürdiger, es erhält aber den Schutz auf der Zielseite. Ein Bündel ist damit so vertraulich zu behandeln wie die geschützten Seiten selbst: nicht weitergeben, wo diese nicht hingehören, und nach dem Import nicht herumliegen lassen.

**Was die exportierende Person nicht lesen darf, fehlt.** Der Bündel-Export lässt Seiten und Pfade weg, die der Filter `living_handbook_can_view_post` für die exportierende Person verbirgt, wie es der Website-Export auch tut.

## Ein Handbuch als statische Website exportieren

Derselbe Bildschirm bietet einen zweiten Export, für Leserinnen und Leser ganz ohne WordPress: **Als Website exportieren** baut ein ZIP aus reinen HTML-Dateien, das sich aus dem Dateisystem heraus öffnen lässt, ohne Server und ohne Netz. Wieder `edit_others_posts` und ein Handbuch, das die Person lesen darf, und der Bildschirm nennt die Folge beim Namen: eine statische Kopie trägt keine Zugriffsregeln mehr, wer die Datei hat, liest jede Seite darin.

Vier Entscheidungen sollte kennen, wer den Code liest (`Export/StaticSite.php`, `Export/SiteRenderer.php`):

- **Im Prozess gerendert, nicht über HTTP geholt.** Die naheliegende Umsetzung, ein `wp_remote_get()` je Seite, kommt als abgemeldeter Besucher an und exportiert bei einem fail-closed-Handbuch einen Ordner voller Seiten «kein Zugriff», technisch erfolgreich. Stattdessen wird hier gerendert, und jede Seite läuft durch `AccessController::can_view_post()` gegen die exportierende Person. Ein Export enthält damit genau das, was seine Urheberin lesen darf.
- **Durchgänge mit Zeitbudget.** Ein großes Handbuch passt nicht in eine Anfrage. Ein Durchgang rendert, bis `living_handbook_static_export_time_budget` aufgebraucht ist, schreibt das Fertige ins Archiv, sichert den Auftrag in einem Transient und meldet, was übrig ist; der Browser holt den nächsten. Ein Auftrag gehört der Person, die ihn gestartet hat. Die Auftrags-ID behält ihre Groß- und Kleinschreibung: der Transient-Name geht durch eine Datenbankspalte, die Schreibweise ignoriert, und durch einen Objekt-Cache, der sie nicht ignoriert; kleingeschrieben liest ein Durchgang einen veralteten Stand seines eigenen Auftrags.
- **Pfade statt URLs.** Jeder Link zwischen Seiten und jedes Bild wird auf einen relativen Pfad im ZIP umgeschrieben; die Datei einer Seite liegt am Slug-Pfad ihrer Vorfahren (`pflege/seiten-pruefen.html`), demselben Schlüssel, den schon der Bündel-Export benutzt. Links nach draußen bleiben absolut, mit Absicht.
- **Eine Suche ohne Server.** Der Index ist eine JavaScript-Datei, die eine globale Variable setzt, kein JSON, das eine Seite nachladen müsste: ein über `file://` geöffnetes Dokument ist in den meisten Browsern seine eigene Herkunft und darf die Datei daneben nicht lesen. Das Inhaltsverzeichnis entsteht serverseitig aus den Überschriften-Ankern, nicht im Browser aus dem DOM. Neben den Seiten und ihren Bildern enthält das ZIP `index.html`, `README.txt` und unter `assets/` das Stylesheet `style.css`, den Index `search-index.js`, das eigene Skript des Exports `site.js` (aus `assets/js/static-site.js` mitgeliefert), daneben `site-strings.js`, das dessen übersetzte Beschriftungen als `LH_STRINGS` setzt, und `frontend.js`.

- **Die Gestaltung wird gewählt, nicht festgelegt.** In einem ZIP gibt es kein Theme, also bringt der Export ein kleines eigenes Layout mit und dazu einen Satz Farben, der auf dem Bildschirm gewählt wird: die Einstellungen der Website, ein neutrales Hell, ein Dunkel oder eine Papier-Variante fürs Drucken. Jede besteht aus einer Handvoll `--lh-user-*`-Eigenschaften, mehr braucht es nicht, weil das Stylesheet des Plugins jede Farbe über diese Kette liest; `living_handbook_static_export_themes` ergänzt eine eigene. Jede Gestaltung trägt dieselben Druckregeln, damit eine gedruckte Seite ein Dokument ergibt und nicht das Abbild einer Website.
- **Zwei Dinge aus dem Frontend übernommen.** Mermaid-Diagramme stehen als `<pre class="mermaid">` ohnehin im exportierten Markup, also liefert der Export `mermaid.min.js` und sein Ansichts-Skript mit und zeichnet sie; die Bibliothek ist 3,5 MB groß, reist nur mit, wenn tatsächlich ein Diagramm vorkommt, und wird nur auf den Seiten geladen, die eins haben. Und `frontend.js` wird unverändert mitgeliefert, mit der Klasse `living-handbook-page` an der Seite und den drei Beschriftungen für die Vergrößerung, damit Bilder und Diagramme sich per Klick vergrößern wie auf der Website. Seine Such-, Filter- und Feedback-Teile finden hier keine Elemente und tun nichts, weshalb keine zweite Umsetzung desselben Verhaltens geschrieben wurde.

- **Die Seite ist das Vorbild, kein hier erfundenes Layout.** Der Export baut seine Seite nicht selbst zusammen, sondern folgt dem, was der Website-Editor sagt: er rendert `living-handbook//single-living_handbook_page`, die bearbeitete Fassung, wenn es eine gibt, und zwar innerhalb einer echten Einzelseiten-Abfrage: die halben Blöcke fragen `is_singular()` oder lesen den aktuellen Beitrag und geben außerhalb einer Abfrage stillschweigend gar nichts zurück. Was nicht mitreisen kann, wird vorher aus dem Markup geschnitten statt gerendert und versteckt: die Template-Teile für Kopf und Fuß des Themes, die Feedback-Frage, die Kommentare und die Schnellsuche. Der Inhaltsverzeichnis-Block wird beim Export aus den Überschriften-Ankern gefüllt, damit er ohne JavaScript und auf Papier funktioniert, und die Personen fallen aus dem Metadaten-Footer.
- **Das Stylesheet ist das der Website.** `wp_get_global_stylesheet()` liefert Palette, Schriften, Abstände und Layout-Regeln des Themes als `--wp--preset--*`-Eigenschaften, also genau das, worauf das Stylesheet des Plugins zurückfällt; das Kern-Blockstylesheet kommt mit, sonst sind zwei Spalten zwei gestapelte divs; und die Block-Supports, die die Style-Engine beim Rendern sammelt, werden je Seite eingesammelt und einmal geschrieben. Das Stylesheet nimmt Schriften und Bilder ins ZIP mit, nach `assets/site/`, und nur Dateien, die wirklich in wp-content, wp-includes oder im WordPress-Ordner liegen: Der Pfad wird mit `realpath()` aufgelöst, ein symbolischer Link führt also nicht hinaus, und auch die aufgelöste Datei muss eine Schrift oder ein Bild sein. Alles andere, was ein `url()` nennt, behält seine Adresse. So kommen die Schriften des Themes bei einer Leserin ohne Netz an.

Weggelassen, jedes mit Grund: Kommentare und die Frage «War das hilfreich?» brauchen einen Server, die Facettenfilter brauchen Abfragen, und Namen und Profilbilder fallen aus dem Footer, weil die Datei das Haus verlässt.

## Ein Handbuch als Markdown exportieren

Der dritte Export unter **Handbuch → Export**, **Als Markdown exportieren** (`Export\MarkdownExport`), schreibt ein Handbuch oder einen Bereich als ZIP, das der Markdown-Import wieder einliest. Recht und Auswahl sind die des Bündels (`HandbookExport::target()` und `export_set()`): `edit_others_posts`, ein Handbuch, das die Person lesen darf, und davon jede Seite, die sie sehen darf. Seiten mit Passwort fehlen, ihre Unterseiten rücken zum nächsten exportierten Vorfahren auf.

Aufbau des ZIP, unter einem Ordner mit der Titelform des Handbuchs (beim Bereich mit angehängter Titelform des Bereichs):

- `mkdocs.yml` mit `site_name`, `docs_dir: docs` und `nav` in der Reihenfolge des Handbuchs (`menu_order`, dann Titel). Alle Zeichenketten stehen als JSON-Strings da, die YAML als Strings in doppelten Anführungszeichen liest.
- `docs/`: eine Seite mit Unterseiten wird ein Ordner mit `README.md`, jede andere eine `.md`-Datei. Der Dateiname kommt aus der Titelform, ASCII, eindeutig pro Ordner; `assets`, `readme` und `index` sind oben vergeben.
- `docs/assets/`: jede Datei aus dem Upload-Ordner, auf die eine Seite als Bild oder Link verweist, nach derselben Pfadprüfung wie beim Website-Export, mit eindeutigem Namen, denn der Import ordnet Bilder über den Dateinamen zu.
- `EXPORT.txt`: Handbuch, Datum, Plugin-Version, wie der Import geht, und was fehlt: weggelassene Blöcke pro Seite, Seiten mit Passwort, die GitHub-Quelle synchronisierter Seiten. Als `.txt`, damit ein Import ohne `mkdocs.yml` sie nicht als Seite anlegt.

Jede Seite beginnt mit `# Titel` und endet mit dem Block `## Transport-Metadaten`: Seitentyp, Slug, Verantwortliche Rolle, Thema (nur das erste, der Import kennt eines), Zielgruppe, Eltern-Seite (`oberste Ebene` oben), Reihenfolge, Textauszug, Letzte Aktualisierung, Letzte Prüfung, Prüfintervall. Die Bezeichnungen sind deutsch, wie der Import sie liest. Leere Zeilen fehlen.

Den Text schreibt `Export\MarkdownWriter` aus dem HTML der Blöcke (`render_block()` je Block, nicht `the_content`, damit kein Filter dazwischen schreibt). Er maskiert Text, den Markdown als Syntax läse, behält `<details>` mit `<summary>`, schreibt Zeilenumbrüche als Backslash, Tabellen als Pipe-Tabellen und Code als Fence. Ein Mermaid-Block wird zum Fence `mermaid`, die übrigen Blöcke des Plugins fallen weg und stehen in `EXPORT.txt`. Ein Link auf eine andere exportierte Seite wird zum relativen `.md`-Pfad mit Anker, den der Nachbearbeiter des Imports wieder auf die Seite richtet.

Der Roundtrip ist im Test festgehalten: Export, `read_zip()`, `MkDocsImport::build_specs()`, Anlegen jeder Seite wie auf dem Import-Bildschirm, Nachbearbeiten. Titel, Gliederung, Reihenfolge, Titelform, Einordnung, Prüfdaten, Textauszug, Text, Bild und Link kommen gleich zurück. Was nicht zurückkommt: der Status (der Import legt Entwürfe an), Gestaltung und Blöcke des Plugins außer Mermaid, Lernpfade, und Dateien außer Bildern, denn der ZIP-Import nimmt nur Bilder in die Mediathek.

## Ein Bündel importieren

Auf dem Import-Bildschirm nimmt der Reiter **Bündel** eine Datei entgegen, die auf einer anderen Seite exportiert wurde. Lade das ZIP hoch und wähle, was passieren soll, wenn eine Seite schon existiert:

- **Überspringen** (Standard): vorhandene Seiten bleiben vollständig unangetastet, nur neue werden angelegt.
- **Aktualisieren**: Titel, Inhalt, Struktur und Terms einer passenden Seite werden aus dem Bündel aufgefrischt.
- **Immer neu anlegen**: jede Seite im Bündel wird zu einer neuen Seite, nützlich zum Klonen in ein zweites Handbuch.

Eine Seite wird über die Herkunfts-ID erkannt, mit der sie exportiert wurde, danach über ihren Bündel-Schlüssel, danach über die Titelform innerhalb des Ziel-Handbuchs. Zwei Regeln gelten unabhängig von deiner Wahl: Eine Seite mit dem Merkmal **geschützt** (`_living_handbook_import_protected`) wird nie überschrieben, und **es wird nie etwas gelöscht**: Eine Seite, die es hier gibt, im Bündel aber fehlt, bleibt einfach bestehen. Was die Suche findet, wird nur geändert, wenn die importierende Person es bearbeiten darf (`edit_post`; ohne angemeldete Person, etwa unter WP-CLI, importiert die Website selbst): Eine Seite oder ein Lernpfad, den sie nicht bearbeiten darf, wird unabhängig von der Laufregel weder aktualisiert noch als übergeordnete Seite oder Lektion verwendet, und der Bericht zählt ihn. Ein Import als gewöhnliche Seiten (siehe unten) hat kein Handbuch, in dem er suchen könnte; er findet seine früheren Seiten unter den Seiten der Website nur über Herkunfts-ID und Bündel-Schlüssel, nie über die Titelform, die auf jede beliebige Seite passen würde.

Beim Aktualisieren bleibt die eigene Pflege dieser Seite erhalten: Die Feedback-Zähler sowie Prüfdatum, Prüfintervall und Prüfer bleiben so, wie sie hier sind, denn das ist lokale Pflege. Eine vom Import neu angelegte Seite übernimmt diese Werte dagegen aus dem Bündel. Das Passwort einer Seite oder eines Lernpfads (`password`) wird dagegen beim Anlegen wie beim Aktualisieren gesetzt, damit eine geschützte Seite auf der Zielseite nicht offen steht; ein Eintrag ohne Feld, etwa aus einem älteren Bündel, lässt ein hier gesetztes Passwort unverändert.

**Importieren nach** entscheidet, wo die Seiten landen. Standardmäßig geht das Bündel in sein eigenes Handbuch, jenes, aus dem es exportiert wurde; existiert es hier noch nicht, wird es angelegt. Wähle stattdessen ein vorhandenes Handbuch, um die Seiten dort abzulegen; dieses behält seine eigene Zugriffs-Konfiguration.

Wird das Handbuch neu angelegt, bekommt es die Sichtbarkeit **Mitglieder**, auch wenn das Bündel „öffentlich" sagt. So kann ein Import nie unbemerkt Inhalte veröffentlichen; hebe sie danach von Hand an. Ein vorhandenes Handbuch behält seine eigene Zugriffs-Konfiguration. Das Bündel trägt keine Liste erlaubter Personen (siehe den Export oben), es wird also niemand zugeordnet und niemand eingetragen; ein älteres Bündel, das eine solche Liste noch enthält, wird gemeldet, nicht angewendet. Die eine Person, die ein Bündel nennt, ist die **prüfende Person** jeder Seite, geschrieben als Benutzername (oder als das, was `living_handbook_export_user_identifier` zurückgibt, siehe [hooks.md](hooks.md)) und hier über die E-Mail-Adresse nachgeschlagen, wenn der Wert eine ist, sonst über den Benutzernamen. Sie wird nur bei Seiten gesetzt, die der Import neu anlegt; eine prüfende Person ohne Konto hier bleibt ohne Meldung leer. Sind die Seiten drin, werden interne Links zwischen ihnen auf die neuen Seiten gerichtet, und aus GitHub gespeiste Seiten nehmen den Sync aus ihrem Repository wieder auf.

Die Lernpfade des Bündels werden mit importiert, ihre Lektionen auf die importierten Seiten gerichtet. Ein Pfad wird wiedererkannt wie eine Seite, über die Herkunfts-ID, dann den Bündel-Schlüssel, dann die Titelform, und es gelten dieselben Regeln: überspringen, aktualisieren oder immer neu anlegen; ein geschützter Pfad wird nie überschrieben. Eine Lektion, deren Seite das Bündel nicht enthält, fällt weg, mit einem Hinweis im Bericht. Ist das Lernpfad-Modul auf dieser Seite aus, werden die Pfade trotzdem angelegt; sie erscheinen, sobald das Modul eingeschaltet wird.

Ein kurzer Bericht oben auf dem Bildschirm nennt, wie viele Seiten angelegt, aktualisiert, übersprungen oder geschützt wurden und wie viele er nicht anfassen durfte, getrennt davon dasselbe für die Lernpfade, und führt auf, was sich nicht zuordnen ließ.

Der Bericht nennt auch die Plugin-Version, mit der das Bündel entstand (`plugin_version` im Manifest), sofern sie wie eine Versionsnummer aussieht. Die eingespielten Dateien hängen danach an der ersten importierten Seite, die sie zeigt; eine Datei, die schon an einer anderen Seite hängt, behält diese. Ist das Ziel-Handbuch nicht öffentlich, liegen sie damit im Schutzordner (siehe [dateischutz.md](dateischutz.md)).

Der Import verlangt `edit_others_posts`, also Redaktion oder höher, und ein Ziel, das die Person lesen darf. Unter **Importieren nach** stehen nur solche Handbücher zur Wahl. Ein Bündel, dessen eigenes Handbuch hier schon existiert und für die Person nicht lesbar ist, wird mit „Du darfst nicht in dieses Handbuch importieren." abgelehnt, bevor eine Seite angefasst wird; ein Update würde sonst Seiten überschreiben, die sie nicht sehen darf. Ein Bündel ist eine Datei von einer anderen Seite, sein Inhalt gilt deshalb als fremd und wird beim Einlesen gereinigt, genau wie beim Markdown-Import und beim GitHub-Sync: Skripte, Event-Handler und unsichere URLs werden entfernt. Die Reinigung läuft Block für Block, die Blockstruktur bleibt also unangetastet. Auch Medien werden gereinigt, SVG eingeschlossen. Trotzdem bringt ein Bündel Inhalte mit, die jemand anderes geschrieben hat, es lohnt sich also, sie vor dem Veröffentlichen zu lesen.

## Ein Bündel als normale WordPress-Seiten importieren

Ein Bündel lässt sich auch als gewöhnliche WordPress-Seiten einlesen statt als Handbuchseiten, wenn der Inhalt das Handbuch verlassen soll. Solche Seiten werden **immer als Entwurf** angelegt. Es fallen weg: Handbuch, Zugriffsregel, Navigation, Inhaltsverzeichnis, Badges und Prüfdaten. Es kommen mit: Text, Bilder, Diagramme und die Struktur, also übergeordnete Seite und Reihenfolge. Lernpfade werden auf diesem Weg nicht importiert.

Die Laufregeln gelten auch hier: Ein späterer Lauf findet die Seiten, die er angelegt hat, über Herkunfts-ID und Bündel-Schlüssel wieder, nie über die Titelform, und überspringt oder aktualisiert sie, statt neue Entwürfe anzulegen.

## Bestehende WordPress-Seiten ins Handbuch verschieben

Eine gewöhnliche WordPress-Seite muss nicht neu geschrieben werden. Wähle sie in der Seitenliste unter **Seiten** aus, nimm die Mehrfachaktion **In ein Handbuch verschieben…** und daneben das Ziel-Handbuch; angeboten und angenommen werden nur Handbücher, die du lesen darfst. Unterseiten kommen mit, und die alte Adresse leitet mit 301 auf die neue um, bestehende Links laufen also nicht ins Leere. Die verschobenen Seiten kommen als **Nicht geprüft** an: Prüfdatum und Prüfintervall setzt du danach in der Meta-Box **Handbuch-Wartung**.

## Das App-Handbuch

Das Plugin bringt vier Handbücher mit: das **Benutzerhandbuch** auf Deutsch und Englisch, die Dokumentation für alle, die ein Handbuch schreiben und lesen, und die **technische Dokumentation** auf Deutsch und Englisch, für alle, die das Plugin installieren, gestalten oder erweitern. Alle vier sind als Living Handbook geschrieben, also zugleich ein erstes Beispiel für eines. Sie **werden mit dem Plugin ausgeliefert**, als Markdown unter `docs/user/de/`, `docs/user/en/`, `docs/technical/de/` und `docs/technical/en/`, und der Reiter **App-Handbuch** importiert sie von dort. Das Ausliefern heißt: es passt immer zur installierten Version, und keine Installation hängt davon ab, dass ein Repository erreichbar bleibt. Das Markdown wird in einem öffentlichen Repository geschrieben und beim Build ins Plugin kopiert, es hat also weiterhin eine Bearbeitungsquelle; es reist nur mit dem Release mit. Ein erneutes Laden nach einem Plugin-Update frischt die Seiten auf.

**Ein erneutes Laden aktualisiert und legt an, es löscht nie.** `FolderImport::import_local_folder()` findet die Seite jeder Datei über ihren gespeicherten Quellpfad (`_living_handbook_source_path`) im Ziel-Handbuch wieder und schreibt sie neu, sofern sie mit **Verbindung zur Quelle** geladen wurde (siehe unten), und legt für eine Datei, die es nicht findet, eine Seite an. Eine Seite, deren Markdown-Datei in einer späteren Version entfernt oder umbenannt wurde, bleibt im Handbuch stehen, veröffentlicht, mit ihrem alten Inhalt und ihrem Platz im Baum. Die Ergebnisliste eines Ladevorgangs nennt solche Waisen, Seiten des Ziel-Handbuchs, die nicht mehr zum mitgelieferten Handbuch gehören; gelöscht werden sie nicht, das geschieht von Hand über den Papierkorb. Der häufige Fall ist eine Umbenennung, weil Titelform und Quellpfad dem Dateinamen folgen.

Die Seiten werden von der Platte gelesen und ihre Bilder in die Mediathek eingespielt, genau wie der GitHub-Ordner-Import ein Repository behandelt. Der Inhalt wird als bereinigtes HTML gespeichert, die plugin-eigenen Blöcke (Bereichsliste, Feedback, Abzeichen) können diesen Weg also nicht mitgehen; sie werden im Text beschrieben, nicht eingebettet. Mermaid-Diagramme gehen mit.

Ein Fork, oder wer lieber den neuesten Stand direkt von GitHub zieht, richtet den Reiter über den Filter `living_handbook_app_handbook_url` (siehe [hooks.md](hooks.md)) auf ein Repository: jede tree-URL, die er zurückgibt, wird als GitHub-Ordner importiert statt der mitgelieferten Kopie. Der Filter gibt standardmäßig eine leere Zeichenkette zurück, was die mitgelieferte Kopie bedeutet. Nur dort, wo es nichts zu laden gibt, bei einem leeren Filter auf einem Source-Build ohne die Ordner unter `docs/`, werden der Reiter und der Einrichtungshinweis ausgeblendet, damit nie ein Button ins Leere führt.

Das App-Handbuch wird **sofort veröffentlicht** statt als Entwurf abgelegt: Es ist kuratierter Inhalt, und seine Sichtbarkeit im Frontend wird über das Handbuch geregelt, in das es geht. Steht dieses auf „Mitglieder", sehen es nur Angemeldete; öffentlich wird es erst, wenn du das Handbuch auf öffentlich stellst. Ein manueller GitHub-Import bleibt dagegen ein Entwurf, damit du die Seiten vor dem Veröffentlichen prüfen kannst.

**Welches Handbuch** wählt eines der vier. Mehrere in je ein eigenes Handbuch zu laden ist in Ordnung und genau das, was eine Website tut, die beide Sprachen will.

**Laden in** wählt das Handbuch, zu dem die Seiten gehören. Lege zuerst eines an, zum Beispiel „App-Handbuch", und stelle dort ein, wer es lesen darf.

**Verbindung zur Quelle** ist standardmäßig an: die Seiten sind im Editor gesperrt, und ein späteres Laden frischt sie auf, sie folgen also dem Plugin. Schalte sie aus, um die Seiten als gewöhnliche Handbuchseiten zu laden, frei bearbeitbar, was du willst, wenn du ein mitgeliefertes Handbuch als Ausgangspunkt für dein eigenes nimmst. Der Preis steht auf dem Bildschirm und gilt: eine gelöste Kopie wird nie mehr aufgefrischt und altert mit jedem Plugin-Update. Lädst du noch einmal in dasselbe Handbuch, findet der Import ihre Seiten über den Quellpfad wieder, lässt sie aber unangetastet und sagt das in der Ergebnisliste; eigene Änderungen an diesen Seiten überleben also. Wer die frische Fassung einer solchen Seite will, legt sie zuerst in den Papierkorb und lädt dann neu.

## Transport-Metadaten

Eine Seite kann einen Metadaten-Block tragen, der sie auf die Taxonomien und Prüffelder des Handbuchs abbildet. Der Block wird an der Überschrift `## Transport-Metadaten` oder, seit 0.83.0, `## Transport metadata` erkannt; alles darüber ist der Seiteninhalt, und die erste `# H1` wird zum Titel. Eine Markierung innerhalb eines Codeblocks gilt als Beispiel und wird übersprungen, und tritt die Markierung außerhalb von Code mehrfach auf, gewinnt das letzte Vorkommen. So kann eine Seite die Markierung in ihrer Dokumentation zitieren, ohne in zwei Teile zerschnitten zu werden.

Die Felder, eines pro Listenpunkt. Das Beispiel nutzt die deutschen Bezeichnungen. Seit 0.83.0 hat jedes Feld auch eine englische (`Page type`, `Responsible role`, `Topic`, `Audience`, `Handbook`, `Parent page`, `Order`, `Excerpt`, `Last reviewed`, `Review interval`), die auf jeder Website gelesen wird, unabhängig von deren Sprache; trägt ein Block für ein Feld beide, gewinnt die deutsche. Die Liste steht in `TransportBlock::LABELS`. Der Markdown-Export schreibt die deutschen Bezeichnungen, die jede Version liest:

```
## Transport-Metadaten
* Seitentyp: Anleitung
* Verantwortliche Rolle: Handbuch-Redaktion
* Thema: Applikation
* Zielgruppe: Alle Mitglieder, Technik
* Eltern-Seite: Übersicht
* Reihenfolge: 3
* Textauszug: Kurz erklärt.
* Letzte Prüfung: 2026-07-08
* Prüfintervall: 90 Tage
```

Hinweise:

- **Das Themenfeld akzeptiert `Thema`, `Bereich` oder `Themengebiet`.** Die Taxonomie heißt in der Oberfläche „Themen". `Thema` passt zu dieser Beschriftung und ist für neue Entwürfe zu bevorzugen; `Bereich` und das ältere `Themengebiet` halten vorhandene Entwürfe lauffähig, du musst also einen Bestand, der vor der Umbenennung geschrieben wurde, nicht anfassen. Trägt ein Entwurf mehrere, gewinnt `Thema`, danach `Bereich`.
- `Zielgruppe` ist eine kommagetrennte Liste.
- `Eltern-Seite` wird über den Titel zugeordnet, nachdem alle Seiten des Imports existieren, die übergeordnete Seite darf also später im selben Import auftauchen. Die gefundene Seite wird nur dann übergeordnete Seite, wenn die importierende Person sie bearbeiten darf (`edit_post`), dieselbe Regel, die der Import-Bildschirm für eine übergebene übergeordnete Seite anwendet; ohne angemeldete Person, etwa beim geplanten Sync oder unter WP-CLI, wird sie genommen, wie sie gefunden wurde.
- Platzhalter in eckigen Klammern wie `[Rolle]` oder `[JJJJ-MM-TT]` gelten als leer; `[ANNAHME: FAQ]` wird zu seinem Wert aufgelöst (`FAQ`).
- Das Handbuch, zu dem eine Seite gehört, lässt sich ebenfalls im Transport-Block setzen, mit `Handbuch`. Das übersteuert das auf dem Import-Bildschirm gewählte Ziel-Handbuch.

### Front Matter

Ab 0.83.0 wird auch ein YAML-Block am Dateianfang (`---` … `---`) gelesen (`Import\FrontMatter`); bis 0.82.0 wurde er entfernt und verworfen. `FrontMatter::split()` nimmt ihn vom Text, `parse()` liest nur flaches YAML (`schlüssel: wert`, Zeichenketten in Anführungszeichen, Listen als `[a, b]` und `- eintrag`; was unter einem Schlüssel eingerückt steht, wird übersprungen), darum braucht es keine YAML-Bibliothek. `as_transport()` schreibt das Gefundene als Zeilen eines Transport-Blocks. Die Schlüssel werden ohne Rücksicht auf Groß- und Kleinschreibung verglichen, `_` und `-` zählen als Leerzeichen, zuerst gegen die Bezeichnungen aus `TransportBlock::LABELS`, dann gegen die Namen anderer Werkzeuge (`FrontMatter::KEYS`: `type`, `owner`, `topics`, `categories`, `weight`, `sidebar position`, `nav order`, `description`, `summary`, `reviewed` und einige mehr). `TransportBlock::parse()` liest diese Zeilen wie jede andere, so gelten für Daten, Intervalle und Listen dieselben Regeln. Eine Liste zählt bei der Zielgruppe ganz, bei den übrigen Feldern mit ihrem ersten Eintrag.

`FrontMatter::merge()` füllt nur die Felder, die der Transport-Block leer lässt (`''`, `[]`, `0`): Eine Datei mit beidem wurde für dieses Plugin geschrieben, und ihren Transport-Block haben auch frühere Versionen importiert. `title` wird nur verwendet, wenn der Text keine Titelüberschrift hat. Wer vor 0.83.0 Dateien mit Front Matter synchronisiert hat, sieht beim nächsten Abgleich Felder gefüllt, die bis dahin leer blieben.

## Strukturierter Import aus MkDocs

Enthält das ZIP eine `mkdocs.yml`, ist deren `nav`-Abschnitt maßgeblich für die Struktur: Seitentitel, Reihenfolge und Eltern-Kind-Verschachtelung folgen der Navigation, und die `index.md` eines Abschnitts wird zur Seite dieses Abschnitts. So bleibt die Form einer Dokumentationsseite beim Import erhalten. Dafür wird die Bibliothek symfony/yaml gebraucht, die in `vendor/` mitgeliefert wird.

## GitHub-Sync (eine Seite synchron halten)

Jede Seite hat eine Quelle, einstellbar in der Box **Quelle** im Editor:

- **In WordPress gepflegt** (Standard): wird normal in WordPress bearbeitet.
- **Aus GitHub synchronisiert**: Die Seite trägt eine Markdown-Quell-URL. Beim Speichern, über den Button **Jetzt synchronisieren** und nach Zeitplan wird die Seite aus dem Repository geholt und neu zu HTML gerendert (vor dem Speichern durch `wp_kses` gefiltert). Ihr Inhaltseditor ist gesperrt, sie lässt sich also nicht von Hand bearbeiten. Die Seitenliste zeigt die Quelle in einer eigenen Spalte, und der Block „GitHub-Quellhinweis" markiert die öffentliche Seite als auf GitHub gepflegt.

### Eine synchronisierte Seite in eine WordPress-Seite wandeln

Eine aus GitHub synchronisierte Seite lässt sich lösen und in WordPress weiterpflegen. Stelle sie in der Box **Quelle** von **Aus GitHub synchronisiert** auf **In WordPress gepflegt** und speichere. Der aktuelle Inhalt bleibt genau so erhalten, der Hintergrund-Sync fasst die Seite nicht mehr an, der Inhaltseditor ist wieder frei, und der „GitHub-Quellhinweis" erscheint nicht mehr auf der öffentlichen Seite. Es wird nichts erneut geholt, die Seite fällt beim nächsten Sync also nicht zurück. In der Praxis ist der Schritt einseitig: um zurückzukehren, stellst du die Quelle wieder auf GitHub und trägst die Markdown-Quell-URL erneut ein, der nächste Sync überschreibt die Seite dann mit der Repository-Fassung.

### Wie der Sync von Änderungen erfährt

Es gibt keinen Webhook. WordPress holt aktiv: beim Speichern, auf Zuruf (Jetzt synchronisieren) und nach einem Hintergrund-Zeitplan (WordPress-Cron, der bei Seitenaufrufen auslöst). Den Zeitplan stellst du unter **Handbuch → Einstellungen** ein: aus, stündlich, zweimal täglich, täglich oder wöchentlich (der Standard bei einer neuen Installation). „Aus" synchronisiert weiterhin beim Speichern und über „Jetzt synchronisieren".

Ein großes Handbuch wird in Teilmengen synchronisiert statt auf einmal, eine einzelne Anfrage muss also nie jede Seite holen.

Am Ende jedes vollständigen Durchgangs fragt `HandbookVersion::refresh_tags()` für jedes Handbuch, dessen Ausgabe aus dem GitHub-Tag kommt, nach den Tags des gewählten Repositorys (`GET /repos/{owner}/{repo}/tags?per_page=100`, eine Anfrage pro Handbuch). Folgen dessen Seiten selbst einem Versions-Tag, steht er in ihrer Rohadresse, und es wird nicht gefragt. Nach den Seiten, nicht davor: so beginnt der Inhalt eines neuen Tags seine Ausgabe bei 0.

Das Holen beim Speichern läuft innerhalb der Speicher-Anfrage: Beim Speichern einer aus GitHub synchronisierten Seite wird die Quelle geholt und neu gerendert, bevor das Speichern zurückkehrt, der neue Inhalt ist also sofort sichtbar. Der Preis dafür ist, dass das Speichern auf den Netzwerk-Umlauf zu GitHub wartet. Bei normalen Seitengrößen fällt das nicht auf; nur wenn eine Quelle ungewöhnlich groß oder das Netz sehr langsam wäre, könnte sich ein Speichern zäh anfühlen. Dieses Holen in ein Hintergrund-Ereignis zu verlegen (das Speichern kehrte sofort zurück, der Inhalt aktualisierte sich einen Moment später) ist als mögliche künftige Änderung vermerkt; heute ist es nicht so, weil es das Verhalten „geholt, wenn du speicherst" bräche, das den Editor den geholten Inhalt sofort zeigen lässt.

### Wenn ein Sync fehlschlägt

Ein fehlgeschlagenes Holen wird an der Seite vermerkt und markiert. Ein Hinweis auf den Handbuch-Bildschirmen nennt, wie viele Seiten nicht synchronisiert werden konnten; öffne eine Seite und schau in der Quelle-Box unter „Letzter Sync" nach dem Grund (ein Rate-Limit, ein HTTP-Fehler, ein nicht erreichbarer Host). Die Seite behält ihren bisherigen Inhalt, ein fehlgeschlagener Sync leert also nie eine Seite.

### Öffentliche und private Repositories

Der Live-Sync holt das rohe Markdown über HTTP, funktioniert also bei öffentlichen Repositories. Für ein privates Repository importierst du stattdessen aus einem ZIP-Export (die MkDocs-Struktur bleibt erhalten), statt einen Zugriffs-Token zu hinterlegen.

Aus Sicherheitsgründen muss die Quell-URL über https auf einen erlaubten Host zeigen (standardmäßig `raw.githubusercontent.com`), damit niemand den Server auf eine interne Adresse richten kann. Die Liste erweiterst du mit dem Filter `living_handbook_sync_allowed_hosts`, siehe [hooks.md](hooks.md).

## Was das Plugin wohin sendet

Nur das, was du abrufen lässt, von GitHub. Eine `github.com`-URL wird nur zerlegt, nie abgerufen: Import und Sync lesen Dateien von `raw.githubusercontent.com`, eine Ordnerliste von der Git-Trees-API unter `api.github.com`, die Tags eines Repositorys für ein Handbuch, dessen Version dem Tag folgt, von derselben API, und bei einem Ordner mit mehr als etwa zwanzig Dateien das Repository-Archiv, dessen Adresse `api.github.com` liefert und das von `codeload.github.com` geladen wird. Gelesen wird ausschließlich von Adressen, die du selbst einträgst, und gesendet werden nur diese Adressen und einen User-Agent-Header. Nutzt du keine der Funktionen, geschieht nichts davon.

Die andere externe Anfrage kommt nicht aus dem Code des Plugins, sondern von WordPress: die Footer einer Seite (`living-handbook/pagemeta`) zeigt jede Person mit `get_avatar()`, und das lädt das Bild im Browser der Lesenden von Gravatar. Das Abschalten von **Avatare anzeigen** unter Einstellungen, Diskussion, oder von *Personen anzeigen (Avatar und Name)* im Block, entfernt sie. Die Readme führt beide Dienste unter *External services* auf, wie es das Plugin-Verzeichnis verlangt.

Die nicht angemeldete GitHub-API erlaubt etwa 60 Anfragen pro Stunde. Ein großer Ordner-Import kann daran stoßen; der Import meldet das klar, und du kannst es später erneut versuchen.

## Deinstallieren

Standardmäßig behält das Löschen des Plugins deine Inhalte und entfernt nur die eigenen Einstellungen und Caches des Plugins. Unter **Handbuch → Einstellungen** kannst du dich dafür entscheiden, alles zu entfernen, was das Plugin angelegt hat, einschließlich Handbuch-Seiten, Handbüchern, deren Metadaten, der angelegten Taxonomie-Begriffe und aller plugin-eigenen Templates, die du im Website-Editor bearbeitet hast. Die Option ist bewusst standardmäßig aus: Ein versehentliches Löschen soll dich nicht das Handbuch kosten. Auch mit ihr bleiben die Dateien der Mediathek stehen, die zu Handbuch-Seiten hochgeladen oder beim Import eingespielt wurden eingeschlossen; wer sie loswerden will, löscht sie in der Mediathek. Geschützte Dateien wandern vorher zurück in den normalen Upload-Ordner, ohne die Option bleiben sie gesperrt (siehe [dateischutz.md](dateischutz.md)). Was das Plugin an diesen Dateien vermerkt hat, damit ein erneuter Import ein unverändertes Bild wiederverwendet (`_living_handbook_import_file`, `_living_handbook_import_hash`), entfernt es dabei.

In einem Multisite-Netzwerk wird das Plugin in der Netzwerkverwaltung gelöscht, und `uninstall.php` geht über jede Website (`get_sites()`, `switch_to_blog()`). Es räumt eine Website nur auf, wenn sie die Option `living_handbook_db_version` trägt, die das Plugin beim ersten Lauf dort schreibt; eine Website, auf der es nie lief, bleibt unberührt. Jede Website folgt ihrer eigenen Einstellung, die eine behält also ihre Handbücher, während die andere alles entfernt. Eine Website, die gelöscht wird, während das Plugin dort läuft, wo gelöscht wird, nimmt ihre Tabelle der erfolglosen Suchen mit (Filter `wpmu_drop_tables`); eine Tabelle, die eine anderswo gelöschte Website zurücklässt, geht bei der Deinstallation, wenn es ihre Website nicht mehr gibt. In einem Testnetzwerk mit 50 Websites und rund 1000 Seiten, von denen ein Drittel alles entfernte, dauerte die Deinstallation unter 4 Sekunden; mit vielen großen Handbüchern auf „Alles entfernen“ kann sie an das PHP-Zeitlimit der Anfrage kommen, WP-CLI (`wp plugin uninstall living-handbook`) hat keines.

## Grenzen

- Der Ordner-Import erfasst Unterordner, aber höchstens 200 Dateien auf einmal. Ist die Grenze erreicht, importierst du die übrigen Unterordner einzeln.
- Ein ZIP wird innerhalb von Grenzen gelesen (höchstens 2000 Einträge, 5 MB pro Datei, 100 MB unkomprimiert insgesamt), ein präpariertes Archiv kann den Speicher des Servers also nicht erschöpfen. Eine Markdown-Datei, ein Bild oder eine `mkdocs.yml` über 5 MB wird weggelassen und im Hinweis des Imports genannt, oder in der Fehlermeldung, wenn kein Markdown übrig bleibt. Die unkomprimierte Gesamtgröße ist im Code über den Filter `living_handbook_zip_max_bytes` einstellbar (siehe [hooks.md](hooks.md)); die tatsächliche Obergrenze bleiben die PHP-Upload- und Speichergrenzen des Servers.
- Ein Handbuch-Bündel hat eigene, höhere Grenzen (höchstens 20000 Einträge, 1 GB unkomprimiert), weil es die PDFs und Videos seiner Seiten mitträgt. Beide sind über `living_handbook_bundle_max_entries` und `living_handbook_bundle_max_bytes` einstellbar. Eine einzelne Datei liest der Import nur bis zum Kleineren aus 128 MB und einem Viertel des freien Speichers (`living_handbook_bundle_max_file_bytes`); eine größere nennt der Bericht.
- Die Transport-Markierung und ihre Feldbeschriftungen sind deutsch.
- Synchronisierter Inhalt wird als gerendertes HTML gespeichert, nicht als bearbeitbare Blöcke, weil ein Cron-Lauf keinen Browser hat, um HTML in Blöcke zu wandeln.
- MkDocs-Admonitions (`!!! note`, `??? tip`) werden in einen Zitatblock mit vorangestelltem Titel gewandelt, der Hinweis bleibt also abgesetzt, statt in losen Text zu zerfallen. Andere MkDocs-eigene Syntax fällt weiterhin auf reinen Text zurück: pymdownx-Tabs etwa gehören nicht zu GitHub Flavored Markdown, der Konverter versteht sie also nicht.
- In einem Multisite-Netzwerk hat jede Website ihre eigenen Handbücher; du importierst also in jede Website einzeln.

## Transport-Metadaten
* Seitentyp: Tool-Übersicht
* Zielgruppe: Technik
* Reihenfolge: 8
* Letzte Aktualisierung: 2026-11-10
