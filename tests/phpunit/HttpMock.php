<?php
/**
 * Intercepts every outgoing wp_remote_* call through the native
 * `pre_http_request` filter: no test ever reaches the network.
 */
trait RR_HttpMock
{
    /** @var array<int, array{url: string, args: array}> */
    protected array $http_requests = [];
    /** @var callable|null */
    protected $http_responder = null;

    protected function set_up_http_mock(): void
    {
        $this->http_requests = [];
        $this->http_responder = null;
        add_filter('pre_http_request', [$this, 'intercept_http'], 10, 3);
    }

    public function intercept_http($pre, $args, $url)
    {
        $this->http_requests[] = ['url' => $url, 'args' => $args];
        if ($this->http_responder === null) {
            return new WP_Error('http_blocked', 'Unexpected HTTP call in test: ' . $url);
        }
        return ($this->http_responder)($url, $args);
    }

    protected function respond_with(int $status, string $body): void
    {
        $this->http_responder = fn() => [
            'headers'  => [],
            'body'     => $body,
            'response' => ['code' => $status, 'message' => ''],
            'cookies'  => [],
            'filename' => null,
        ];
    }
}
