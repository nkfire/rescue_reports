# Changelog

## 1.4.0 – Alpha, noch nicht veröffentlicht

Führt 1.3.0 (TYPO3 12–14) und rescue_reports_v11 0.13.1 (TYPO3 11.5) in einer Extension zusammen.

### Neu

- In Einsatzliste und Cards lässt sich das Startjahr fest einstellen. Zur Auswahl stehen „Alle Jahre“, „Aktuelles Jahr“, das laufende und das vorherige Kalenderjahr sowie die Jahre sichtbarer Einsatzberichte aus allen Ordnern. Die Seitenausgabe berücksichtigt weiterhin die eingestellten Ordner und Datumsgrenzen. Für ein Jahresarchiv die bisherigen Von-/Bis-Werte entfernen.

- Eine Extension für TYPO3 11.5 bis 14. Unter TYPO3 11.5 bleiben die bisherigen Ansichten, Plugins und Texteditor-Funktionen aus 0.13.1 erhalten.
- Suchfeld über der Auswahl der eingesetzten Einheiten im Einsatzbericht. Es findet Feuerwehren und Ortsfeuerwehren, auch ohne Umlaute. Bereits gewählte Einheiten bleiben beim Filtern erhalten.

### Performance und Wartung

- Liste und Cards laden Ortswehren, Einsatzarten und Stichworterhöhungen gesammelt statt einzeln je Einsatz. Fahrzeuge und Bilder werden nur noch geladen, wenn eine Ansicht sie verwendet. Das beschleunigt Filter, Suche und den ersten Aufruf nach einer Änderung. Ausgabe und Datenbankschema bleiben gleich.

- Die Einsatzliste nutzt den TYPO3-Seitencache. Filter und Suche laufen weiterhin dynamisch. Detailseiten bleiben auch mit Ortswehr im Link im Seitencache. Änderungen über den DataHandler aktualisieren die betroffenen Ansichten über Tabellen-Tags. Nach dem Update Systemcaches und Autoload erneuern.

- Bei einem ausgewählten Jahr laden Liste und Cards für die Statistik nur das gewählte Kalenderjahr und das Vergleichsjahr. Einsatztitel werden nur für den längsten oder kürzesten Einsatz benötigt.
- Der neue Service `StatisticsViewData` bereitet die Statistikdaten für die Liste und das Statistik-Plugin auf. Die bisherigen Plugin-Aufrufe und Templates bleiben erhalten.

### Behoben

- Beim Aktualisieren von 1.4.0 Alpha funktioniert der EventController auch mit einem zwischengespeicherten TYPO3-Container, der noch vier Argumente übergibt.

- Die Textbausteinauswahl prüft die Leserechte für Tabelle und Ordner und filtert HTML für die Ausgabe im Editor. Bei fehlenden Einträgen die Rechte der Benutzergruppe gemäß README prüfen.
- Der Texteditor unter TYPO3 11 protokolliert die AJAX-Adresse und die gewählten Titel nicht mehr in der Browserkonsole.

- Die RSS-Beschreibung bleibt auch bei enthaltenem `]]>` als XML lesbar.
- Karten in Liste und Detailansicht prüfen dieselben Koordinatengrenzen. Bei leerer Markerliste entfällt die Karte.

- Sind einem Einsatz durch einen Import mehrere Einsatzarten zugeordnet, zählt die Jahresstatistik immer die erste sichtbare in der gespeicherten Reihenfolge. Bisher konnte die Zuordnung zwischen Aufrufen wechseln.

- „Reset“ in der Einsatzliste kehrt zu den Einstellungen des Plugins zurück. Bisher wurden die fest eingestellte Ortswehr und das Jahr aufgehoben, dadurch erschienen alle Ortswehren mit anderen Einsatznummern. Alte Reset-Adressen behalten die Voreinstellung, wenn die jeweilige Auswahl ausgeblendet ist.

- Ungültige Filterwerte behalten die voreingestellte Ortswehr und das voreingestellte Jahr bei. „Alle“ lässt sich weiterhin ausdrücklich auswählen.
- Suche und Jahresstatistik berücksichtigen nur sichtbare Stichworte und Kategorien. Ein sichtbarer Einsatz zählt auch dann, wenn eine zugehörige Bezeichnung ausgeblendet oder gelöscht wurde.

