<?php
/**
 * Review form submission, server side.
 *
 * The visitor's browser posts to admin-ajax (`nopriv`: no login needed).
 * WordPress checks the fields and forwards the review to the RealReviews API
 * with the API key from Settings in the X-RR-Plugin-Key header. The key never
 * reaches the browser.
 */

if (!defined('ABSPATH')) exit;

function rr_ajax_submit_review() {
    nocache_headers();

    $api_key = (string) get_option('real_reviews_api_key', '');
    if ($api_key === '') {
        error_log('Real Reviews: no API key set (Real Reviews > Settings); review not sent.');
        wp_send_json_error(['code' => 'not_configured'], 503);
    }

    $company_id = rr_get_company_id();
    if ($company_id === '') {
        error_log('Real Reviews: no Company ID set (Real Reviews > Settings); review not sent.');
        wp_send_json_error(['code' => 'not_configured'], 503);
    }

    $star    = isset($_POST['star']) ? (int) $_POST['star'] : 0;
    $name    = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    $email   = sanitize_email(wp_unslash($_POST['email'] ?? ''));
    $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));

    $len = function_exists('mb_strlen') ? mb_strlen($message) : strlen($message);
    if ($star < 1 || $star > 5 || $name === '' || strlen($name) > 100 || !is_email($email) || $len < 10 || $len > 500) {
        wp_send_json_error(['code' => 'invalid'], 400);
    }

    // Origin: the page the form was on, only if it belongs to this site.
    $page_url = esc_url_raw(wp_unslash($_POST['page_url'] ?? ''));
    if (wp_parse_url($page_url, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
        $page_url = home_url('/');
    }

    $response = wp_remote_post(RR_SUITE_SUBMIT_URL, [
        'timeout' => 15,
        'headers' => [
            'Content-Type'    => 'application/json',
            'X-RR-Plugin-Key' => $api_key,
        ],
        'body' => wp_json_encode([
            'CompanyId'   => $company_id,
            'star'        => $star,
            'nameUser'    => $name,
            'emailUser'   => $email,
            'MessageUser' => $message,
            'ReviewUrl'   => $page_url,
        ]),
    ]);

    if (is_wp_error($response)) {
        error_log('Real Reviews: API unreachable: ' . $response->get_error_message());
        wp_send_json_error(['code' => 'unavailable'], 502);
    }

    $status = (int) wp_remote_retrieve_response_code($response);
    $body   = json_decode(wp_remote_retrieve_body($response), true);

    if ($status === 200 && !empty($body['key'])) {
        wp_send_json_success();
    }
    if ($status === 401) {
        error_log('Real Reviews: the API rejected the API key in Real Reviews > Settings.');
        wp_send_json_error(['code' => 'not_authorized'], 502);
    }
    if ($status === 429) {
        wp_send_json_error(['code' => 'rate_limited'], 429);
    }
    error_log('Real Reviews: unexpected API answer ' . $status);
    wp_send_json_error(['code' => 'failed'], 502);
}
add_action('wp_ajax_rr_submit_review',        'rr_ajax_submit_review');
add_action('wp_ajax_nopriv_rr_submit_review', 'rr_ajax_submit_review');
