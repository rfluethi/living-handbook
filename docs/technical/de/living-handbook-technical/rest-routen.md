# REST-Routen

Jede Route, die das Plugin registriert, alle im Namensraum `living-handbook/v1`; eine Route `/feedback` erreichst du also unter `/wp-json/living-handbook/v1/feedback`. Aus den Aufrufen von `register_rest_route()` in `src/` abgelesen; widersprechen sich die beiden, hat der Code recht und diese Seite den Fehler.

Hier leben zwei Arten von Routen. Die **Lese-Routen** (Filter, Suche, Feedback) bedienen das Frontend und sind mit Absicht für Gäste offen, die Zugriffsprüfung sitzt im Handler. Die **Redaktions-Routen** (Import, Export, Lektionssuche) bedienen Admin-Bildschirme und sind durch ihren Permission-Callback geschlossen. Alle werden von den eigenen Skripten des Plugins angesteuert; keine ist eine stabile öffentliche Schnittstelle, und ihre Antwort kann sich mit dem Bildschirm ändern, der sie benutzt.

Schreibende Routen brauchen die REST-Nonce (`X-WP-Nonce`) wie jeder REST-Aufruf von WordPress mit Cookie-Anmeldung; die Skripte des Plugins schicken sie über `apiFetch` mit.

## Lese-Routen

| Methode | Pfad | Berechtigung | Parameter | Antwort |
| --- | --- | --- | --- | --- |
| GET | `/filter` | alle (`__return_true`) | `term_id` (Pflicht, Term-ID des Handbuchs); `living_handbook_search` (Suchtext); `living_handbook_filter_type`, `living_handbook_filter_topic`, `living_handbook_filter_role`, `living_handbook_filter_audience` (Arrays von Term-Slugs, nur für die Taxonomien, die diese Website nutzt); `paged` | `{ html }`: die Ergebnisspalte der Einstiegsseite für diese Auswahl. Leeres HTML, wenn das Handbuch nicht existiert oder die aufrufende Person es nicht lesen darf. |
| GET | `/search` | alle (`__return_true`) | `term_id` (Pflicht); `q` (Suchtext) | `{ results: [ { title, url, snippet } ] }`, höchstens 8 veröffentlichte Seiten dieses Handbuchs. Leer, wenn `q` leer ist oder das Handbuch nicht lesbar. `snippet` ist der Text rund um die Fundstelle, als Liste von Stücken `{ text, mark }` statt als Markup. |
| POST | `/feedback` | angemeldet, oder **Öffentliches Feedback** eingeschaltet | `post_id` (Pflicht, integer); `value` (Pflicht, `yes` oder `no`) | `{ ok, counted }`. 400 für alles, was keine Handbuchseite oder nicht `yes`/`no` ist; 403, wenn die aufrufende Person die Seite nicht lesen darf; 429, wenn die Obergrenze für anonyme Stimmen pro Stunde erreicht ist. |
| POST | `/path-progress` | angemeldet | `path` (Pflicht, ID des Lernpfads); `lesson` (Pflicht, Seiten-ID) | `{ read }`: die IDs der Lektionen dieses Pfads, die die aufrufende Person gelesen hat, in der Reihenfolge des Lesens. Hält die Lektion für sie als gelesen fest (`Training\Progress`), nur beim ersten Mal. 404 `living_handbook_no_path`, wenn die Lernpfade aus sind oder der Pfad kein veröffentlichter Pfad ist, den sie lesen darf; 404 `living_handbook_no_lesson` für eine Seite, die für sie keine seiner Lektionen ist. Ab 0.83.0. |

„Alle" ist Absicht: ein öffentliches Handbuch muss für Gäste durchsuchbar bleiben. Die Entscheidung sitzt eine Ebene tiefer, und sie ist die, die zählt: `/filter` und `/search` fragen `AccessController::can_view_term()` für das Handbuch und `can_view_post()` für jeden einzelnen Treffer, bevor irgendetwas zurückgeht. `/feedback` fragt `can_view_post()` für die Seite, ein Gast kann also nur je auf einer Seite eines öffentlichen Handbuchs abstimmen. `tests/Integration/RestAccessTest.php` hält diese Linie.

