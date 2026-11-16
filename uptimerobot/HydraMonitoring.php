<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/services/getMonitors.php';
require_once __DIR__ . '/services/getIncidents.php';
require_once __DIR__ . '/services/getStatistics.php';

$apiKeyUtr = getenv('APIKEYUTR'); // v3 Token (Bearer) 

//Guard-Clause eingebaut: fehlende APIKEYUTR-Umgebungsvariable wird sauber abfangen
if (!is_string($apiKeyUtr) || $apiKeyUtr === '') {
    echo json_encode([
        'ok' => false,
        'error' => 'Missing APIKEYUTR environment variable'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// Prüfen, ob ein Domain-Parameter übergeben wurde (Pflichtparameter)
if(!isset($_GET['url']) || trim($_GET['url']) === '') {
    echo json_encode([
        'ok' => false,
        'error' => 'Missing url parameter'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

//Eingehende Domain-URL vorbereiten (Rohinput bereinigen)
$inputDomainUrl = trim($_GET['url']);

//Falls kein Protokoll vorhanden ist, wird standartmäßig (HTTP/HTTPS) ergaenzt
if(!str_starts_with($inputDomainUrl, 'https://') && !str_starts_with($inputDomainUrl, 'http://')) {
    $inputDomainUrl = 'https://' . $inputDomainUrl;
}


//URL in Bestandteile zerlegen (Host, Pfad, Query, etc.)
$parsedDomainUrl = parse_url($inputDomainUrl);

if (!is_array($parsedDomainUrl) || empty($parsedDomainUrl['host'])) {
    echo json_encode(['ok' => false, 'error' => 'Invalid URL'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

//Host normalisieren (lower Case, führendes "www." entfernen)
$domain = strtolower($parsedDomainUrl['host'] ?? '');
$domain = preg_replace('/^www\./', '', $domain);

//Validierung: Prüft ob gültige Domain extrahiert werden konnte
if($domain === '') {
    echo json_encode(['ok' => false, 'error' => 'Invalid Domain']);
    exit;
} 
// Service Call an getMonitors
$monitorResult = fetchMonitorData($domain, $apiKeyUtr);

//Servicefehler cURL (keine Verbindung) / JSON / HTTP(401,500)
if (!($monitorResult['ok'] ?? false)) {
    echo json_encode($monitorResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// API-Call war erflogreich, aber kein Monitor für Domain gefunden
if (!($monitorResult['exists'] ?? false)) {
    echo json_encode([
        'ok'     => true,
        'domain' => $domain,
        'exists' => false,
        'monitor'=> null,
        'fetched_at' => date('c'),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// Primärschlüssel (monitor_id) aus getMonitors nehmen, typisieren (int) und für den Incidents-Endpoint verwenden
$monitor_id = (int) ($monitorResult['monitor']['id'] ?? 0);
$incidentResult = fetchIncidentData($monitor_id, $apiKeyUtr);

if (!($incidentResult['ok'] ?? false)) {
    echo json_encode($incidentResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

$statisticsResult = buildStatisticsData($incidentResult['incidents'] ?? []);


// Letzter Ausfall (Incidents sind bereits neu->alt sortiert, daher erster Eintrag)
$last_incident = null;


$firstIncident = $incidentResult['incidents'][0] ?? null;
if (is_array($firstIncident)) {
    $duration = $firstIncident['duration'] ?? null;

    $last_incident = [
        'started_at'    => $firstIncident['startedAt'] ?? null,
        'resolved_at'   => $firstIncident['resolvedAt'] ?? null,
        'duration_s'    => is_numeric($duration) ? (int) $duration : null,
        'reason'        => $firstIncident['reason'] ?? null,
        'cause'         => $firstIncident['cause'] ?? null,
    ];
}

// Erfolgreiche Rückgabe (Monitor exestiert)
echo json_encode([
    'ok'                    => true,
    'domain'                => $domain,
    'exists'                => true,
    'monitor'               => $monitorResult['monitor'],
    'monitor_statistics'    => $monitorResult['statistics'] ?? null,
    'statistics'            => $statisticsResult,
    'incident_count'        => $incidentResult['count'] ?? 0,
    'last_incident'         => $last_incident,
    'incidents'             => array_slice($incidentResult['incidents'] ?? [], 0, 5),
    'fetched_at'            => date('c'),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
exit;
?>
