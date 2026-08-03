# HydraMonitoring

Ein JSON-Endpunkt in PHP, der die UptimeRobot-API v3 kapselt: Man übergibt eine Domain, zurück kommt der zugehörige Monitor samt Ausfallhistorie und berechneten Uptime-Kennzahlen — in einer einzigen Antwort.

Entstanden als Abschlussprojekt meiner Ausbildung zum Fachinformatiker für Anwendungsentwicklung (IHK Würzburg-Schweinfurt, Sommer 2026).

## Warum

UptimeRobot liefert Monitore und Incidents über getrennte Endpunkte, und aggregierte Uptime-Werte gar nicht. Wer wissen will, wie ein Server in den letzten 30 Tagen dastand, muss also mehrere Abfragen machen und selbst rechnen. HydraMonitoring nimmt eine Domain als Eingabe und erledigt genau das: Monitor suchen, Incidents holen, Kennzahlen berechnen, alles in einem definierten JSON-Format zurückgeben.

## Aufruf

```
GET /uptimerobot/HydraMonitoring.php?url=example.com
```

Der `url`-Parameter ist Pflicht. Protokoll und `www.` sind optional — `example.com`, `https://www.example.com` und `http://example.com/pfad` führen zum selben Ergebnis.

### Beispielantwort

![Beispielausgabe im Browser](docs/screenshot.png)

Existiert kein Monitor zur Domain, kommt `"exists": false` bei `"ok": true` zurück — das ist kein Fehler, sondern ein gültiges Ergebnis. Echte Fehler (fehlender Parameter, ungültige URL, Netzwerkproblem, HTTP 401/500, kaputtes JSON) liefern `"ok": false` mit Fehlertext.

## Aufbau

```
uptimerobot/
├── HydraMonitoring.php          # Endpunkt: Eingabe prüfen, Services orchestrieren, Antwort bauen
└── services/
    ├── getMonitors.php          # Monitor zur Domain finden
    ├── getIncidents.php         # Ausfallhistorie zum Monitor holen
    └── getStatistics.php        # Uptime-Kennzahlen aus den Incidents berechnen
```

Jeder Service ist eine reine Funktion mit festem Rückgabevertrag: ein Array mit `ok` als erstem Schlüssel. Der Endpunkt prüft dieses Flag und bricht ab, sobald etwas schiefgeht — die Fehlerbehandlung liegt damit an einer Stelle statt verstreut.

## Drei Details, die mehr Arbeit waren als gedacht

**Domain-Matching.** Die Suche der UptimeRobot-API ist unscharf: Wer nach `meine-firma.de` sucht, bekommt auch `test.meine-firma.de` oder `meine-firma.de.backup` zurück. Deshalb wird die Trefferliste nachträglich gefiltert — nur Monitore, deren URL-Host nach Normalisierung exakt der gesuchten Domain entspricht, zählen. Bleiben mehrere übrig, gewinnt HTTPS vor HTTP, danach der erste Treffer. Das macht die Auswahl reproduzierbar statt zufällig.

**Uptime ohne Stats-Endpunkt.** Einen fertigen Statistik-Endpunkt gibt es in der API nicht (der erwartete Pfad antwortet mit 404). Die Incidents sind aber die verlässlichere Quelle, weil sie die tatsächlichen Ausfälle enthalten — aus der Downtime lässt sich die Uptime eindeutig ableiten. Berechnet wird in Sekunden, weil die API Zeitstempel und Dauern liefert; erst die Ausgabe wird in Prozent und Minuten umgerechnet.

**Überlappende Zeitfenster.** Ein Ausfall, der vor 32 Tagen begann und vor 29 endete, darf im 30-Tage-Fenster nicht komplett zählen — nur der Teil, der hineinragt. `calcOverlapSeconds()` schneidet jedes Incident-Intervall gegen das jeweilige Fenster, statt Dauern stumpf aufzuaddieren. Noch laufende Ausfälle (`resolvedAt` fehlt) werden bis zum aktuellen Zeitpunkt gerechnet.

## Technische Basis

- PHP 8.0+ (`str_starts_with`, `declare(strict_types=1)`)
- cURL-Extension
- UptimeRobot API v3, Authentifizierung per Bearer-Token

## Lokal starten

API-Key als Umgebungsvariable setzen — er gehört nicht in den Code:

```bash
export APIKEYUTR="dein-uptimerobot-api-token"
```

Eingebauten PHP-Server starten:

```bash
php -S localhost:8000
```

Abfragen:

```bash
curl "http://localhost:8000/uptimerobot/HydraMonitoring.php?url=example.com"
```

## Umgesetzte Prinzipien

- **Fail-Fast / Guard Clauses** — ungültige Eingaben und Fehlerzustände brechen sofort ab, statt sich durch verschachtelte Bedingungen zu ziehen
- **Einheitlicher Rückgabevertrag** — jeder Service liefert dieselbe Array-Struktur, der Aufrufer muss nur ein Flag prüfen
- **Defensive Datenverarbeitung** — fehlende Felder, unparsbare Datumsangaben und inkonsistente Zeitstempel führen zum Überspringen des Datensatzes, nicht zum Absturz
- **Trennung von Zuständigkeiten** — Eingabeverarbeitung, API-Zugriff und Berechnung liegen in getrennten Dateien

## Lizenz

MIT — siehe [LICENSE](LICENSE)