Eine angemeldete Stimme zählt einmal je Person und Seite (siehe `_living_handbook_feedback_voters` in [meta-felder.md](meta-felder.md)); eine zweite antwortet mit `counted: false`. Eine anonyme Stimme wird nie dedupliziert, mit Absicht, und stattdessen je Seite und Stunde gedeckelt (`living_handbook_anonymous_feedback_limit`, siehe [hooks.md](hooks.md)).

## Redaktions-Routen

| Methode | Pfad | Berechtigung | Parameter | Antwort |
| --- | --- | --- | --- | --- |
| POST | `/convert` | `edit_posts` | `markdown` (Pflicht, string) | `{ title, html, transport }`: ein eingefügter Entwurf, in HTML umgewandelt, mit gelesenem Transport-Block. Geschrieben wird nichts. |
| POST | `/import-zip` | `upload_files` | die Datei `zip`, als Multipart-Upload | `{ files: [ { name, slug, title, html, transport } ], images, notes }`, oder für ein MkDocs-Projekt `{ mode: "mkdocs", pages, images, notes }`. Die Bilder werden hier eingespielt; die Seiten entstehen danach über `/create`. Eine Markdown-Datei, ein Bild oder eine `mkdocs.yml` über 5 MB wird weggelassen und in `notes` genannt. |
| POST | `/create` | `edit_posts` | `title`, `content` (Blockmarkup, hier bereinigt), `handbook` (Term-ID), `transport` (Objekt), `parent` (Post-ID), `sourcePath`, `slug`, `order` | `{ id, sourcePath, updated, editUrl }`. Legt einen Entwurf an, oder frischt die Seite auf, die ein erneuter Import trifft, aber nur eine, die die aufrufende Person bearbeiten darf. Nennt `handbook` ein Handbuch, das sie nicht lesen darf, kommt `{ error }` zurück, und es entsteht keine Seite. |
| POST | `/finalize` | `edit_posts` | `ids` (Array von Post-IDs) | `{ converted }`: löst übergeordnete Seiten und interne `.md`-Links auf. Angefasst werden nur Handbuchseiten, die die aufrufende Person bearbeiten darf. |
| POST | `/import-github` | `edit_posts` | `url` (eine Datei- oder `tree`-URL), `handbook`, `title`; oder `job`, um einen Ordner-Import fortzusetzen; oder `app_handbook` mit `app_entry` und `keep_source` | `{ pages: [ { id, title, editUrl } ] }`, dazu `notes`, wenn es etwas zu melden gibt. Ein Ordner-Import, dem die Zeit ausgeht, antwortet mit `job`, `phase` (`pages` oder `links`), `remaining` und `total` und wird mit diesem `job` erneut gefragt; ein aufgebrauchtes GitHub-Kontingent ergänzt `retry_after` in Sekunden. Das Laden des App-Handbuchs verlangt zusätzlich `edit_others_posts` und antwortet ohne mit 403. Ebenfalls 403, wenn `handbook` ein Handbuch nennt, das die aufrufende Person nicht lesen darf. |
| POST | `/static-export` | `edit_others_posts` | `handbook` (Term-ID), `area` (Seiten-ID oberster Ebene, optional), `theme` (`site`, `plain`, `dark`, `paper`, oder eine über `living_handbook_static_export_themes` ergänzte); oder `job`, um fortzusetzen | Ein Durchgang eines Website-Exports: `{ job, done: false, total, remaining }`, bis er fertig ist, dann `{ job, done: true, total, url, name, size }`, wobei `url` das ZIP über `admin-post.php` herunterlädt. 403, wenn die aufrufende Person das Handbuch nicht lesen darf; ein Auftrag gehört der Person, die ihn gestartet hat. Parameter falschen Typs antworten mit 400 `rest_invalid_param`; ein Archiv, das sich nicht schreiben lässt, mit 500 `living_handbook_export_unwritable`. |
| POST | `/review` | `edit_post` auf die Seite, die `post_id` nennt | `post_id` (Pflicht), `people` (Boolean, Standard true: ob der Footer Personen zeigt) | `{ html, message }`: setzt das Prüfdatum auf heute und die prüfende Person auf die aufrufende, ohne die Seite zu speichern; „Letzte Aktualisierung“, Inhalt und Revisionen bleiben also. `html` ist der Prüf-Eintrag im Footer, wie er jetzt lautet. 403 für jeden Beitrag, der keine Handbuchseite ist; 409 `living_handbook_review_synced` für eine mit GitHub abgeglichene Seite, deren Prüfdatum aus ihrer Datei kommt. Siehe [wartung.md](wartung.md). |
| GET | `/training-lessons` | `edit_post` auf den Lernpfad, den `training_id` nennt | `training_id` (Pflicht); `q` (Titelsuche) | `{ results: [ { id, title } ] }`, höchstens 10 veröffentlichte Seiten aus dem eigenen Handbuch des Pfads, nur über den Titel gesucht. 400, wenn `training_id` kein Lernpfad ist; 403, wenn die aufrufende Person dieses Handbuch nicht lesen darf. Jeder Treffer läuft durch `can_view_post()`. |

