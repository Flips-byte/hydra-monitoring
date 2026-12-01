<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/services/getMonitors.php';
require_once __DIR__ . '/services/getIncidents.php';
require_once __DIR__ . '/services/getStatistics.php';

$apiKeyUtr = getenv('APIKEYUTR'); // v3 token (Bearer) 

// Without the key we can't call the API at all, so stop right here
if (!is_string($apiKeyUtr) || $apiKeyUtr === '') {
    echo json_encode([
        'ok' => false,
        'error' => 'Missing APIKEYUTR environment variable'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if(!isset($_GET['url']) || trim($_GET['url']) === '') {
    echo json_encode([
        'ok' => false,
        'error' => 'Missing url parameter'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

$inputDomainUrl = trim($_GET['url']);

// parse_url only gives us a host when there's a scheme, so add one if it's missing
if(!str_starts_with($inputDomainUrl, 'https://') && !str_starts_with($inputDomainUrl, 'http://')) {
    $inputDomainUrl = 'https://' . $inputDomainUrl;
}


$parsedDomainUrl = parse_url($inputDomainUrl);

if (!is_array($parsedDomainUrl) || empty($parsedDomainUrl['host'])) {
    echo json_encode(['ok' => false, 'error' => 'Invalid URL'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// Normalize the host: lowercase, no leading "www."
// getMonitors.php normalizes the monitor URLs the same way, otherwise the comparison there wouldn't match
$domain = strtolower($parsedDomainUrl['host'] ?? '');
$domain = preg_replace('/^www\./', '', $domain);

if($domain === '') {
    echo json_encode(['ok' => false, 'error' => 'Invalid Domain']);
    exit;
} 
$monitorResult = fetchMonitorData($domain, $apiKeyUtr);

// Something went wrong in the service (no connection, bad JSON, HTTP 401/500) -> hand its error back unchanged
if (!($monitorResult['ok'] ?? false)) {
    echo json_encode($monitorResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// The call worked, there's just no monitor for this domain. That's not an error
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

// The incidents endpoint needs the monitor id as an int
$monitor_id = (int) ($monitorResult['monitor']['id'] ?? 0);
$incidentResult = fetchIncidentData($monitor_id, $apiKeyUtr);

if (!($incidentResult['ok'] ?? false)) {
    echo json_encode($incidentResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

$statisticsResult = buildStatisticsData($incidentResult['incidents'] ?? []);


// Latest outage: the API hands back incidents newest first, so the first one is the one we want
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

// Monitor exists, send back everything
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
