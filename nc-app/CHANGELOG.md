# Changelog

## 0.3.19

- Der Mail-Import kann ein als sensibel gespeichertes IMAP-Passwort für die Anmeldung verwenden.

## 0.3.18

- Antworten auf Erinnerungsmails werden wieder als Tagebucheinträge gespeichert. Bei einem Speicherfehler bleibt die Nachricht für einen erneuten Import ungelesen.

## 0.3.17

- Der Unterstützungshinweis lässt sich auf schmalen Bildschirmen schließen und beansprucht keine eigene Spalte.

## 0.3.16

- Freiwilliger Unterstützungshinweis in der App und Spendenlinks im App Store.

## 0.3.15

- Das Installationspaket enthält den von Nextcloud angeforderten JavaScript-Einstieg als klassisches Skript.

## 0.3.14

- Erinnerungen und Testmails verwenden die in `mail_smtpname` konfigurierte E-Mail-Adresse als Absender.

## 0.3.13

- Ungefähre Ortsnamen lokal bestimmen und GPS-Daten eines Tagesfotos im Editor übernehmen.
- Erinnerungsmail ab 20 Uhr in der persönlichen Zeitzone beim nächsten Hintergrundlauf auslösen und den letzten Versand anzeigen.

## 0.3.12

- Freiwillige Angaben zu Stimmung, Energie, Gefühlen und Schlafdauer direkt im Editor auswählen. Eigene Felder bleiben verfügbar.

## 0.3.11

- Karte und Ortssuche berücksichtigen alle passenden Tage. GPS-Punkte sind sichtbar und per Umkreis auffindbar.
- Apple-Kartenangaben einlesen und fehlende Standorte bei erneutem Import ergänzen.

## 0.3.10

- AppleJournalEntries lässt sich als Ordner direkt auswählen. Die App liest die HTML-Dateien aus Entries.

## 0.3.9

- Mobiler Kalender mit blauen Eintragstagen, gemeinsame Eintragskarten und vier Tage je Seite in „Orte & Anhänge“. Größere Vorlagenfelder. Statistik und Datenaustausch in den Einstellungen. HTML- und ZIP-Textimport sowie HTML-ZIP- und Day-One-JSON-Export.

## 0.3.8

- Rückblick und Tagesauswahl lesen bei undatierten Dateinamen das Aufnahmedatum per ExifTool. Geladene Medien im Rückblick erhalten einen privaten Browsercache mit dateiversionierten URLs.

## 0.3.7

- „An diesem Tag“ berücksichtigt in Monatsordnern früherer Jahre nur Medien mit dem passenden Datum im Dateinamen.

## 0.3.6

- Die Datumswahl zeigt Termine aller zugänglichen Kalender und Fotovorschauen für den gewählten Tag.

- Unter „+ Neu“ kann vor dem Schreiben das Datum gewählt werden, auch wenn für den Tag bereits Einträge bestehen.

- „An diesem Tag“ gruppiert Medien nach Jahr und zählt Bilder und Videos getrennt. Aufnahmen werden beim Öffnen des Jahres seitenweise geladen.

## 0.3.5

- Der Diarium-Import prüft das Dateiformat nach der Auswahl, damit der iPhone-Dateidialog Sicherungen mit der Endung .diary auswählen lässt.

## 0.3.4

- Diarium-Sicherungen (.diary) lassen sich direkt im Browser einlesen und über die vorhandene Importvorschau übernehmen.

## 0.3.3

- Lange Ansichten wie die Einstellungen lassen sich innerhalb der Nextcloud-Oberfläche vertikal scrollen.

## 0.3.2

- Das Template lädt die gebauten JavaScript- und CSS-Dateien direkt. Der Produktionsbuild prüft, dass der Eintrag im Template zur App-Version passt.

## 0.3.1

- JavaScript und CSS tragen die App-Version im Dateinamen. Der Service Worker räumt beim Aktualisieren die bisherigen Offline-Caches des Tagebuchs auf.

## 0.2.7

