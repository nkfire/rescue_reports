# Update von rescue_reports 1.2.0 auf 1.3.0

## Installation

1. Dateien, Datenbank und eigene Templates sichern. Zuerst eine Testinstallation verwenden.
2. Extension-Verzeichnis durch den neuen Stand ersetzen. Keine alten Dateien darüberkopieren. Das ZIP enthält die Dateien direkt im Archivstamm. Der Extension-Key bleibt rescue_reports.
3. TYPO3-Systemcaches einschließlich DI-Container und Frontend leeren. Bei vorgeschaltetem Cache auch die dort gespeicherten Detailseiten und Feeds leeren.
4. Bestehende Datensätze bleiben unverändert. Kein SQL-Update und kein erneuter Einrichtungsassistent nötig. Historische Zuordnungstabellen bleiben erhalten. Bei mehreren Websites ist das automatische Anlegen von Stammdaten ausgesetzt, damit kein fremder Ordner verschoben wird.

## Geändertes Verhalten

- Der Wert 0 zeigt alle Stationen. War die bisher automatisch gewählte erste Ortswehr gewünscht, diese ausdrücklich im Inhaltselement auswählen. Die Sidebar kann über den Jahreswechsel hinweg Einträge zeigen.
- Die gesetzte Option disable_detail erlaubt nur Kurzfelder in der Liste und die statistische Erfassung. Sie sperrt die Detailaktion mit HTTP 404. Alte URLs für solche Berichte, RSS-Einträge und Kartenmarker entfallen. Eigene Templates und Zusatzextensions mit direkten Datenbankabfragen separat prüfen. Bei Sichtbarkeitsänderungen die Seitencaches aller betroffenen Ausgaben leeren.
- Positive storagePid-Werte begrenzen die Abfragen für Berichte und die Auswahl der Stationen. Bei getrennten Ordnern alle benötigten IDs angeben. Ohne Vorgabe bleibt die Suche ordnerübergreifend. Die Funktion ersetzt keine Trennung der Berechtigungen mehrerer Websites.
- Fest eingetragene Datumsgrenzen gelten auch bei einer Jahreswahl. Die Statistik bleibt eine Jahresauswertung. Eine ein- bis dreistellige Suche umfasst Stationsnummern, vier Ziffern bezeichnen weiter ein Jahr.
- Fahrzeugnamen werden nur bei leerem Namen vorbelegt. Für eine erneute automatische Übernahme beim Typwechsel den Namen leeren. Das Einsatznummernfeld hat keinen fest eingetragenen Jahreswert mehr. Frühere Vorgabewerte bleiben in Altbeständen unverändert.
- Abweichende Templates mit den neuen Zeilen-Partials abgleichen. Cards nutzen die Variable events, dort wird eventItems nicht mehr berechnet. Das alte separate Sidebar-Template, Deployment/Item, alte Icons, SimpleLightbox, das CKEditor-4-Plugin, das inaktive Migrationsmodul und verwaiste Hilfsklassen sind entfallen. Eigene Referenzen vor dem Wechsel prüfen. Für zusätzliche CSS-Regeln den Wrapper .rr-extension verwenden.

## Prüfung auf TYPO3 12.4, 13.4 und 14.3

- Alle fünf Inhaltselemente neu anlegen und vorhandene FlexForms öffnen, speichern und erneut öffnen. Kategorien, Stichworterhöhungen, Galerie und CKEditor-Textbausteine prüfen.
- Zwei Ortswehren einem gemeinsamen Einsatz zuordnen. In der Gesamtansicht einmal zählen, pro Ortswehr je einmal. Stationsfilter mit und ohne JavaScript sowie mit und ohne Route Enhancer testen.
- Liste, Cards, Sidebar, direkte URL, Seitenmetadaten, Kartenmarker und RSS vor und nach Umschalten der Detailfreigabe auch bei warmem Cache vergleichen. Feed mit type=100 auf einer Seite mit zusätzlichen Inhaltselementen prüfen.
- Bestehende URL nach Änderung interner Notizen sowie Fahrzeugnamen bei Wechsel des Typs kontrollieren. Bei einer verspäteten Nacherfassung die laufenden Nummern überprüfen.
- Die PHP-Tests lassen sich mit `php Tests/Regression.php` im Projektverzeichnis ausführen. Sie benötigen keine TYPO3-Installation.

Für den Rückweg das gesicherte Extension-Verzeichnis wiederherstellen und die Caches leeren. Version 1.2.0 behandelt die Deaktivierung von Details weniger restriktiv.
