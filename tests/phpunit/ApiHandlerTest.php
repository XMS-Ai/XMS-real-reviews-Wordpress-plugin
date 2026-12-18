<?php
/**
 * Review fetching, decoding, caching and the JSON-LD SEO block.
 *
 * @group api
 */
class ApiHandlerTest extends WP_UnitTestCase
{
    use RR_HttpMock;

    public function set_up(): void
    {
        parent::set_up();
        $this->set_up_http_mock();
        update_option('real_reviews_company_id', 'Com0000TEST');
    }

    public static function review(array $overrides = []): array
    {
        return array_merge([
            'guest_name'         => 'John Smith',
            'comment'            => 'Great service!',
            'comment_date'       => '2026-01-15',
            'product_evaluation' => '5',
            'reviewSite'         => 'Google',
        ], $overrides);
    }

    public function test_api_urls_use_the_company_option(): void
    {
        $this->assertSame('https://api.realreviewsbyrp.com/6wlgncta5/Com0000TEST', rr_get_api_url());
        $this->assertSame('https://api.realreviewsbyrp.com/2s5drk7x2/Com0000TEST', rr_get_business_api_url());
    }

    public function test_decodes_a_base64_payload_wrapped_in_key(): void
    {
        $reviews = [self::review()];
        $this->respond_with(200, wp_json_encode(['key' => base64_encode(wp_json_encode($reviews))]));
        $this->assertSame($reviews, real_reviews_fetch_and_decode(rr_get_api_url()));
    }

    public function test_decodes_plain_json_wrapped_in_key(): void
    {
        $reviews = [self::review()];
        $this->respond_with(200, wp_json_encode(['key' => wp_json_encode($reviews)]));
        $this->assertSame($reviews, real_reviews_fetch_and_decode(rr_get_api_url()));
    }

    public function test_decodes_a_bare_base64_body(): void
    {
        $reviews = [self::review()];
        $this->respond_with(200, base64_encode(wp_json_encode($reviews)));
        $this->assertSame($reviews, real_reviews_fetch_and_decode(rr_get_api_url()));
    }

    public function test_result_is_cached_and_the_api_is_called_once(): void
    {
        $this->respond_with(200, wp_json_encode(['key' => base64_encode(wp_json_encode([self::review()]))]));
        real_reviews_fetch_and_decode(rr_get_api_url());
        real_reviews_fetch_and_decode(rr_get_api_url());
        $this->assertCount(1, $this->http_requests);
        $this->assertNotFalse(get_transient('rr_cache_' . md5(rr_get_api_url())));
    }

    public function test_errors_return_wp_error_and_are_not_cached(): void
    {
        $url = rr_get_api_url();

        $result = real_reviews_fetch_and_decode($url); // no responder: network error
        $this->assertWPError($result);
        $this->assertSame('http_error', $result->get_error_code());

        $this->respond_with(200, '');
        $this->assertSame('empty_body', real_reviews_fetch_and_decode($url)->get_error_code());

        $this->respond_with(200, '<html>maintenance</html>');
        $this->assertSame('decode_error', real_reviews_fetch_and_decode($url)->get_error_code());

        $this->assertFalse(get_transient('rr_cache_' . md5($url)));
    }

    /** Captures only the JSON-LD block this plugin prints in wp_head. */
    private function json_ld_block(): string
    {
        ob_start();
        do_action('wp_head');
        $head = ob_get_clean();
        $start = strpos($head, '<script type="application/ld+json">');
        $this->assertNotFalse($start, 'JSON-LD block not printed');
        return substr($head, $start);
    }

    public function test_json_ld_lists_the_reviews(): void
    {
        $this->respond_with(200, wp_json_encode(['key' => base64_encode(wp_json_encode([self::review()]))]));
        $block = $this->json_ld_block();
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $block, $m);
        $data = json_decode($m[1], true);
        $this->assertSame('LocalBusiness', $data['@type']);
        $this->assertSame('Great service!', $data['review'][0]['reviewBody']);
        $this->assertSame(5, $data['review'][0]['reviewRating']['ratingValue']);
    }

    /**
     * Review text comes from a public form. It must never be able to close the
     * JSON-LD <script> element and inject markup into the client's site.
     */
    public function test_json_ld_cannot_be_broken_out_of_by_a_review_comment(): void
    {
        $payload = '</script><script>alert(document.cookie)</script>';
        $this->respond_with(200, wp_json_encode(['key' => base64_encode(wp_json_encode([
            self::review(['comment' => $payload, 'guest_name' => $payload]),
        ]))]));
        $block = $this->json_ld_block();
        $this->assertStringNotContainsString('<script>alert(document.cookie)', $block);
        $this->assertSame(1, substr_count($block, '<script'), 'only the JSON-LD script element may be opened');
    }

    /*
     * API contract, verified against the RealReviews API code and a local run
     * (2026-12-18): GET /6wlgncta5/{id} answers HTTP 200 {"error":1} when the
     * company has no active reviews (or does not exist), and {"key": base64}
     * otherwise. It never answers raw JSON or an empty list.
     */
    public function test_api_no_reviews_answer_is_an_empty_cached_list(): void
    {
        $this->respond_with(200, '{"error":1}');
        $this->assertSame([], real_reviews_fetch_and_decode(rr_get_api_url()));
        $this->assertSame([], real_reviews_fetch_and_decode(rr_get_api_url()));
        $this->assertCount(1, $this->http_requests, 'a company without reviews must not hit the API on every page view');
    }

    /** The API serializes PDO rows fetched with FETCH_BOTH: every column also appears under a numeric key. */
    public function test_rows_with_duplicate_numeric_keys_are_handled(): void
    {
        $row = [];
        foreach (array_values(self::review()) as $i => $value) {
            $row[array_keys(self::review())[$i]] = $value;
            $row[(string) $i] = $value;
        }
        $this->respond_with(200, wp_json_encode(['key' => base64_encode(wp_json_encode([$row]))]));
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $this->json_ld_block(), $m);
        $data = json_decode($m[1], true);
        $this->assertSame('Great service!', $data['review'][0]['reviewBody']);
        $this->assertSame('John Smith', $data['review'][0]['author']['name']);
    }
}