- Die Ortswehr-Auswahl zeigt unter TYPO3 11 wieder Namen an. Gespeicherte IDs bleiben erhalten.

- RSS-Feed: Der Seitentyp 100 liefert gültiges XML ohne HTML-Rahmen. Je Seite wird nur das erste RSS-Inhaltselement ausgegeben.
- Unbekannte, versteckte und gelöschte Einsätze liefern HTTP 404 statt einer Fehlermeldung mit Status 200. Eine 404-Seite aus der Site-Konfiguration wird verwendet, auch bei deaktivierter Detailansicht.
- TYPO3 11.5: Maximale Anzahl und Detailseite im RSS-Plugin wirken wieder.
- Das Bild für leere Einsatzlisten liegt in der Extension und wird nicht mehr von einer externen Website geladen.
- Umstieg von rescue_reports_v11 ohne Composer: Veraltete Autoload- und OPcache-Einträge führen nicht mehr zu einer dauerhaften Fehlermeldung. „Flush cache“ im Install Tool läuft durch.
- `composer.json` nennt alle benötigten TYPO3-Pakete.
- Das Beispiel für den Route Enhancer erlaubt Slugs mit Schrägstrichen.

### Beim Update beachten

- Von 1.3.0: kein zusätzlicher Schritt, Datenbankschema unverändert.
- Von rescue_reports_v11 ohne Composer: Direkt nach dem Austausch des Ordners im Install Tool **Flush cache**, **Dump autoload** und noch einmal **Flush cache** ausführen. Der PHP-Namespace heißt jetzt `nkfire\RescueReports`.
- Von rescue_reports_v11: Im RSS-Plugin maximale Anzahl und Detailseite einmal neu setzen.
- Einzelheiten stehen in den [Hinweisen zur Zusammenführung](Documentation/Test-1.4.0.md).

## 1.3.0 – 2026-12-26

- Stadtweite Auswahl und Stationssuche vereinheitlicht, Jahreswechsel und Archivgrenzen korrigiert.
- Deaktivierte Detailseiten aus Volltextsuche im Berichtstext, Karte, RSS und Cards ausgenommen. Der Listeneintrag bleibt über öffentliche Kurzfelder auffindbar.
- Stationsnummern gesammelt berechnet. Jahresstatistik, Einsatzdauer, Filter, Diagramme, Fahrzeuggruppierung und Metadaten in eigene Dienste aufgeteilt.
- Individuelle Fahrzeugnamen und veröffentlichte URLs bei Bearbeitungen erhalten. Beispielwerte aus Eingabefeldern entfernt.
- Mehrfach definierte Sprachschlüssel, alte Hilfsklassen, doppelte Icons und ungenutzte Frontend-Bibliotheken bereinigt.
- Neue PHP-Regressionstests und [Hinweise zum Update](Documentation/Upgrade-1.3.0.md). Datenbankschema unverändert.

## 1.2.0 – 2026-08-31

Erste stabile Veröffentlichung auf Basis von 1.1.5.

### Neu

- Neues Content-Element **Cards** für kompakte Einsatzkarten mit Bild und Link zur Detailansicht.
- Erweiterte Suche nach Stichwort, Ort, Einsatznummer und Datum; optional mit Datumsbereich und Jahresfilter.
- Aussagekräftigere Detailseiten mit Seitentitel aus Einsatztitel und Datum, Canonical-URL, Open-Graph-Metadaten und strukturierten Daten.
- Bildunterschriften und Foto-Credits in der Detailgalerie.
- Ergebnis-Hinweis nach einer Suche.

### Verbessert

- Einheitliche Bilddarstellung durch konfigurierbare Bildformate bzw. serverseitiges Cropping.
- Responsive 16:9-Bildergalerie mit lokaler Lightbox, Tastatur- und Touch-Bedienung.
- Optimierte Karten, Listen, Hover-Effekte und Filteroberfläche.
- Datenbankabfragen für die unterstützten TYPO3-Datenbankplattformen überarbeitet.

### Kompatibilität

- Unterstützt TYPO3 12.4.20 bis 14.x mit PHP 8.2 oder neuer.
- Getestet mit TYPO3 12.4.20, 13.4.34 und 14.3.6.
