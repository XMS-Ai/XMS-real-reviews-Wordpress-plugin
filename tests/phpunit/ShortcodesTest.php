<?php
/**
 * Shortcode output: review data from the API is always escaped, and the
 * form never exposes the API key.
 *
 * @group shortcodes
 */
class ShortcodesTest extends WP_UnitTestCase
{
    use RR_HttpMock;

    private const XSS = '</script><script>alert(1)</script><img src=x onerror=alert(2)>';

    public function set_up(): void
    {
        parent::set_up();
        $this->set_up_http_mock();
        update_option('real_reviews_company_id', 'Com0000TEST');
    }

    private function serve_reviews(array $reviews): void
    {
        $this->respond_with(200, wp_json_encode(['key' => base64_encode(wp_json_encode($reviews))]));
    }

    public function test_all_shortcodes_are_registered(): void
    {
        foreach (['real_reviews', 'real_reviews_carousel', 'real_reviews_form', 'real_reviews_badge', 'real_reviews_featured', 'real_reviews_score'] as $tag) {
            $this->assertTrue(shortcode_exists($tag), $tag);
        }
    }

    public function test_form_never_contains_the_api_key(): void
    {
        update_option('real_reviews_api_key', 'super-secret-plugin-key');
        $html = do_shortcode('[real_reviews_form]');
        $this->assertStringContainsString('rr-form-wrap', $html);
        $this->assertStringNotContainsString('super-secret-plugin-key', $html);
    }

    public static function review_shortcodes(): array
    {
        return [
            'grid'     => ['[real_reviews]'],
            'carousel' => ['[real_reviews_carousel]'],
            'featured' => ['[real_reviews_featured]'],
            'badge'    => ['[real_reviews_badge]'],
            'score'    => ['[real_reviews_score]'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('review_shortcodes')]
    public function test_review_text_cannot_inject_markup(string $shortcode): void
    {
        $this->serve_reviews([[
            'guest_name'         => self::XSS,
            'comment'            => self::XSS,
            'comment_date'       => '2026-01-15',
            'product_evaluation' => '5',
            'reviewSite'         => 'Google',
        ]]);
        $html = do_shortcode($shortcode);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
    }

    public function test_grid_shows_an_api_error_safely(): void
    {
        $html = do_shortcode('[real_reviews]'); // no responder: network error
        $this->assertStringStartsWith('<p>Error: ', $html);
    }

    public function test_grid_says_when_there_are_no_reviews(): void
    {
        $this->serve_reviews([]);
        $this->assertSame('<p>No reviews found.</p>', do_shortcode('[real_reviews]'));
    }

    public function test_featured_honors_min_stars(): void
    {
        $this->serve_reviews([
            ['guest_name' => 'Low', 'comment' => 'Meh experience overall', 'product_evaluation' => '2', 'reviewSite' => 'Google'],
            ['guest_name' => 'High', 'comment' => 'Excellent experience', 'product_evaluation' => '5', 'reviewSite' => 'Google'],
        ]);
        $html = do_shortcode('[real_reviews_featured min_stars="4"]');
        $this->assertStringContainsString('Excellent experience', $html);
        $this->assertStringNotContainsString('Meh experience', $html);
    }

    /** Real API answer for a company with no active reviews: HTTP 200 {"error":1}. */
    public function test_company_without_reviews_sees_no_reviews_message_not_an_error(): void
    {
        foreach (['[real_reviews]', '[real_reviews_carousel]'] as $shortcode) {
            $this->respond_with(200, '{"error":1}');
            delete_transient('rr_cache_' . md5(rr_get_api_url()));
            $html = do_shortcode($shortcode);
            $this->assertStringNotContainsString('Error:', $html, $shortcode);
            $this->assertStringContainsString('No reviews found.', $html, $shortcode);
        }
    }
}
