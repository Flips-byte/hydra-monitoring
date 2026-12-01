<?php

declare(strict_types=1);
/**
 * Builds the uptime/downtime numbers out of the incidents.
 *
 * Why?
 * - There is no real "stats" endpoint (the path we expected answers 404)
 * - Incidents are the reliable source for actual outages
 * - And uptime follows directly from downtime
 */
function buildStatisticsData(array $incidents): array{

// The windows, in seconds. We do the math in seconds because incidents come as timestamp + duration.
$window24h = 24 * 60 * 60;
$window7d  = 7  * 24 * 60 * 60;
$window30d = 30 * 24 * 60 * 60;

// "Now" is the end of every window, because we want the last 24h/7d/30d relative to this moment.
$now = time();

// Downtime sums per window, plus a separate outage count the reporting asks for.
$downtime24h = 0;
$downtime7d  = 0;
$downtime30d = 0;

$outages7d   = 0;
$outages30d  = 0;
// Not every incident is a "Downtime" one, so filter the rest out before they skew the numbers.

foreach ($incidents as $incident) {
    $type = $incident['type'] ?? null;
    if ($type !== 'Downtime') {
        continue;
    }

// ISO-8601 strings are no good for math, so turn start and end into unix timestamps.
$startedAtRaw = $incident['startedAt'] ?? null;
    if (!is_string($startedAtRaw) || $startedAtRaw === '') {
        continue; // no start time, no way to work out the interval
    }

$startTs = strtotime($startedAtRaw);
    if ($startTs === false) {
        continue; // broken date -> skip this one instead of blowing up
    }

// resolvedAt can be missing (outage still running) -> then the end is now
$resolvedAtRaw = $incident['resolvedAt'] ?? null;
$endTs = (is_string($resolvedAtRaw) && $resolvedAtRaw !== '')
        ? strtotime($resolvedAtRaw)
        : $now;

    if ($endTs === false) {
        $endTs = $now; // if resolvedAt doesn't parse, keep going with now
    }

// Safety check for inconsistent API data (end before start)
    if ($endTs < $startTs) {
        continue;
    }

// Count the outages that started inside the window.
// "Number of outages 7d/30d" is its own KPI, separate from the downtime sum.
    if ($startTs >= ($now - $window7d)) {
        $outages7d++;
    }
    if ($startTs >= ($now - $window30d)) {
        $outages30d++;
    }

// Downtime per window. An incident can stick out of the window, so only the overlapping seconds count.
$downtime24h += calcOverlapSeconds($startTs, $endTs, $now - $window24h, $now);
$downtime7d  += calcOverlapSeconds($startTs, $endTs, $now - $window7d,  $now);
$downtime30d += calcOverlapSeconds($startTs, $endTs, $now - $window30d, $now);
}

// Uptime follows from downtime, and the requirements ask for a percentage per period.
$uptime24h = calcUptimePct($window24h, $downtime24h);
$uptime7d  = calcUptimePct($window7d,  $downtime7d);
$uptime30d = calcUptimePct($window30d, $downtime30d);

// 30-day downtime in minutes, because that's the output format the requirements ask for.
$downtime30dMin = (int) floor($downtime30d / 60);

// One fixed array shape, so HydraMonitoring.php can just drop it into the response.
    return [
        'uptime_24h_pct'    => $uptime24h,
        'uptime_7d_pct'     => $uptime7d,
        'uptime_30d_pct'    => $uptime30d,
        'downtime_30d_min'  => $downtime30dMin,
        'outages_7d_count'  => $outages7d,
        'outages_30d_count' => $outages30d,
    ];
}

/**
 * Works out the overlap (in seconds) between an incident and a window.
 *
 * Why?
 * Outages don't start or end exactly at the window border -> without the overlap the sums would be wrong.
 */
function calcOverlapSeconds(int $startTs, int $endTs, int $windowStartTs, int $windowEndTs): int
{
    $overlapStart = max($startTs, $windowStartTs);
    $overlapEnd   = min($endTs, $windowEndTs);

    return max(0, $overlapEnd - $overlapStart);
}

/**
 * Turns downtime seconds into uptime percent, rounded to 2 decimals.
 *
 * Why?
 * - That's the KPI format the reporting expects (%).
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