# Markdown importieren

Diese Anleitung übernimmt fertige Markdown-Texte als Seiten in dein Handbuch. Es gibt drei Quellen: eingefügter Text, eine ZIP-Datei mit Markdown-Dateien oder eine Adresse auf GitHub. Was Markdown und GitHub sind, erklärt die [Übersicht des Bereichs Inhalte](README.md).

<details>
<summary>Konzept: Was beim Import passiert</summary>

Der Import liest jede Markdown-Datei und baut daraus eine normale Handbuch-Seite. Die Seite lässt sich danach in WordPress bearbeiten wie jede andere. Überschriften, Listen, Bilder, Diagramme und aufklappbare Abschnitte bleiben erhalten. Links zwischen den Dateien werden zu Links zwischen den fertigen Seiten. Was genau übersteht, steht unter [Inhalte schreiben](inhalte-schreiben.md).

</details>

## Schritte

1. Öffne **Handbuch → Import**. Jede Quelle hat einen eigenen Reiter mit allem, was sie braucht.
2. Wähle den passenden Reiter:
   * **Text einfügen:** Füge einen Markdown-Text ein und klicke auf **Markdown importieren**. Daraus entsteht immer eine neue Seite.
   * **ZIP-Datei:** Lade eine ZIP-Datei mit Markdown-Dateien hoch und klicke auf **ZIP importieren**.
   * **GitHub:** Trage eine GitHub-Adresse ein und klicke auf **Von GitHub importieren**. Zeigt die Adresse auf eine einzelne Datei, entsteht eine Seite. Zeigt sie auf einen Ordner, werden alle Markdown-Dateien darin importiert, Unterordner eingeschlossen.
   * **Bündel:** Übernimm ein ganzes Handbuch von einer anderen Website, siehe [Handbuch umziehen](handbuch-umziehen.md).
   * **App-Handbuch:** Lade genau dieses Handbuch, siehe [App-Handbuch laden](../erste-schritte/app-handbuch-laden.md).
3. Wähle das **Ziel-Handbuch**, in das die Seiten gehören. Zur Wahl stehen die Handbücher, die du lesen darfst.
4. Starte den Import und lies die Ergebnisliste. Sie meldet, was angelegt wurde und wo etwas fehlte.
5. Prüfe die neuen Seiten und **veröffentliche** sie. Importierte Seiten sind zuerst unveröffentlichte Entwürfe. So geht nichts ungeprüft online. Einzige Ausnahme ist das App-Handbuch, es erscheint sofort.

![Die Import-Seite mit den Reitern (Text einfügen, ZIP-Datei, GitHub, Bündel, App-Handbuch), geöffnet ist der GitHub-Reiter mit dem Adressfeld.](../assets/import-github.webp)

## Aus Ordnern werden Bereiche

Beim Import eines ganzen Ordners wird die Ordnerstruktur zur Handbuch-Struktur. Jeder Unterordner wird ein Bereich. Jede Datei wird eine Seite in ihrem Bereich. Die Navigation entsteht so von selbst.

Jeder Bereich braucht dabei eine Startseite. Der Import löst das so:

* Liegt im Ordner eine Datei namens `index.md` oder `README.md`, wird sie die Startseite des Bereichs. Die übrigen Seiten des Ordners werden ihr untergeordnet.
* Liegt dort keine solche Datei, erzeugt der Import die Startseite selbst. Sie zeigt automatisch eine Liste aller Seiten des Bereichs.

Ein großer Ordner-Import passt nicht in einen einzigen Aufruf, darum arbeitet er in Etappen: Er importiert so viele Seiten, wie er in der zur Verfügung stehenden Zeit schafft, und macht dann von selbst weiter. Die Seiten erscheinen dabei laufend in der Ergebnisliste. Ganz am Schluss prüft er die Links zwischen den Seiten, denn ein Link lässt sich erst auflösen, wenn seine Zielseite existiert. Solange die Meldung „Links auf … werden geprüft“ läuft, ist der Import noch nicht fertig. Lass das Fenster offen, bis die Abschlussmeldung erscheint.

## Der Steckbrief am Dateiende: Transport-Metadaten

