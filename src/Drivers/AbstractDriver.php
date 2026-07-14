<?php

namespace MohamedSaad\PaymentGateways\Drivers;

use GuzzleHttp\Client;
use MohamedSaad\PaymentGateways\Contracts\PaymentGatewayContract;
use MohamedSaad\PaymentGateways\Exceptions\PaymentGatewayException;

abstract class AbstractDriver implements PaymentGatewayContract
{
    protected Client $http;

    public function __construct(protected array $config)
    {
        $this->http = new Client([
            'base_uri' => rtrim($this->baseUrl(), '/') . '/',
            'timeout' => $this->config['timeout'] ?? 15,
        ]);
    }

    abstract protected function baseUrl(): string;

    protected function config(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    protected function requireConfig(string $key): mixed
    {
        $value = $this->config[$key] ?? null;

        if ($value === null || $value === '') {
            throw PaymentGatewayException::missingConfig($this->name(), $key);
        }

        return $value;
    }
}
