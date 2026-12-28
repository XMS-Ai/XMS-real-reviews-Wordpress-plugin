<?php
/**
 * GESTIÓN DE API Y CACHÉ - REAL REVIEWS SUITE
 */

if (!defined('ABSPATH')) exit;

/* ==============================================================
   COMPANY AND API URLS
============================================================== */
/** Company saved in Settings, or '' when there is none. There is no default: the demo is shown only if it is saved. */
function rr_get_company_id() {
    return trim((string) get_option('real_reviews_company_id', ''));
}

function rr_get_api_url() {
    return 'https://api.realreviewsbyrp.com/6wlgncta5/' . rr_get_company_id();
}

function rr_get_business_api_url() {
    return 'https://api.realreviewsbyrp.com/2s5drk7x2/' . rr_get_company_id();
}

/* ==============================================================
   ACCESS FOR THE PAGES OF THE SITE
============================================================== */
/** How long a failed address is left alone, so that visits do not repeat the request. */
define('RR_SUITE_RETRY_WAIT', 10 * MINUTE_IN_SECONDS);

/** Reviews of the saved company, or WP_Error: 'not_configured' without a company, any other code when the API fails. */
function rr_get_reviews() {
    return rr_call_api('real_reviews_fetch_and_decode', rr_get_api_url());
}

/** Runs $fetch for the saved company, unless the same address failed a few minutes ago. */
function rr_call_api($fetch, $api_url) {
    if (rr_get_company_id() === '') {
        return new WP_Error('not_configured', 'Real Reviews: save the Company ID in Real Reviews > Settings.');
    }
    $fail_key = 'rr_fail_' . md5($api_url);
    $failure  = get_transient($fail_key);
    if ($failure !== false) return new WP_Error('retry_later', $failure);

    $data = $fetch($api_url);
    if (is_wp_error($data)) set_transient($fail_key, $data->get_error_message(), RR_SUITE_RETRY_WAIT);
    return $data;
}

/** What a page shows instead of the reviews. Technical details are only for administrators. */
function rr_reviews_error_html($error) {
    if (current_user_can('manage_options')) {
        return '<p>Error: ' . esc_html($error->get_error_message()) . ' (only administrators see this detail)</p>';
    }
    if ($error->get_error_code() === 'not_configured') return '';
    return '<p>Error: the reviews are not available right now.</p>';
}

/** Forgets the stored reviews and business info of the saved company, and any wait after a failure. */
function rr_clear_cache() {
    foreach ([rr_get_api_url() => 'rr_cache_', rr_get_business_api_url() => 'rr_cache_biz_'] as $url => $prefix) {
        delete_transient($prefix . md5($url));
        delete_transient('rr_fail_' . md5($url));
    }
}

/* ==============================================================
   BUSINESS INFO API
============================================================== */
function rr_get_business_info() {
    return rr_call_api('rr_fetch_business_info', rr_get_business_api_url());
}

function rr_fetch_business_info() {
    $api_url       = rr_get_business_api_url();
    $transient_key = 'rr_cache_biz_' . md5($api_url);
    $cached        = get_transient($transient_key);
    if ($cached !== false) return $cached;

    $response = wp_remote_get($api_url, ['timeout' => 15]);
    if (is_wp_error($response)) return $response;

    $body = wp_remote_retrieve_body($response);
    if (empty($body)) return new WP_Error('empty_body', 'Empty business info response.');

    $first   = json_decode($body, true);
    $decoded = null;

    if (!is_array($first) || !isset($first['key'])) {
        $maybe = base64_decode($body, true);
        if ($maybe !== false) $decoded = json_decode($maybe, true);
    } else {
        $decoded_key = base64_decode($first['key'], true);
        if ($decoded_key !== false) $decoded = json_decode($decoded_key, true);
        if (!is_array($decoded)) $decoded = json_decode($first['key'], true);
    }

    if (is_array($decoded)) {
        set_transient($transient_key, $decoded, 12 * HOUR_IN_SECONDS);
        return $decoded;
    }

    return new WP_Error('decode_error', 'Could not decode business info.');
}

/* ==============================================================
   FETCH DATA DESDE API (CON CACHÉ)
============================================================== */
function real_reviews_fetch_and_decode($api_url) {
    $transient_key = 'rr_cache_' . md5($api_url);
    $cached = get_transient($transient_key);
    
    // Si hay caché, la devolvemos de inmediato
    if ($cached !== false) return $cached;

    $response = wp_remote_get($api_url, ['timeout' => 15]);
    if (is_wp_error($response)) {
        return new WP_Error('http_error', $response->get_error_message());
    }
    // An error answer must not be stored for hours as "no reviews".
    $status = (int) wp_remote_retrieve_response_code($response);
    if ($status !== 200) {
        return new WP_Error('http_status', 'The API answered with status ' . $status . '.');
    }

    $body = wp_remote_retrieve_body($response);
    if (empty($body)) {
        return new WP_Error('empty_body', 'Respuesta vacía de la API.');
    }

    $first = json_decode($body, true);
    $decoded = null;

    if (is_array($first) && isset($first['error']) && !isset($first['key'])) {
        // The API answers {"error":1} (HTTP 200) when the company has no active
        // reviews: that is an empty list, not a failure. Cached like any result.
        $decoded = [];
    } elseif (!is_array($first) || !isset($first['key'])) {
        $maybe = base64_decode($body, true);
        if ($maybe !== false) {
            $decoded = json_decode($maybe, true);
        }
    } else {
        $decoded_key = base64_decode($first['key'], true);
        if ($decoded_key !== false) {
            $decoded = json_decode($decoded_key, true);
        }
        if (!is_array($decoded)) {
            $decoded = json_decode($first['key'], true);
        }
    }

    if (is_array($decoded)) {
        // Guardamos en caché por 12 horas
        set_transient($transient_key, $decoded, 12 * HOUR_IN_SECONDS);
        return $decoded;
    }

    return new WP_Error('decode_error', 'No se pudo decodificar la data de reseñas.');
}

/* ==============================================================
   JSON-LD SEO
============================================================== */
add_action('wp_head', function() {
    if (is_admin()) return;

    $data = rr_get_reviews();
    if(is_wp_error($data) || !is_array($data)) return;

    $reviews = array_values(array_filter($data, fn($r) => isset($r['comment'])));
    
    $jsonld = [
      '@context' => 'https://schema.org',
      '@type' => 'LocalBusiness',
      'name' => get_bloginfo('name'),
      'url' => get_site_url(),
      'review' => array_map(fn($r) => [
        '@type' => 'Review',
        'author' => ['@type' => 'Person', 'name' => $r['guest_name'] ?? 'Anonymous'],
        'reviewBody' => $r['comment'] ?? '',
        'reviewRating' => ['@type' => 'Rating', 'ratingValue' => intval($r['product_evaluation'] ?? 0), 'bestRating' => 5],
        'datePublished' => $r['comment_date'] ?? ''
      ], $reviews)
    ];
    
    echo '<script type="application/ld+json">' . wp_json_encode($jsonld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
});
