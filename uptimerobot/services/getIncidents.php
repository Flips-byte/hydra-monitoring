<?php

declare(strict_types=1);

function fetchIncidentData(int $monitor_id, string $apiKeyUtr): array {

$url_incident = 'https://api.uptimerobot.com/v3/incidents?monitor_id=' . urlencode((string)$monitor_id); // .env datei anlegen

//cURL-Request vorbereiten
$getIncidentRequest = curl_init($url_incident);
curl_setopt_array($getIncidentRequest, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPGET        => true,
    CURLOPT_HTTPHEADER     => [
        'Accept: application/json',
        'Authorization: Bearer ' . $apiKeyUtr,
    ],
]);
//API-Request ausführen und Antwortdaten erfassen
$responseIncidentRequest = curl_exec($getIncidentRequest);
$errorIncidents    = curl_error($getIncidentRequest);
$httpCode = (int) curl_getinfo($getIncidentRequest, CURLINFO_HTTP_CODE);

// Wenn cURL Request gescheitert ist (Netzwerkfehler, SSL, Timeout)
if ($responseIncidentRequest === false) {
    return [
        'ok'        => false,
        'http_code' => $httpCode,
        'error'     => 'cURL request failed',
        'details'   => $errorIncidents,
    ];
}
// HTTP Fehler (z.B. 401, 500)
if ($httpCode >= 400) {
    return [
        'ok'         => false,
        'http_code'  => $httpCode,
        'error'      => 'HTTP error from API',
        'raw_string' => $responseIncidentRequest,
    ];
}
// JSON in ein Array umwandeln
$responseIncidentData = json_decode($responseIncidentRequest, true);

//Validierung, der API-Response, JSON decodierbar, ansonsten Abbruch 
if (!is_array($responseIncidentData)) {
    return [
        'ok'         => false,
        'http_code'  => $httpCode,
        'error'      => 'Response is not valid JSON',
        'raw_string' => $responseIncidentRequest,
        'json_error' => json_last_error_msg(),
    ];
}

//Incidents aus API - Response extrahieren 
$incidents = $responseIncidentData['data'] ?? [];
if(!is_array($incidents)){
    $incidents = [];
}

// Erfolgreiche RETURN-Rückgabe an die main-Datei
return [
    'ok'            => true,
    'monitor_id'    => $monitor_id,
    'count'         => count($incidents),
    'incidents'     => $incidents,
];
}
?>