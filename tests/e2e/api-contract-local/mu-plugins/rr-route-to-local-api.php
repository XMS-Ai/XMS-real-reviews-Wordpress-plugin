<?php
/**
 * Test-only: routes the plugin's hard-coded production API calls to the LOCAL
 * RealReviews API and blocks every other outgoing request, so a local run can
 * never read from or write to production.
 */
add_filter('pre_http_request', function ($pre, $args, $url) {
    $prod  = 'https://api.realreviewsbyrp.com/';
    $local = getenv('RR_LOCAL_API') ?: 'http://host.docker.internal:8001/';
    if (str_starts_with($url, $local)) {
        return $pre; // already local
    }
    if (str_starts_with($url, $prod)) {
        return wp_remote_request($local . substr($url, strlen($prod)), $args);
    }
    return new WP_Error('rr_e2e_blocked', 'Blocked outgoing request in local e2e: ' . $url);
}, 10, 3);
