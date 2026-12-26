# Changelog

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
