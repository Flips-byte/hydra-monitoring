<?php
declare(strict_types=1);

function fetchMonitorData(string $domain, string $apiKeyUtr):array
{

$url_monitor = 'https://api.uptimerobot.com/v3/monitors?search=' . urlencode($domain);

$getMonitorRequest = curl_init($url_monitor);
curl_setopt_array($getMonitorRequest, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPGET        => true,
    CURLOPT_HTTPHEADER     => [
        'Accept: application/json',
        'Authorization: Bearer ' . $apiKeyUtr,
    ],
]);
$responseMonitorRequest = curl_exec($getMonitorRequest);
$errorMonitors    = curl_error($getMonitorRequest);
$httpCode = curl_getinfo($getMonitorRequest, CURLINFO_HTTP_CODE);

// cURL itself failed: network, SSL or timeout
if ($responseMonitorRequest === false) {
    return [
        'ok'        => false,
        'http_code' => $httpCode,
        'error'     => 'cURL request failed',
        'details'   => $errorMonitors 
    ];
}
// HTTP error (e.g. 401, 500)
if ($httpCode >= 400) {
    return [
        'ok' => false,
        'http_code' => $httpCode,
        'error' => 'HTTP error from API',
        'raw_string' => $responseMonitorRequest
    ];
}
$responseMonitorData = json_decode($responseMonitorRequest, true);

if (!is_array($responseMonitorData)) {
    return [
        'ok'         => false,
        'http_code'  => $httpCode,
        'error'      => 'Response is not valid JSON',
        'raw_string' => $responseMonitorRequest,
        'json_error' => json_last_error_msg(),
    ];
}
$extractMonitors = $responseMonitorData['data'] ?? [];

// If "data" isn't an array, treat it as empty
if (!is_array($extractMonitors)) {
    $extractMonitors = [];
}
// Nothing found at all
if (count($extractMonitors) === 0) {
    return [
        'ok'      => true,
        'domain'  => $domain,
        'exists'  => false,
        'monitor' => null,
    ];
}

// Narrow the hits down to the real matches.
// Why: UptimeRobot's "search" isn't exact, it also returns other monitors (sub-domains and so on).
// So we only keep monitors whose URL host is exactly the domain we asked for.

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

// Nothing matched exactly -> treat it as if there's no monitor
if (count($matchingMonitors) === 0) {
    return [
        'ok'      => true,
        'domain'  => $domain,
        'exists'  => false,
        'monitor' => null,
    ];
}

// Pick the "best" one out of the matches.
// Rule: prefer HTTPS, then HTTP, then just the first hit.

$selectedMonitor = null;

// prefer HTTPS
foreach ($matchingMonitors as $monitor) {
    if (isset($monitor['url']) && str_starts_with($monitor['url'], 'https://')) {
        $selectedMonitor = $monitor;
        break;
    }
}
// fall back to HTTP
if ($selectedMonitor === null) {
    foreach ($matchingMonitors as $monitor) {
        if (isset($monitor['url']) && str_starts_with($monitor['url'], 'http://')) {
            $selectedMonitor = $monitor;
            break;
        }
    }
}
// last fallback
if ($selectedMonitor === null) {
    $selectedMonitor = $matchingMonitors[0];
}

$monitor = $selectedMonitor;

// Only take the fields we actually need, missing ones become null

$monitorData = [
    'id'            => $monitor['id'] ?? null,
    'friendly_name' => $monitor['friendlyName'] ?? null,
    'status'        => $monitor['status'] ?? null,
];

// Same idea for the config fields
$statisticsData = [
    'type'                  => $monitor['type'] ?? null,
    'interval'              => $monitor['interval'] ?? null,
    'timeout'               => $monitor['timeout'] ?? null,
    'current_state_duration'=> $monitor['currentStateDuration'] ?? null,
    'last_incident_id'      => $monitor['lastIncidentId'] ?? null,
    'region'                => $monitor['regionalData']['REGION'][0] ?? null,
    'infrastructure'        => $monitor['regionalData']['INFRASTRUCTURE'] ?? null,
];

return [
    'ok'            => true,
    'domain'        => $domain,
    'exists'        => true,
    'monitor'       => $monitorData,
    'statistics'    => $statisticsData,
];
}
?>