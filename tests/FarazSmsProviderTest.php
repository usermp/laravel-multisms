<?php

namespace Usermp\MultiSms\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Usermp\MultiSms\Contracts\SmsProviderInterface;
use Usermp\MultiSms\Exceptions\SmsException;
use Usermp\MultiSms\Providers\FarazSmsProvider;
use Usermp\MultiSms\Utils\HttpClient;

class FarazSmsProviderTest extends TestCase
{
    private array $history = [];

    private array $config = [
        'api_key' => 'test-api-key',
        'sender' => '90008361',
        'number_format' => 'english',
    ];

    public function test_provider_implements_sms_provider_interface(): void
    {
        $provider = new FarazSmsProvider($this->config, $this->fakeHttpClient([]));

        $this->assertInstanceOf(SmsProviderInterface::class, $provider);
    }

    public function test_config_registers_farazsms_driver(): void
    {
        $config = require __DIR__ . '/../src/config/sms.php';

        $this->assertArrayHasKey('farazsms', $config['providers']);
        $this->assertSame(FarazSmsProvider::class, $config['providers']['farazsms']['class']);
        $this->assertArrayHasKey('api_key', $config['providers']['farazsms']['config']);
        $this->assertArrayHasKey('sender', $config['providers']['farazsms']['config']);
        $this->assertArrayHasKey('line_number', $config['providers']['farazsms']['config']);
        $this->assertArrayHasKey('pattern_code', $config['providers']['farazsms']['config']);
        $this->assertSame('english', $config['providers']['farazsms']['config']['number_format']);
    }

    public function test_send_message_posts_simple_sms_payload(): void
    {
        $provider = new FarazSmsProvider($this->config, $this->fakeHttpClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'message' => '',
                'data' => [
                    'id' => 6976329,
                    'type' => 'simple',
                    'status' => 'in-queue',
                    'metadata' => [],
                    'schedule' => null,
                ],
            ])),
        ]));

        $result = $provider->sendMessage('09123456789', 'Hello, World!');

        $this->assertSame(6976329, $result['id']);
        $this->assertCount(1, $this->history);

        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.farazsms.com/ws/v1/sms/simple', (string) $request->getUri());
        $this->assertSame('test-api-key', $request->getHeaderLine('Api-Key'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
        $this->assertSame([
            'text' => 'Hello, World!',
            'recipients' => ['09123456789'],
            'line_number' => '90008361',
            'number_format' => 'english',
        ], json_decode((string) $request->getBody(), true));
    }

    public function test_send_pattern_posts_otp_payload(): void
    {
        $provider = new FarazSmsProvider($this->config, $this->fakeHttpClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'message' => '',
                'data' => [
                    'id' => 6976329,
                    'type' => 'pattern',
                    'status' => 'in-queue',
                    'metadata' => [],
                    'schedule' => null,
                ],
            ])),
        ]));

        $result = $provider->sendPattern('09123456789', 'otp-pattern', ['code' => '123456']);

        $this->assertSame('pattern', $result['type']);
        $this->assertCount(1, $this->history);

        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.farazsms.com/ws/v1/sms/pattern', (string) $request->getUri());
        $this->assertSame('test-api-key', $request->getHeaderLine('Api-Key'));
        $this->assertSame([
            'code' => 'otp-pattern',
            'attributes' => ['code' => '123456'],
            'recipient' => '09123456789',
            'line_number' => '90008361',
            'number_format' => 'english',
        ], json_decode((string) $request->getBody(), true));
    }

    public function test_send_message_uses_line_number_when_sender_is_missing(): void
    {
        $config = [
            'api_key' => 'test-api-key',
            'line_number' => '50002178584000',
        ];

        $provider = new FarazSmsProvider($config, $this->fakeHttpClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'message' => '',
                'data' => ['id' => 1],
            ])),
        ]));

        $provider->sendMessage(9123456789, 'Hello');

        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('50002178584000', $payload['line_number']);
        $this->assertSame(['9123456789'], $payload['recipients']);
        $this->assertSame('english', $payload['number_format']);
    }

    public function test_send_message_throws_sms_exception_on_api_error(): void
    {
        $provider = new FarazSmsProvider($this->config, $this->fakeHttpClient([
            new Response(401, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'error',
                'message' => 'Api-Key not valid',
                'data' => null,
            ])),
        ]));

        $this->expectException(SmsException::class);
        $this->expectExceptionMessage('Api-Key not valid');

        $provider->sendMessage('09123456789', 'Hello, World!');
    }

    public function test_send_message_throws_sms_exception_when_provider_is_down(): void
    {
        $provider = new FarazSmsProvider($this->config, $this->fakeHttpClient([]));
        $provider->setDown();

        $this->expectException(SmsException::class);
        $this->expectExceptionMessage('Provider is down');

        $provider->sendMessage('09123456789', 'Hello, World!');
    }

    public function test_http_client_sets_farazsms_headers_and_base_uri(): void
    {
        $provider = new FarazSmsProvider($this->config);

        $httpClient = (new \ReflectionClass($provider))->getProperty('httpClient');
        $httpClient->setAccessible(true);
        $clientProperty = (new \ReflectionClass(HttpClient::class))->getProperty('client');
        $clientProperty->setAccessible(true);

        /** @var Client $client */
        $client = $clientProperty->getValue($httpClient->getValue($provider));

        $this->assertSame('https://api.farazsms.com/', (string) $client->getConfig('base_uri'));
        $this->assertSame('test-api-key', $client->getConfig('headers')['Api-Key']);
        $this->assertSame('application/json', $client->getConfig('headers')['Content-Type']);
        $this->assertSame('application/json', $client->getConfig('headers')['Accept']);
    }

    private function fakeHttpClient(array $responses): HttpClient
    {
        $this->history = [];
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->history));

        $client = new Client([
            'handler' => $stack,
            'base_uri' => 'https://api.farazsms.com/',
            'http_errors' => false,
            'headers' => [
                'Api-Key' => $this->config['api_key'],
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
        ]);

        return new HttpClient([], $client);
    }
}
