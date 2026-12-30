# 1.4.0 Alpha · Zusammenführung prüfen

Die Testfassung baut auf rescue_reports 1.3.0 (415d76b) und rescue_reports_v11 0.13.1 (0d19909) auf.
Sie vereinheitlicht die Einsatzlogik und wählt die Konfiguration anhand der TYPO3-Hauptversion.
Der Extension-Key bleibt "rescue_reports". Es gibt keine zusätzliche Design-Extension.

| Bereich | TYPO3 11.5 | TYPO3 12.4.20 bis 14 |
| --- | --- | --- |
| Inhaltselemente | list_type | CType |
| Textbausteine | CKEditor 4 | CKEditor 5 |
| Einsatzliste und Statistik | Bisherige 11er-Ansichten einschließlich Kompaktliste | Bisherige 1.3.0-Ansichten |
| Foundation und Bootstrap | Beide bleiben verfügbar | Beide bleiben verfügbar |
| Neue Slugs | Monat/Tag wie bisher | Jahresdatum wie bisher |

## Installation im Testsystem

1. Einen Klon der bisherigen Installation verwenden, Dateien und Datenbank sichern und den bisherigen Stand für die Rückkehr aufbewahren. TYPO3 und Datenbankversion bei diesem Vergleich beibehalten.
2. Bei manueller Installation den Extension-Ordner vollständig durch den entpackten Inhalt ersetzen. Alte Dateien nicht darüberkopieren. Lokale Änderungen vorher sichern.
3. Bei Composer-Installationen den Branch als VCS-Quelle im Testprojekt verwenden. Das gemeinsame Paket heißt nkfire/rescue_reports. Das ältere Paket nkfire/rescue-reports darf nicht gleichzeitig installiert sein. Autoloading neu erzeugen.
4. Nur beim Umstieg von rescue_reports_v11 ohne Composer: Autoload neu erzeugen. Der PHP-Namespace heißt jetzt wie in 1.3.0 `nkfire\RescueReports` statt `Nkfire\RescueReports`. Direkt nach dem Austausch im Install Tool (`/typo3/install.php`) unter **Maintenance** nacheinander **Flush cache**, **Dump autoload** und noch einmal **Flush cache** ausführen. Vor dem ersten Leeren der Caches kann die Website kurz eine Fehlermeldung zeigen, zum Beispiel `get_class_methods(): Argument #1`. Den Zugang zum Install Tool vor dem Austausch des Ordners prüfen. Eigene Erweiterungen, Templates und TypoScript auf die alte Schreibweise `Nkfire\RescueReports` durchsuchen und anpassen.
5. Alle Caches einschließlich des Dependency-Injection-Containers leeren. Bestehende TypoScript-Einbindung beibehalten. In TYPO3 11 prüfen, dass eigene Template-Pfade höhere Schlüssel als 1 haben.
6. Datenbankanalyse kontrollieren. Für den Wechsel innerhalb derselben TYPO3-Version sind keine Änderungen der bisherigen Extension-Felder vorgesehen. Bei unerwarteten Löschvorschlägen abbrechen und die Abweichungen protokollieren.
7. Bei Problemen alten Ordner bzw. Composer-Stand zurückspielen, beim Weg zurück zu rescue_reports_v11 ebenfalls den Autoload neu erzeugen, bei Datenänderungen auch die Sicherung zurückspielen und Caches erneut leeren.

Dies ist kein Assistent für ein gleichzeitiges Upgrade von TYPO3 11 auf 12–14. Ein solcher Wechsel erfordert insbesondere die separate Umstellung bestehender Plugin-Datensätze. Die Mindestversion PHP 8.2 gilt für das gemeinsame Paket. MySQL 5.7 ist nur für den Test mit TYPO3 11 vorgesehen.

## Abnahme auf derselben Datenbasis

- Startseite, Liste mit Foundation und Bootstrap, Sidebar, Cards, Detailansicht und Statistik mit dem vorherigen Stand vergleichen.
- Suche und Filter kombinieren, zwischen Ortswehr und Gesamtansicht wechseln und Einsatznummern am Jahreswechsel vergleichen.
- Je einen Bericht mit und ohne Stichworterhöhung öffnen. Detailansicht, Bild und Karte prüfen. Bei deaktivierter Detailseite HTTP 404 und Ausschluss aus Cards und RSS prüfen.
- Unter 11.5 zusätzlich Kompaktliste, Nachtfilter, längsten und kürzesten Einsatz sowie die Jahresübersicht je Wehr prüfen.
- Im Backend alle fünf Plugins öffnen, Einstellungen prüfen, Textbaustein einfügen, Fahrzeugzuordnung kontrollieren und Testbericht speichern. Vorhandener Slug bleibt erhalten.
- Unter „Eingesetzte Einheiten“ nach einer Ortsfeuerwehr suchen, sie ankreuzen und mit aktivem Filter speichern. Alle vorher gewählten Einheiten bleiben gewählt.
- RSS mit dem Seitentyp 100 und einem RSS-Inhaltselement prüfen. Der Feed enthält nur noch XML und berücksichtigt genau ein RSS-Inhaltselement je Seite.
- Unter 11.5 im RSS-Inhaltselement die maximale Anzahl und die Detailseite einmal neu setzen und speichern. Beide Felder waren bisher wirkungslos.
- Unbekannten oder versteckten Einsatz aufrufen. Erwartet wird HTTP 404 mit der 404-Seite der Site-Konfiguration, ebenso bei deaktivierter Detailseite.
- Fehler mit TYPO3-/PHP-Version, Plugin, Aktion und erster Ausnahme aus dem TYPO3-Log dokumentieren. Sensible Einsatzdaten auslassen.

## Lokale Prüfungen ohne TYPO3

    php Tests/Regression.php
    php Tests/EventRelations.php
    php Tests/Compatibility.php

Die letzten beiden Prüfungen verwenden Ersatzklassen. Sie prüfen insbesondere die Initialisierung der Relationen und die Konfigurationsauswahl. Ein realer Test von Fluid, Datenbank, Backend und Frontend ist noch erforderlich.