Zu jeder Handbuch-Seite gehören Angaben wie Seitentyp, Zielgruppe oder Prüfdatum. In WordPress trägst du sie in Felder ein. Eine Markdown-Datei hat diese Felder nicht. Darum darf jede Datei am Ende einen kurzen Steckbrief tragen. Er heißt **Transport-Metadaten**. Der Import liest ihn, füllt damit die Felder der Seite und entfernt ihn aus dem Text.

Der Steckbrief beginnt mit einer Überschrift der zweiten Ebene, die „Transport-Metadaten“ lautet. Die englische Überschrift „Transport metadata“ gilt genauso. Die Überschrift ist in diesen beiden Formen fest vorgegeben, in welcher Sprache die Website auch läuft. Ab dieser Überschrift zählt alles bis zum Dateiende als Steckbrief. Darunter steht eine Liste; jede Zeile ist freiwillig:

```markdown
* Seitentyp: Anleitung
* Verantwortliche Rolle: Handbuch-Redaktion
* Thema: Applikation
* Zielgruppe: Alle Mitglieder, Technik
* Eltern-Seite: Übersicht
* Reihenfolge: 2
* Textauszug: Kurz erklärt.
* Letzte Prüfung: 2026-07-08
* Prüfintervall: 90 Tage
```

Auch die Bezeichnungen der Zeilen sind fest vorgegeben. Jede gibt es auf Deutsch und auf Englisch, und der Import liest auf jeder Website beide:

| Deutsch | Englisch |
|---|---|
| Seitentyp | Page type |
| Verantwortliche Rolle | Responsible role |
| Thema | Topic |
| Zielgruppe | Audience |
| Handbuch | Handbook |
| Eltern-Seite | Parent page |
| Reihenfolge | Order |
| Textauszug | Excerpt |
| Letzte Prüfung | Last reviewed |
| Prüfintervall | Review interval |
| Slug | Slug |

Was dahinter steht, gehört dir: Begriffe in der Sprache deines Handbuchs, der Seitentitel der übergeordneten Seite, dein Textauszug. Die englischen Bezeichnungen brauchen Plugin-Version 0.83 oder neuer. Ein Export schreibt immer die deutschen, damit auch eine ältere Installation die Datei lesen kann.

**Wichtig:** Ab Plugin-Version 0.43 darf die Überschrift „Transport-Metadaten“ auch in Beispielen und Codeblöcken vorkommen. Der Import überspringt Codeblöcke und nimmt das letzte Vorkommen außerhalb davon. Ältere Versionen trennen dagegen am ersten Auftreten; dort schneidet ein zweites Vorkommen den Rest der Seite ab. Deshalb fehlt die Überschrift im Beispiel oben.

Drei Zeilen brauchen eine Erklärung:

* **Eltern-Seite** ordnet die Seite einer übergeordneten Seite zu. Genannt wird deren Titel. Die übergeordnete Seite darf im selben Import erst später drankommen, das Zuordnen passiert am Schluss. Die Zeile ordnet die Seite nur unter einer Seite ein, die du bearbeiten darfst.
* **Reihenfolge** bestimmt die Position im Menü. Kleine Zahlen stehen oben. Seiten ohne Zahl folgen dahinter, alphabetisch. Nummeriere also nur, was eine feste Position braucht.
* **Handbuch** darf zusätzlich ergänzt werden. Damit bestimmt die Datei ihr Ziel-Handbuch selbst und übersteuert die Auswahl auf der Import-Seite.

## Front Matter am Dateianfang

Viele Werkzeuge halten die Angaben einer Seite in einem Block ganz oben in der Datei fest, zwischen zwei Zeilen aus drei Strichen. MkDocs, Docusaurus, Hugo, Jekyll und Obsidian machen das so. Ab Plugin-Version 0.83 liest der Import auch diesen Block:

```markdown
---
title: Anmelden
description: Wie du das erste Mal ins System kommst.
sidebar_position: 2
tags: [Applikation]
audience: [Alle Mitglieder, Technik]
last_reviewed: 2026-07-08
---
```

