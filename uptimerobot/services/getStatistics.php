<?php

declare(strict_types=1);
/**
 * Rechenservice/datei: erzeugt Uptime/Downtime-Kennzahlen aus Incidents
 *
 * Warum?
 * - Kein konkreter "stats"-Endpoint (404 gesehen)
 * - Incidents sind die sichere Quelle für tatsächliche Ausfälle
 * - Aus Downtime lässt sich Uptime eindeutig berechnen 
 */
function buildStatisticsData(array $incidents): array{

// Block 1: Zeitfenster definieren (Sekundenbasis für präzise Berechnung)
// Warum? Wir rechnen intern in Sekunden, weil Incidents Timestamp + Duration zeitbasiert sind.
$window24h = 24 * 60 * 60;
$window7d  = 7  * 24 * 60 * 60;
$window30d = 30 * 24 * 60 * 60;

// Block 2: "Jetzt" als Referenzzeit (Ende der Berechnungsfenster)
// Warum? Wir wollen "letzte 24h/7d/30d" relativ zum aktuellen Zeitpunkt berechnen.
$now = time();

// Block 3: Akkumulatoren (Downtime-Summen) & Zähler (Ausfallanzahl)
// Warum? Wir summieren Downtime je Fenster und zählen Ausfälle für Reporting-Anforderungen.
$downtime24h = 0;
$downtime7d  = 0;
$downtime30d = 0;

$outages7d   = 0;
$outages30d  = 0;
// Block 4: Incidents iterieren und nur Downtime-Events verarbeiten
// Warum? Nicht jeder Incident muss zwingend "Downtime" sein -> Filter schützt Statistik.

foreach ($incidents as $incident) {
    $type = $incident['type'] ?? null;
    if ($type !== 'Downtime') {
        continue;
    }

// Block 5: Start-/Endzeitpunkt robust in Unix-Timestamps umwandeln
// Warum? ISO-8601 Strings sind für Rechenlogik ungeeignet -> Timestamp ist eindeutig.
$startedAtRaw = $incident['startedAt'] ?? null;
    if (!is_string($startedAtRaw) || $startedAtRaw === '') {
        continue; // ohne Startzeit keine korrekte Zeitintervall-Berechnung möglich
    }

$startTs = strtotime($startedAtRaw);
    if ($startTs === false) {
        continue; // ungültiges Datum -> Datenqualität sicher abfangen
    }

// resolvedAt kann fehlen (z.B. laufender Ausfall) -> dann Ende = jetzt
$resolvedAtRaw = $incident['resolvedAt'] ?? null;
$endTs = (is_string($resolvedAtRaw) && $resolvedAtRaw !== '')
        ? strtotime($resolvedAtRaw)
        : $now;

    if ($endTs === false) {
        $endTs = $now; // falls resolvedAt nicht parsebar ist, trotzdem stabil bleiben
    }

// Sicherheitscheck: falls API-Daten inkonsistent sind (Ende < Start)
    if ($endTs < $startTs) {
        continue;
    }

// Block 6: Ausfälle zählen (Start innerhalb des Fensters)
// Warum? "Anzahl Ausfälle 7d/30d" ist eine separate KPI (unabhängig von Downtime-Summe).
    if ($startTs >= ($now - $window7d)) {
        $outages7d++;
    }
    if ($startTs >= ($now - $window30d)) {
        $outages30d++;
    }

// Block 7: Downtime je Fenster berechnen (Overlap des Incident-Intervalls mit Zeitfenster)
// Warum? Ein Incident kann teilweise im Fenster liegen -> Overlap liefert korrekte Sekunden.
$downtime24h += calcOverlapSeconds($startTs, $endTs, $now - $window24h, $now);
$downtime7d  += calcOverlapSeconds($startTs, $endTs, $now - $window7d,  $now);
$downtime30d += calcOverlapSeconds($startTs, $endTs, $now - $window30d, $now);
}

// Block 8: Uptime% aus Downtime ableiten (mathematisch eindeutig)
// Warum? Anforderung verlangt Uptime % pro Zeitraum.
$uptime24h = calcUptimePct($window24h, $downtime24h);
$uptime7d  = calcUptimePct($window7d,  $downtime7d);
$uptime30d = calcUptimePct($window30d, $downtime30d);

// Block 9: Downtime 30 Tage in Minuten (Anforderungsliste)
// Warum? Ausgabeformat explizit in Minuten gefordert.
$downtime30dMin = (int) floor($downtime30d / 60);

// Block 10: Finales Ergebnisobjekt (Hydra-Response-kompatibel)
// Warum? Einheitliches Array-Format für main-Datei (HydraMonitoring) => einfach integrierbar.
    return [
        'uptime_24h_pct'    => $uptime24h,
        'uptime_7d_pct'     => $uptime7d,
        'uptime_30d_pct'    => $uptime30d,
        'downtime_30d_min'  => $downtime30dMin,
        'outages_7d_count'  => $outages7d,
        //erganz
        'outages_30d_count' => $outages30d,
    ];
}

/**
 * Berechnet die Überschneidung (in Sekunden) zwischen Incident-Intervall und Zeitfenster.
 *
 * Warum ?
 * Ausfälle starten/enden nicht exakt am Fensterbeginn -> Overlap verhindert falsche Summen.
 */
function calcOverlapSeconds(int $startTs, int $endTs, int $windowStartTs, int $windowEndTs): int
{
    $overlapStart = max($startTs, $windowStartTs);
    $overlapEnd   = min($endTs, $windowEndTs);

    return max(0, $overlapEnd - $overlapStart);
}

/**
 * Uptime-Prozent aus Downtime-Sekunden berechnen und auf 2 Nachkommastellen runden.
 *
 * Warum ?
 * - Erwartete KPI im Reporting-Format (%).
 */
function calcUptimePct(int $windowSeconds, int $downtimeSeconds): float{
    if ($windowSeconds <= 0) {
        return 0.0;
    }

    $ratio = 1 - ($downtimeSeconds / $windowSeconds);
    $pct   = $ratio * 100;

    $pct = max(0, min(100, $pct));

    return round($pct, 2);
}
?>