Ab 0.83.0 beschreiben `/convert`, `/create`, `/finalize` und `/import-github` ihre Parameter mit einem Typ, ein Wert der falschen Art wird also mit 400 `rest_invalid_param` beantwortet, bevor der Callback läuft; die Callbacks bereinigen trotzdem jeden Wert selbst. `/import-zip` nimmt sein Archiv als Dateifeld entgegen, das das Argument-Schema nicht beschreibt.

Der Permission-Callback ist das erste Tor, nicht das einzige. `/create` und `/finalize` prüfen `edit_post` für jede Seite, die sie anfassen würden, weil `edit_posts` allein schon eine Mitarbeiterin hat; `/import-github` veröffentlicht nichts außer dem App-Handbuch, und dieser Weg verlangt mehr.

## Was das Plugin an Routen von WordPress ändert

Das Plugin registriert nicht nur Routen, es engt auch solche von WordPress ein und erweitert sie. Wissenswert, wenn du `/wp/v2` selbst liest:

- **`/wp/v2/living_handbook_page`** (der Seitentyp, `show_in_rest`) trägt die redaktionellen Felder unter `meta` (siehe [meta-felder.md](meta-felder.md)), dazu ein nur lesbares Feld `living_handbook_status`: `{ freshness, reviewed, interval, permalink, ai_exclude }`. Eine einzelne Seite, die die aufrufende Person nicht lesen darf, antwortet mit 404, in jedem Kontext, auch mit `context=edit`; Sammlungen werden genauso gefiltert. Nur in `context=edit` und nur für wen die Seite bearbeiten darf, trägt ein nur lesbares Feld `living_handbook_parent_notice` eine Warnung, wenn die übergeordnete Seite in einem Handbuch liegt, das weniger Leute lesen dürfen (`Admin\ParentNotice`, ab 0.83.0); der Editor zeigt sie nach jedem Speichern als Hinweis.
- **`/wp/v2/living_handbook_path`** gibt es nur, solange das Lernpfad-Modul eingeschaltet ist, und es folgt denselben Zugriffsregeln wie die Seiten.
- **`/wp/v2/living_handbook_set`** antwortet allen ohne `edit_posts` mit einer leeren Liste, und für einen einzelnen Term mit 403. Wer `edit_posts` hat, bekommt nur die Handbücher, die er lesen darf, und für ein anderes einzeln 403; der Block-Editor bietet in seiner Handbuch-Auswahl also nur diese an. Die Zugriffs-Konfiguration eines Handbuchs ist dort gar nicht zu sehen.
- **`/wp/v2/media`** und **`/wp/v2/comments`**: ein Anhang oder ein Kommentar an einer Seite, die die aufrufende Person nicht lesen darf, fehlt in Sammlungen und antwortet einzeln mit 404.
- **`/oembed/1.0/embed`** antwortet für eine Handbuchseite, die die aufrufende Person nicht lesen darf, mit nichts.

## Abilities

Ab WordPress 6.9 sind die sieben Abilities des Plugins auch über die Routen der Abilities API von WordPress erreichbar: `GET /wp-abilities/v1/abilities` listet sie auf, `GET /wp-abilities/v1/abilities/living-handbook/<name>/run` führt eine aus, mit der Eingabe im Abfrageparameter `input` (sie sind als nur lesend ausgezeichnet, deshalb nimmt die Route GET). Was sie liefern, entscheidet dieselbe Regel wie über MCP; siehe [ki-zugang.md](ki-zugang.md). Die Schnellsuche und die Filter-Route der Einstiegsseite zählen eine Suche, die nichts gefunden hat, auch dazu dort mehr.

## Transport-Metadaten
* Seitentyp: Tool-Übersicht
* Zielgruppe: Technik
* Reihenfolge: 11
* Letzte Aktualisierung: 2026-11-09
