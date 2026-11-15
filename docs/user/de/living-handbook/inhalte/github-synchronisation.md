# GitHub-Synchronisation

Eine Seite kann dauerhaft mit einer Markdown-Datei auf GitHub verbunden bleiben. Die Datei dort ist dann das Original. WordPress holt sich Änderungen automatisch und zeigt immer den aktuellen Stand. Diese Anleitung richtet das ein.

<details>
<summary>Konzept: Jede Seite hat eine Quelle</summary>

Der Normalfall ist **In WordPress gepflegt**: Du bearbeitest die Seite direkt in WordPress. Die Alternative ist **Aus GitHub synchronisiert**: Die Seite wird aus einer Datei auf GitHub befüllt. Bearbeiten lässt sie sich dann in WordPress nicht mehr, ihr Editor ist gesperrt. Das ist Absicht. Sonst würde der nächste Abgleich deine Änderungen überschreiben. In der Seitenliste zeigt eine eigene Spalte, welche Quelle jede Seite hat.

</details>

## Schritte

Dafür braucht dein Konto das Recht, Dateien hochzuladen, also mindestens die WordPress-Rolle Autor. Ein Abgleich legt die Bilder der Datei in der Mediathek ab. Mit der Rolle Mitarbeiter ist die Wahl **Aus GitHub synchronisiert** darum ausgegraut, und den Button **Jetzt synchronisieren** gibt es nicht.

1. Öffne die Seite im Editor und suche den Kasten **Quelle**.
2. Stelle die Quelle auf **Aus GitHub synchronisiert**.
3. Trage die Adresse der Markdown-Datei ein. Am einfachsten kopierst du sie aus der Adresszeile, während du die Datei auf GitHub ansiehst; sie hat die Form `https://github.com/…/blob/…`. Die Raw-Adresse, die mit `raw.githubusercontent.com` beginnt, geht ebenso.
4. Speichere. Beim Speichern holt WordPress die Datei sofort ab und baut die Seite neu auf.

## Ergebnis

Die Seite zeigt den Stand der Datei auf GitHub. Künftig aktualisiert sie sich selbst. Es gibt drei Auslöser:

```mermaid
graph TD;
  A["Beim Speichern der Seite"] --> S["Abgleich: Datei holen, Seite neu aufbauen"];
  B["Von Hand: Button 'Jetzt synchronisieren'"] --> S;
  C["Automatisch nach Zeitplan"] --> S;
  S --> D["Seite zeigt den aktuellen Stand"];
  S -->|"Fehler"| E["Seite behält den alten Stand, Hinweis in der Verwaltung"];
```

Den Zeitplan stellst du in den [Einstellungen](../die-einstellungen.md) ein: aus, stündlich, zweimal täglich, täglich oder wöchentlich. Auf einer neuen Installation ist wöchentlich eingestellt. „Aus“ heißt nur: kein automatischer Abgleich. Beim Speichern und per Button wird trotzdem abgeglichen.

<details>
<summary>Stolpersteine: Wenn ein Abgleich fehlschlägt</summary>

Ein fehlgeschlagener Abgleich leert die Seite nie. Sie behält einfach ihren letzten Stand. In der Verwaltung erscheint ein Hinweis mit der Zahl der betroffenen Seiten. Den Grund findest du auf der Seite selbst, im Kasten **Quelle** unter „Letzter Abgleich“. Häufige Gründe: Die Adresse war falsch oder nicht erreichbar, oder GitHub hat vorübergehend gebremst. Nicht öffentliche GitHub-Projekte lassen sich nicht abrufen. Nimm für sie den [ZIP-Import](markdown-importieren.md).

</details>

<details>
<summary>Hintergrund: Warum die Seite gesperrt ist und wie der Abgleich läuft</summary>

WordPress fragt bei GitHub aktiv nach, ob es die Datei noch gibt und was drinsteht. GitHub meldet sich nicht von selbst. Darum gibt es die drei Auslöser oben. Der automatische Abgleich arbeitet in kleinen Portionen. Auch ein großes Handbuch bremst die Website so nicht aus. Technische Details stehen in der [Entwickler-Dokumentation zum Import und Sync](https://github.com/rfluethi/living-handbook/blob/main/docs/technical/de/living-handbook-technical/import-und-sync.md).

</details>

## Verwandte Seiten

* [Die Version eines Handbuchs](../pflege/die-version-eines-handbuchs.md): die Ausgabe aus einem Tag des Repositorys nehmen
* [Markdown importieren](markdown-importieren.md)
* [Inhalte schreiben](inhalte-schreiben.md)

## Transport-Metadaten
* Seitentyp: Anleitung
* Verantwortliche Rolle: Handbuch-Redaktion
* Thema: Inhalte
* Zielgruppe: Alle Mitglieder, Technik
* Eltern-Seite: Inhalte
* Reihenfolge: 3
* Textauszug: Eine Seite kann dauerhaft mit einer Markdown-Datei auf GitHub verbunden bleiben; diese Anleitung richtet das ein.
* Letzte Aktualisierung: 2026-11-10
* Letzte Prüfung: 2026-07-23
* Prüfintervall: 90 Tage
