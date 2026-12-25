<?php

namespace Usermp\MultiSms\Providers;

use Usermp\MultiSms\Contracts\SmsProviderInterface;
use Usermp\MultiSms\Exceptions\SmsException;
use Usermp\MultiSms\Utils\HttpClient;

class FarazSmsProvider implements SmsProviderInterface
{
    protected HttpClient $httpClient;
    protected array $config;
    protected bool $down = false;

    /**
     * @param array $config
     * @param HttpClient|null $httpClient
     */
    public function __construct(array $config, ?HttpClient $httpClient = null)
    {
        $this->config = $config;
        $this->httpClient = $httpClient ?? new HttpClient([
            'base_uri' => 'https://api.farazsms.com/',
            'timeout' => 10,
            'headers' => [
                'Api-Key' => $this->config['api_key'],
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
        ]);
    }

    /**
     * @param string|int $number
     * @param string $message
     * @return mixed
     * @throws SmsException
     */
    public function sendMessage(string|int $number, string $message): mixed
    {
        if ($this->down) {
            throw new SmsException('Provider is down');
        }

        try {
            $response = $this->httpClient->request('POST', 'ws/v1/sms/simple', [
                'json' => [
                    'text' => $message,
                    'recipients' => [(string) $number],
                    'line_number' => $this->lineNumber(),
                    'number_format' => $this->numberFormat(),
                ],
            ]);
        } catch (\Exception $e) {
            $this->setDown();
            throw new SmsException($e->getMessage());
        }

        return $this->parseResponse($response);
    }

    /**
     * Send a pattern / OTP message.
     *
     * @param string|int $number
     * @param string $code
     * @param array $attributes
     * @return mixed
     * @throws SmsException
     */
    public function sendPattern(string|int $number, string $code, array $attributes = []): mixed
    {
        if ($this->down) {
            throw new SmsException('Provider is down');
        }

        try {
            $response = $this->httpClient->request('POST', 'ws/v1/sms/pattern', [
                'json' => [
                    'code' => $code,
                    'attributes' => $attributes,
                    'recipient' => (string) $number,
                    'line_number' => $this->lineNumber(),
                    'number_format' => $this->numberFormat(),
                ],
            ]);
        } catch (\Exception $e) {
            $this->setDown();
            throw new SmsException($e->getMessage());
        }

        return $this->parseResponse($response);
    }

    /**
     * @return void
     */
    public function setDown(): void
    {
        $this->down = true;
    }

    /**
     * @param mixed $response
     * @return mixed
     * @throws SmsException
     */
    protected function parseResponse(mixed $response): mixed
    {
        $statusCode = $response->getStatusCode();
        $content = json_decode($response->getBody(), true);

        if ($statusCode != 200 || ($content['status'] ?? null) !== 'success') {
            $this->setDown();
            $message = $content['message'] ?? 'Faraz SMS request failed';
            throw new SmsException(is_string($message) ? $message : 'Faraz SMS request failed');
        }

        return $content['data'] ?? $content;
    }

    /**
     * @return string
     */
    protected function lineNumber(): string
    {
        return (string) ($this->config['sender'] ?? $this->config['line_number'] ?? '');
    }

    /**
     * @return string
     */
    protected function numberFormat(): string
    {
        return (string) ($this->config['number_format'] ?? 'english');
    }
}
