<?php
/**
 * Review form submission: admin-ajax -> field checks -> API with the key from Settings.
 *
 * @group form
 */
class FormHandlerTest extends WP_Ajax_UnitTestCase
{
    use RR_HttpMock;

    private ?int $status = null;

    public function set_up(): void
    {
        parent::set_up();
        $this->set_up_http_mock();
        $this->status = null;
        add_filter('status_header', function ($header, $code) {
            $this->status = (int) $code;
            return $header;
        }, 10, 2);
        update_option('real_reviews_api_key', 'test-plugin-key');
        update_option('real_reviews_company_id', 'Com0000TEST');
        $_POST = [
            'star'     => '5',
            'name'     => 'Jane Doe',
            'email'    => 'jane@example.com',
            'message'  => 'Great service, very professional team.',
            'page_url' => home_url('/testimonials/'),
        ];
    }

    /** Runs the AJAX action and returns the decoded JSON answer. */
    private function submit(): array
    {
        try {
            $this->_handleAjax('rr_submit_review');
        } catch (WPAjaxDieContinueException $e) {
            // wp_send_json_* ends the request through wp_die(); the JSON is in _last_response.
        }
        return json_decode($this->_last_response, true);
    }

    public function test_action_is_available_to_logged_out_visitors(): void
    {
        $this->assertNotFalse(has_action('wp_ajax_nopriv_rr_submit_review', 'rr_ajax_submit_review'));
        $this->assertNotFalse(has_action('wp_ajax_rr_submit_review', 'rr_ajax_submit_review'));
    }

    public function test_missing_api_key_answers_503_and_calls_no_api(): void
    {
        update_option('real_reviews_api_key', '');
        $answer = $this->submit();
        $this->assertFalse($answer['success']);
        $this->assertSame('not_configured', $answer['data']['code']);
        $this->assertSame(503, $this->status);
        $this->assertSame([], $this->http_requests);
    }

    public static function invalid_inputs(): array
    {
        return [
            'star 0'           => ['star', '0'],
            'star 6'           => ['star', '6'],
            'empty name'       => ['name', ''],
            'name over 100'    => ['name', str_repeat('a', 101)],
            'invalid email'    => ['email', 'not-an-email'],
            'message under 10' => ['message', 'Too short'],
            'message over 500' => ['message', str_repeat('a', 501)],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_inputs')]
    public function test_invalid_input_answers_400_and_calls_no_api(string $field, string $value): void
    {
        $_POST[$field] = $value;
        $answer = $this->submit();
        $this->assertSame('invalid', $answer['data']['code']);
        $this->assertSame(400, $this->status);
        $this->assertSame([], $this->http_requests);
    }

    public function test_valid_review_is_forwarded_with_the_key_in_a_header(): void
    {
        $this->respond_with(200, '{"key":"ok"}');
        $answer = $this->submit();

        $this->assertTrue($answer['success']);
        $this->assertCount(1, $this->http_requests);
        $request = $this->http_requests[0];
        $this->assertSame(RR_SUITE_SUBMIT_URL, $request['url']);
        $this->assertSame('POST', $request['args']['method']);
        $this->assertSame('test-plugin-key', $request['args']['headers']['X-RR-Plugin-Key']);
        $this->assertSame([
            'CompanyId'   => 'Com0000TEST',
            'star'        => 5,
            'nameUser'    => 'Jane Doe',
            'emailUser'   => 'jane@example.com',
            'MessageUser' => 'Great service, very professional team.',
            'ReviewUrl'   => home_url('/testimonials/'),
        ], json_decode($request['args']['body'], true));
    }

    public function test_page_url_from_another_site_is_replaced_by_home(): void
    {
        $this->respond_with(200, '{"key":"ok"}');
        $_POST['page_url'] = 'https://attacker.example/phish';
        $this->submit();
        $body = json_decode($this->http_requests[0]['args']['body'], true);
        $this->assertSame(home_url('/'), $body['ReviewUrl']);
    }

    public function test_html_in_fields_is_stripped_before_forwarding(): void
    {
        $this->respond_with(200, '{"key":"ok"}');
        $_POST['name'] = '<b>Jane</b><script>x()</script>';
        $_POST['message'] = 'Great <script>alert(1)</script> service overall';
        $this->submit();
        $body = json_decode($this->http_requests[0]['args']['body'], true);
        $this->assertStringNotContainsString('<', $body['nameUser']);
        $this->assertStringNotContainsString('<script', $body['MessageUser']);
    }

    public static function api_failures(): array
    {
        return [
            'key rejected'   => [401, 'not_authorized', 502],
            'rate limited'   => [429, 'rate_limited', 429],
            'server error'   => [500, 'failed', 502],
            '200 without key'=> [200, 'failed', 502],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('api_failures')]
    public function test_api_failures_map_to_a_stable_error_code(int $api_status, string $code, int $status): void
    {
        $this->respond_with($api_status, $api_status === 200 ? '{}' : '{"error":"x"}');
        $answer = $this->submit();
        $this->assertFalse($answer['success']);
        $this->assertSame($code, $answer['data']['code']);
        $this->assertSame($status, $this->status);
    }

    public function test_unreachable_api_answers_502(): void
    {
        // No responder set: the mock returns a WP_Error, as a network failure would.
        $answer = $this->submit();
        $this->assertSame('unavailable', $answer['data']['code']);
        $this->assertSame(502, $this->status);
    }

    public function test_error_answers_never_leak_the_api_key(): void
    {
        $this->respond_with(401, '{"error":"invalid_plugin_key"}');
        $this->submit();
        $this->assertStringNotContainsString('test-plugin-key', $this->_last_response);
    }
}
