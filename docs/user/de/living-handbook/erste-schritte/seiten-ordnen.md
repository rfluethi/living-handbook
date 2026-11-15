# Seiten ordnen

Die Navigation eines Handbuchs baust du nicht von Hand. Sie entsteht aus der Hierarchie der Seiten. Diese Anleitung zeigt, wie du die Struktur mit übergeordneter Seite und Reihenfolge bestimmst.

<details>
<summary>Konzept: Hierarchie statt Menüpflege</summary>

Ein von Hand gepflegtes Menü und die tatsächlichen Seiten laufen mit der Zeit auseinander. Seiten entstehen, das Menü hinkt nach. Darum baut Living Handbook die Navigation direkt aus der Ordnung der Seiten. Seiten der obersten Ebene werden zu den **Bereichen**. Sie erscheinen als Kacheln auf der Einstiegsseite des Handbuchs. Ihre Unterseiten bilden den Navigationsbaum. Was du ordnest, steht damit automatisch im Menü.

</details>

## Schritte

1. Öffne eine Handbuch-Seite im Editor.
2. Öffne in der Seitenleiste den Abschnitt **Seiten-Attribute**.
3. Wähle unter **Übergeordnete Seite** die Seite, unter der sie stehen soll. Keine übergeordnete Seite bedeutet: Diese Seite ist ein Bereich auf der obersten Ebene.
4. Setze unter **Reihenfolge** eine Zahl. Kleine Zahlen stehen oben. Nummeriere einfach 1, 2, 3.
5. Aktualisiere die Seite. Die Navigation baut sich selbst neu.

> **Übergeordnete Seite in einem anderen Handbuch:** Die Adresse einer Seite setzt sich aus den Adressen ihrer übergeordneten Seiten zusammen. Eine Seite unter einer übergeordneten Seite in einem Handbuch, das weniger Leute lesen dürfen, trägt deren Adresse in ihrer eigenen, und ihre Lesenden sehen sie. Ab Plugin-Version 0.83 warnt der Editor nach dem Speichern, wenn das zutrifft. Wähle eine übergeordnete Seite im selben Handbuch oder keine.

## Ergebnis

Die Seite steht an der gewählten Stelle im Navigationsbaum. Eine Seite oberster Ebene erscheint zusätzlich als Bereichskachel auf der Einstiegsseite des Handbuchs. Ein Beispiel ist dieses Handbuch: Jeder Bereich wie „Erste Schritte“ oder „Pflege“ ist eine Seite oberster Ebene mit Unterseiten. Das Diagramm zeigt diese Ordnung als Baum.

```mermaid
graph TD;
  H["Handbuch"] --> A["Bereich: Erste Schritte (oberste Ebene)"];
  H --> B["Bereich: Pflege (oberste Ebene)"];
  A --> A1["Installation (übergeordnete Seite: Erste Schritte, Reihenfolge 1)"];
  A --> A2["Erstes Handbuch anlegen (Reihenfolge 2)"];
  B --> B1["Der Prüfzyklus (Reihenfolge 1)"];
```

<details>
<summary>Hinweis: Wenn deine Seiten aus einem Import stammen</summary>

Kommen deine Seiten aus importierten Markdown-Dateien, entsteht die Ordnung automatisch aus der Ordnerstruktur der Dateien. Ein erneuter Import stellt diese Ordnung wieder her. Eine von Hand geänderte übergeordnete Seite wird dabei zurückgesetzt. Ordne importierte Handbücher darum in den Dateien selbst. Wie das geht, steht unter [Markdown importieren](../inhalte/markdown-importieren.md).

</details>

## Verwandte Seiten

* [Die drei Oberflächen](../oberflaeche/die-drei-oberflaechen.md)
* [Navigation einbinden](../oberflaeche/navigation-einbinden.md)

## Transport-Metadaten
* Seitentyp: Anleitung
* Verantwortliche Rolle: Handbuch-Redaktion
* Thema: Einstieg
* Zielgruppe: Alle Mitglieder
* Eltern-Seite: Erste Schritte
* Reihenfolge: 4
* Textauszug: Die Navigation eines Handbuchs entsteht aus der Hierarchie der Seiten; diese Anleitung zeigt, wie du sie mit übergeordneter Seite und Reihenfolge bestimmst.
* Letzte Aktualisierung: 2026-08-05
* Letzte Prüfung: 2026-07-23
* Prüfintervall: 180 Tage