- Der Editor nutzt die OCS-Routen der App. Eine Nextcloud-Migration legt fehlende Tagebuchtabellen an und ergänzt bei älteren Eintragstabellen das Verschlüsselungskennzeichen.
- Einträge behalten beim Bearbeiten ihre ID, Uhrzeit und Tracker. Änderungen an bestehenden Feldern, einschließlich Entfernen eines Orts, werden in der Datenbank gespeichert.
- Im Editor lässt sich ein Erinnerungsort eingeben oder der aktuelle Standort nach Browserfreigabe übernehmen. Gesperrte Einträge sind vor Überschreiben geschützt.

## 0.2.4

- Fix: `OC\BackgroundJob\JobList::has()/add()` verlangen in NC 35 zwingend 2 Argumente („Too few arguments … exactly 2 expected“, App konnte nicht booten). `Application::boot()` übergibt jetzt explizit `null` als zweites Argument; IJobList-Stub entsprechend strenger, ApplicationTest assertet die 2-Argumnent-Aufrufe

## 0.2.3

- Fix PWA/Service-Worker: bisher cache-first mit festem Cache `tagebuch-v1` – Updates kamen auf dem iPhone nie an. Jetzt network-first (`fetch` zuerst, Cache nur als Offline-Fallback), beim Activate werden alle alten Caches gelöscht, Cache-Name `tagebuch-v2`; `sw.js` und `manifest.webmanifest` mit `Cache-Control: no-cache`
- SW-JS ausgelagert nach `PwaScript::js()` + neuer `PwaScriptTest` (network-first-Reihenfolge, Cache-Purge, Scope)

## 0.2.2

- Fix: `Application::register()` rief `IRegistrationContext::registerBackgroundJob()` auf – auf NC 35 stellt der Coordinator dort ein anonymes Context-Objekt ohne diese Methode bereit („Call to undefined method …@anonymous::registerBackgroundJob()“ im Log). Jetzt per `method_exists()` guarded; die Jobs werden zusätzlich in `boot()` über `OCP\BackgroundJob\IJobList::add()` registriert (funktioniert auf NC 31–35, dedupliziert via `has()`)
- Neuer `ApplicationTest` (3 Fälle: register() ohne registerBackgroundJob, boot() registriert beide Jobs, boot() überspringt vorhandene)

## 0.2.1

- UI-Fix: Klick auf einen Tab (Timeline/Kalender/An diesem Tag/Suche/Statistik/Einstellungen) schliesst jetzt den offenen Editor
- UI-Fix: App-Container hat eigenen Milchglas-Hintergrund ( halbtransparentes `var(--color-main-background)` + `backdrop-filter: blur`), damit Text ueber einem Hintergrundbild lesbar bleibt; Fallback ohne color-mix/backdrop-filter ist ein deckender Hintergrund

## 0.2.0

- Anhänge werden bei aktiver clientseitiger Verschlüsselung ebenfalls verschlüsselt (`<name>.enc`, AES-GCM) hochgeladen und in der App entschlüsselt angezeigt (Bild-/Video-Vorschau, Download)
- Neuer Download-Endpunkt für Anhänge: `GET /api/entry/{date}/attachment/{name}`
- „An diesem Tag“ zeigt jetzt Fotos/Videos aus einem konfigurierbaren Foto-Ordner (`photo_folder`, Struktur `<Jahr>/<Monat>/`, optional `<Tag>/`) – Endpunkte `GET /api/on-this-day/photos` und `GET /api/photo?path=...`
- Einstellungsfeld für den Foto-Ordner

## 0.1.0

- Erstversion: Nextcloud-App „Tagebuch“
- Einträge als `*.md` im Dateiordner `Tagebuch/` (Frontmatter kompatibel zu tagebuch-linux)
- Kalender, Timeline, „An diesem Tag“, Suche, Statistiken, Vorlagen
- Anhänge (Fotos/Videos/Audio/Dateien) pro Eintrag
- Tägliche Erinnerungs-Mail an die NC-Nutzer-E-Mail über die System-SMTP-Einstellungen, mit Token-Link und Reply-Adresse
- Mail-in: IMAP-Polling (Admin-App-Einstellungen), Antwort-Mails werden zu Einträgen
- PWA (Manifest + Service Worker) für iPhone („Zum Home-Bildschirm“)
