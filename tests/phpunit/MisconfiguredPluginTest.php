<?php
/**
 * A plugin that is not configured, or whose API or cache fails, publishes
 * nothing foreign, does not repeat requests and warns the administrator.
 *
 * @group misconfigured
 */
class MisconfiguredPluginTest extends WP_UnitTestCase
{
    use RR_HttpMock;

    private const SHORTCODES = ['[real_reviews]', '[real_reviews_carousel]', '[real_reviews_form]',
        '[real_reviews_badge]', '[real_reviews_featured]', '[real_reviews_score]'];

    public function set_up(): void
    {
        parent::set_up();
        $this->set_up_http_mock();
        foreach (['real_reviews_company_id', 'real_reviews_api_url', 'rr_cache_check'] as $option) {
            delete_option($option);
        }
        delete_transient('rrsuite_update_info');
    }

    private function serve(array $data): void
    {
        $this->respond_with(200, wp_json_encode(['key' => base64_encode(wp_json_encode($data))]));
    }

    private function head(): string
    {
        ob_start();
        do_action('wp_head');
        return ob_get_clean();
    }

    private function log_in(string $role): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => $role]));
    }

    private function notices(string $screen = 'dashboard'): string
    {
        set_current_screen($screen);
        rrsuite_check_cache();
        ob_start();
        rrsuite_admin_notices();
        return ob_get_clean();
    }

    public static function missing_company(): array
    {
        return ['never saved' => [null], 'saved empty' => [''], 'only spaces' => ['  ']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missing_company')]
    public function test_without_a_company_nothing_is_asked_or_published(?string $saved): void
    {
        if ($saved !== null) update_option('real_reviews_company_id', $saved);
        $this->serve([ApiHandlerTest::review()]);

        $this->assertStringNotContainsString('LocalBusiness', $this->head());
        foreach (self::SHORTCODES as $shortcode) {
            $this->assertSame('', do_shortcode($shortcode), $shortcode);
        }
        $this->assertSame([], $this->http_requests);
    }

    public function test_the_demo_is_shown_only_when_it_is_chosen(): void
    {
        update_option('real_reviews_company_id', 'Com0000DEMO');
        $this->serve([ApiHandlerTest::review()]);
        $this->assertStringContainsString('Great service!', do_shortcode('[real_reviews]'));
    }

    public function test_the_address_left_by_3_6_is_never_used(): void
    {
        update_option('real_reviews_api_url', 'https://api.realreviewsbyrp.com/6wlgncta5/OtherClient');
        $this->head();
        do_shortcode('[real_reviews]');
        $this->assertSame([], $this->http_requests);
        $this->assertFalse(get_option('real_reviews_company_id'));
    }

    public static function api_failures(): array
    {
        return [
            'unreachable'      => [null, ''],
            'empty body'       => [200, ''],
            'maintenance page' => [200, '<html>maintenance</html>'],
            'server error'     => [500, '{"error":1}'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('api_failures')]
    public function test_a_failing_api_is_asked_once(?int $status, string $body): void
    {
        update_option('real_reviews_company_id', 'Com0000TEST');
        if ($status !== null) $this->respond_with($status, $body);
        for ($visit = 0; $visit < 5; $visit++) {
            $this->head();
            do_shortcode('[real_reviews]');
        }
        $this->assertCount(1, $this->http_requests);
    }

    public function test_the_api_is_asked_again_after_the_wait(): void
    {
        update_option('real_reviews_company_id', 'Com0000TEST');
        do_shortcode('[real_reviews]');
        delete_transient('rr_fail_' . md5(rr_get_api_url())); // the wait is over
        $this->serve([ApiHandlerTest::review()]);
        $this->assertStringContainsString('Great service!', do_shortcode('[real_reviews]'));
    }

    public function test_the_wait_is_of_minutes_and_not_hours(): void
    {
        update_option('real_reviews_company_id', 'Com0000TEST');
        do_shortcode('[real_reviews]');
        $left = get_option('_transient_timeout_rr_fail_' . md5(rr_get_api_url())) - time();
        $this->assertGreaterThan(MINUTE_IN_SECONDS, $left);
        $this->assertLessThanOrEqual(15 * MINUTE_IN_SECONDS, $left);
    }

    public function test_failing_business_info_is_asked_once(): void
    {
        update_option('real_reviews_company_id', 'Com0000TEST');
        $reviews = ['body' => wp_json_encode(['key' => base64_encode(wp_json_encode([ApiHandlerTest::review()]))]),
            'headers' => [], 'response' => ['code' => 200, 'message' => ''], 'cookies' => [], 'filename' => null];
        $this->http_responder = fn($url) => str_contains($url, '/6wlgncta5/') ? $reviews : new WP_Error('http_request_failed', 'down');
        for ($visit = 0; $visit < 3; $visit++) {
            $this->assertStringContainsString('Great service!', do_shortcode('[real_reviews_carousel]'));
        }
        $this->assertCount(2, $this->http_requests, 'one for the reviews and one for the business');
    }

    public function test_technical_errors_are_only_for_the_administrator(): void
    {
        update_option('real_reviews_company_id', 'Com0000TEST');
        $this->http_responder = fn() => new WP_Error('http_request_failed', 'cURL error 28');
        foreach (['[real_reviews]', '[real_reviews_carousel]'] as $shortcode) {
            wp_set_current_user(0);
            $this->assertStringNotContainsString('cURL', do_shortcode($shortcode), 'visitor');
            $this->log_in('subscriber');
            $this->assertStringNotContainsString('cURL', do_shortcode($shortcode), 'subscriber');
            $this->log_in('administrator');
            $this->assertStringContainsString('cURL error 28', do_shortcode($shortcode), 'administrator, also during the wait');
        }
    }

    public function test_form_without_a_company_sends_nothing(): void
    {
        update_option('real_reviews_api_key', 'test-plugin-key');
        $_POST = ['star' => '5', 'name' => 'Jane', 'email' => 'jane@example.com', 'message' => 'Great service, very good.'];
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', fn() => function () { throw new WPDieException(''); });
        ob_start();
        try {
            rr_ajax_submit_review();
        } catch (WPDieException $e) {
            // wp_send_json_error() ends the request.
        }
        $answer = json_decode(ob_get_clean(), true);
        $this->assertSame('not_configured', $answer['data']['code']);
        $this->assertSame([], $this->http_requests);
    }

    public function test_github_down_is_asked_once_and_again_on_check_again(): void
    {
        for ($i = 0; $i < 12; $i++) rrsuite_check_for_update(new stdClass());
        $this->assertCount(1, $this->http_requests);

        $this->log_in('administrator');
        set_current_screen('update-core');
        $_GET['force-check'] = '1';
        rrsuite_get_remote_info();
        unset($_GET['force-check']);
        $this->assertCount(2, $this->http_requests);
    }

    public function test_admin_is_warned_when_the_company_is_missing(): void
    {
        $this->log_in('administrator');
        foreach (['dashboard', 'plugins', 'toplevel_page_rrsuite-main', 'real-reviews_page_real-reviews-settings'] as $screen) {
            $this->assertStringContainsString('Company ID', $this->notices($screen), $screen);
        }
        update_option('real_reviews_company_id', 'Com0000TEST');
        $this->assertSame('', $this->notices());
    }

    public function test_only_administrators_are_warned(): void
    {
        $this->log_in('editor');
        $this->assertSame('', $this->notices());
    }

    public function test_admin_is_asked_to_confirm_the_company_left_by_3_6(): void
    {
        $this->log_in('administrator');
        update_option('real_reviews_api_url', 'https://api.realreviewsbyrp.com/6wlgncta5/Other<b>Client');
        $notice = $this->notices();
        $this->assertStringContainsString('Other&lt;b&gt;Client', $notice);
        $this->assertStringContainsString('Confirm', $notice);
    }

    public function test_admin_is_warned_when_the_company_has_no_reviews_or_does_not_exist(): void
    {
        $this->log_in('administrator');
        update_option('real_reviews_company_id', 'NoExiste999');
        $this->respond_with(200, '{"error":1}');
        do_shortcode('[real_reviews]');
        $this->assertStringContainsString('NoExiste999', $this->notices());
    }

    public function test_admin_is_warned_when_the_cache_does_not_last(): void
    {
        $this->log_in('administrator');
        update_option('real_reviews_company_id', 'Com0000TEST');
        $this->notices();
        for ($page = 0; $page < 2; $page++) { // the stored value is gone on the next two pages
            delete_transient('rr_cache_check');
            $notice = $this->notices();
        }
        $this->assertStringContainsString('cannot store', $notice);
        $this->assertSame('', $this->notices(), 'the warning goes away when the cache works again');
    }

    public function test_emptying_the_cache_once_is_not_a_fault(): void
    {
        $this->log_in('administrator');
        update_option('real_reviews_company_id', 'Com0000TEST');
        $this->notices();
        delete_transient('rr_cache_check');
        $this->assertSame('', $this->notices());
    }

    public function test_settings_do_not_show_a_company_that_is_not_saved(): void
    {
        $this->log_in('administrator');
        ob_start();
        real_reviews_settings_page();
        $this->assertMatchesRegularExpression('/name="real_reviews_company_id"\s+value=""/', ob_get_clean());
    }

    public function test_changing_or_clearing_forgets_reviews_business_and_waits(): void
    {
        update_option('real_reviews_company_id', 'Com0000TEST');
        do_shortcode('[real_reviews]');
        rr_fetch_business_info();
        rr_clear_cache();
        $this->serve([ApiHandlerTest::review()]);
        $this->assertStringContainsString('Great service!', do_shortcode('[real_reviews_carousel]'));
        $this->assertCount(4, $this->http_requests);
    }
}
