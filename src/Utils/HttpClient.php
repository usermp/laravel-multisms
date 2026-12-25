<?php

namespace Usermp\MultiSms\Utils;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

class HttpClient
{
    protected ClientInterface $client;

    /**
     * @param array $config
     * @param ClientInterface|null $client
     */
    public function __construct(array $config = [], ?ClientInterface $client = null)
    {
        $this->client = $client ?? new Client($config);
    }

    /**
     * @param string $method
     * @param string $url
     * @param array $options
     * @return mixed
     * @throws \Exception
     */
    public function request($method, $url, $options = [])
    {
        try {
            return $this->client->request($method, $url, $options);
        } catch (\Exception $e) {
            throw new \Exception("HTTP request failed: " . $e->getMessage());
        }
    }
}
