<?php
declare(strict_types=1);

function fetchMonitorData(string $domain, string $apiKeyUtr):array
{

//API-URL für domain-spezifische Monitor-Abfrage aufbauen
$url_monitor = 'https://api.uptimerobot.com/v3/monitors?search=' . urlencode($domain); //API-Key später aus .env lesen

//cURL-Request vorbereiten
$getMonitorRequest = curl_init($url_monitor);
curl_setopt_array($getMonitorRequest, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPGET        => true,
    CURLOPT_HTTPHEADER     => [
        'Accept: application/json',
        'Authorization: Bearer ' . $apiKeyUtr,
    ],
]);
//API-Request ausführen und Antwortdaten erfassen
$responseMonitorRequest = curl_exec($getMonitorRequest);
$errorMonitors    = curl_error($getMonitorRequest);
$httpCode = curl_getinfo($getMonitorRequest, CURLINFO_HTTP_CODE);

// wenn cURL scheitert, Netzwerk, SSL, Timeout
if ($responseMonitorRequest === false) {
    return [
        'ok'        => false,
        'http_code' => $httpCode,
        'error'     => 'cURL request failed',
        'details'   => $errorMonitors 
    ];
}
// HTTP Fehler (z.B. 401, 500)
if ($httpCode >= 400) {
    return [
        'ok' => false,
        'http_code' => $httpCode,
        'error' => 'HTTP error from API',
        'raw_string' => $responseMonitorRequest
    ];
}
//JSON in Array umwandeln
$responseMonitorData = json_decode($responseMonitorRequest, true);

//Prueft, ob API-Antwort gueltiges JSON enthaelt
if (!is_array($responseMonitorData)) {
    return [
        'ok'         => false,
        'http_code'  => $httpCode,
        'error'      => 'Response is not valid JSON',
        'raw_string' => $responseMonitorRequest,
        'json_error' => json_last_error_msg(),
    ];
}
//Monitore aus API-Response extrahieren 
$extractMonitors = $responseMonitorData['data'] ?? [];

// Wenn "data" kein Array ist ->  auf leer setzen
if (!is_array($extractMonitors)) {
    $extractMonitors = [];
}
// Kein Monitor gefunden (leere Trefferliste)
if (count($extractMonitors) === 0) {
    return [
        'ok'      => true,
        'domain'  => $domain,
        'exists'  => false,
        'monitor' => null,
    ];
}

// 1) Trefferliste auf echte Domain-Matches reduzieren
//    Hintergrund: UptimeRobot "search" ist nicht exakt genau -> kann falsche Monitore liefern
//    Es werden nur Monitore akzeptiert, deren URL-Host exakt der gesuchten Domain entsprechen

$matchingMonitors = [];

foreach ($extractMonitors as $monitor) {
    $monitorUrl = $monitor['url'] ?? '';
    if ($monitorUrl === '') {
        continue;
    }

    $parsedMonitorUrl = parse_url($monitorUrl);
    $monitorHost = strtolower($parsedMonitorUrl['host'] ?? '');
    $monitorHost = preg_replace('/^www\./', '', $monitorHost);

    if ($monitorHost === $domain) {
        $matchingMonitors[] = $monitor;
    }
}

// Wenn kein Monitor exakt zur Domain passt -> als nicht vorhanden behandeln
if (count($matchingMonitors) === 0) {
    return [
        'ok'      => true,
        'domain'  => $domain,
        'exists'  => false,
        'monitor' => null,
    ];
}

// 2)  Aus den passenden Monitoren den "besten" auswaehlen
//     Regel: HTTPS bevorzugen, sonst HTTP, sonst erster Treffer.
//     Vorteil: stabile Auswahl, wenn mehrere Monitore pro Domain existieren.

$selectedMonitor = null;

// 2.1 HTTPS bevorzugen
foreach ($matchingMonitors as $monitor) {
    if (isset($monitor['url']) && str_starts_with($monitor['url'], 'https://')) {
        $selectedMonitor = $monitor;
        break;
    }
}
// 2.2 HTTP fallback
if ($selectedMonitor === null) {
    foreach ($matchingMonitors as $monitor) {
        if (isset($monitor['url']) && str_starts_with($monitor['url'], 'http://')) {
            $selectedMonitor = $monitor;
            break;
        }
    }
}
// 2.3 Letzter fallback
if ($selectedMonitor === null) {
    $selectedMonitor = $matchingMonitors[0];
}

$monitor = $selectedMonitor;

// Nur benötigte Monitor-Daten übernehmen (id, friendlyName, status) & fehlende Werte sicher mit null abfangen

$monitorData = [
    'id'            => $monitor['id'] ?? null,
    'friendly_name' => $monitor['friendlyName'] ?? null,
    'status'        => $monitor['status'] ?? null,
];

// Nur benoetigte Statistics-Daten uebernehmen
$statisticsData = [
    'type'                  => $monitor['type'] ?? null,
    'interval'              => $monitor['interval'] ?? null,
    'timeout'               => $monitor['timeout'] ?? null,
    'current_state_duration'=> $monitor['currentStateDuration'] ?? null,
    'last_incident_id'      => $monitor['lastIncidentId'] ?? null,
    'region'                => $monitor['regionalData']['REGION'][0] ?? null,
    'infrastructure'        => $monitor['regionalData']['INFRASTRUCTURE'] ?? null,
];

// Erfolgreiches Ergebnis an HydraMonitoring zurueckgeben
return [
    'ok'            => true,
    'domain'        => $domain,
    'exists'        => true,
    'monitor'       => $monitorData,
    'statistics'    => $statisticsData,
];
}
?>