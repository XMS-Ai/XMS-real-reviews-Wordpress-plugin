<?php
/**
 * Self-updater: reads version.json from the master branch on GitHub.
 *
 * @group updater
 */
class UpdaterTest extends WP_UnitTestCase
{
    use RR_HttpMock;

    private string $plugin_file;

    public function set_up(): void
    {
        parent::set_up();
        $this->set_up_http_mock();
        delete_transient('rrsuite_update_info');
        $this->plugin_file = plugin_basename(RR_SUITE_PATH . 'real-reviews-suite.php');
    }

    private function serve_manifest(string $version): void
    {
        $this->respond_with(200, wp_json_encode([
            'version'      => $version,
            'download_url' => 'https://github.com/XMS-Ai/XMS-real-reviews-Wordpress-plugin/archive/refs/heads/master.zip',
        ]));
    }

    public function test_manifest_is_read_from_the_master_branch(): void
    {
        $this->assertStringEndsWith('/master/version.json', RR_SUITE_UPDATE_URL);
    }

    public function test_newer_remote_version_is_offered_as_an_update(): void
    {
        $this->serve_manifest('999.0');
        $transient = rrsuite_check_for_update(new stdClass());
        $this->assertSame('999.0', $transient->response[$this->plugin_file]->new_version);
        $this->assertStringEndsWith('master.zip', $transient->response[$this->plugin_file]->package);
    }

    public function test_same_version_is_not_offered(): void
    {
        $this->serve_manifest(RR_SUITE_VERSION);
        $transient = (object) ['response' => [$this->plugin_file => (object) ['new_version' => 'stale']]];
        $transient = rrsuite_check_for_update($transient);
        $this->assertArrayNotHasKey($this->plugin_file, $transient->response);
    }

    public function test_bad_manifest_offers_nothing_and_is_not_cached(): void
    {
        $this->respond_with(200, '{"version":""}');
        $transient = rrsuite_check_for_update(new stdClass());
        $this->assertArrayNotHasKey($this->plugin_file, $transient->response);
        $this->assertFalse(get_transient('rrsuite_update_info'));
    }

    public function test_manifest_is_cached_between_checks(): void
    {
        $this->serve_manifest('999.0');
        rrsuite_get_remote_info();
        rrsuite_get_remote_info();
        $this->assertCount(1, $this->http_requests);
    }

    public function test_details_modal_only_answers_for_this_plugin(): void
    {
        $this->serve_manifest('999.0');
        $mine  = rrsuite_plugins_api_info(false, 'plugin_information', (object) ['slug' => dirname($this->plugin_file)]);
        $other = rrsuite_plugins_api_info(false, 'plugin_information', (object) ['slug' => 'another-plugin']);
        $this->assertSame('999.0', $mine->version);
        $this->assertFalse($other);
    }
}