Die Bezeichnungen des Steckbriefs gelten auch hier, deutsch oder englisch, ebenso die Namen, die diese Werkzeuge für dasselbe verwenden: `description` oder `summary` für den Textauszug, `weight`, `sidebar_position` oder `nav_order` für die Reihenfolge, `type` für den Seitentyp, `owner` für die verantwortliche Rolle, `topics` oder `categories` für das Thema. Groß- und Kleinschreibung spielen keine Rolle, `_` und `-` zählen als Leerzeichen. Eine Liste in eckigen Klammern oder als Zeilen mit Strich funktioniert für die Zielgruppe; bei Thema und Seitentyp zählt der erste Eintrag. Was tiefer verschachtelt ist, wird übersprungen.

`title` wird nur dann zum Seitentitel, wenn der Text oben keine eigene Überschrift hat.

**Hat eine Datei beides:** Der Steckbrief am Ende gewinnt. Das Front Matter füllt nur, was der Steckbrief leer lässt. Eine Datei mit beidem wurde für dieses Plugin geschrieben, und ihren Steckbrief haben auch ältere Versionen importiert.

## Dieselbe Quelle noch einmal importieren

Ein zweiter Import derselben Quelle legt keine Kopien an. Er aktualisiert die bestehenden Seiten. Deren Adresse bleibt gleich. Eine veröffentlichte Seite bleibt veröffentlicht. Titel, Inhalt und Zuordnung werden aus der Quelle aufgefrischt. Eine Ausnahme gibt es beim Ordner-Import: Er stellt auch die Struktur wieder her. Hast du eine übergeordnete Seite von Hand geändert, wird das zurückgesetzt. Bei importierten Handbüchern ordnest du darum besser in den Dateien, über die Zeile „Reihenfolge“.

<details>
<summary>Stolpersteine: Grenzen des Imports</summary>

* **Höchstens 200 Dateien pro Ordner-Import.** Wird die Grenze erreicht, sagt es die Ergebnisliste. Importiere die restlichen Unterordner danach einzeln.
* **GitHub bremst nach etwa 60 Abrufen pro Stunde.** Ein sehr großer Import kann diese Grenze erreichen. Er hält dann auf einer ganzen Seite an und meldet, wie viele Seiten er geschafft hat und ab wann es weitergeht. Verloren geht nichts: Starte den Import danach einfach noch einmal, vorhandene Seiten werden aktualisiert und nicht verdoppelt. Ab etwa zwanzig Dateien lädt der Import das Projekt ohnehin einmal als Archiv, statt jede Datei einzeln abzurufen; dann wird die Grenze meist gar nicht erreicht.
* **Nicht öffentliche GitHub-Projekte** lassen sich nicht direkt abrufen. Lade die Dateien dort als ZIP herunter und importiere die ZIP-Datei.
* **ZIP-Grenzen:** höchstens 2000 Dateien, 5 MB pro Datei, 100 MB entpackt. Eine Markdown-Datei, ein Bild oder eine `mkdocs.yml` über 5 MB wird weggelassen und im Hinweis genannt.

</details>

## Verwandte Seiten

* [Inhalte schreiben](inhalte-schreiben.md)
* [GitHub-Synchronisation](github-synchronisation.md)
* [Handbuch umziehen](handbuch-umziehen.md)
* [Handbuch als Markdown exportieren](handbuch-als-markdown-exportieren.md): der Rückweg, als ZIP-Datei, die dieser Import wieder einliest
* [Technische Details in der Entwickler-Dokumentation](https://github.com/rfluethi/living-handbook/blob/main/docs/technical/de/living-handbook-technical/import-und-sync.md)

## Transport-Metadaten
* Seitentyp: Anleitung
* Verantwortliche Rolle: Handbuch-Redaktion
* Thema: Inhalte
* Zielgruppe: Alle Mitglieder
* Eltern-Seite: Inhalte
* Reihenfolge: 2
* Textauszug: Diese Anleitung übernimmt fertige Markdown-Texte als Seiten in dein Handbuch: eingefügt, als ZIP-Datei oder von einer GitHub-Adresse.
* Letzte Aktualisierung: 2026-11-09
* Letzte Prüfung: 2026-07-23
* Prüfintervall: 90 Tage
