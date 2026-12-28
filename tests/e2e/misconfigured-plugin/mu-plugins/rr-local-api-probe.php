<?php
/**
 * Test-only: sends the plugin's production API calls to the LOCAL API, logs
 * each one, and blocks every other outgoing request. The `rr_probe_mode` option
 * simulates an API that is down or a WordPress that cannot store transients.
 */
add_filter('pre_http_request', function ($pre, $args, $url) {
    $prod  = 'https://api.realreviewsbyrp.com/';
    $local = 'http://host.docker.internal:8001/';
    if (str_starts_with($url, $local)) return $pre;
    if (!str_starts_with($url, $prod)) {
        file_put_contents('/tmp/rr-blocked.log', "$url\n", FILE_APPEND);
        return new WP_Error('rr_e2e_blocked', 'Blocked: ' . $url);
    }

    $path = substr($url, strlen($prod));
    file_put_contents('/tmp/rr-probe.log', "$path\n", FILE_APPEND);
    if (get_option('rr_probe_mode') === 'api-down') return new WP_Error('http_request_failed', 'Simulated: API down');
    return wp_remote_request($local . $path, $args);
}, 10, 3);

// A broken persistent object cache: WordPress trusts it, but nothing survives the request.
if (get_option('rr_probe_mode') === 'no-store') wp_using_ext_object_cache(true);
