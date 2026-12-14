<?php

namespace App\Libraries;

use App\Models\SettingModel;

class PipraPayService
{
    public const DEFAULT_BASE_URL = 'https://pay.nur-lab.com/api';

    public function getConfig(): array
    {
        $settingModel = new SettingModel();
        $rawBaseUrl = trim((string) $settingModel->getSetting('piprapay_base_url', ''));
        $baseUrl = rtrim($rawBaseUrl !== '' ? $rawBaseUrl : self::DEFAULT_BASE_URL, '/');
        $apiKey = trim((string) $settingModel->getSetting('piprapay_api_key', ''));

        return [
            'base_url' => $baseUrl,
            'api_key'  => $apiKey,
            'sandbox'  => (int) $settingModel->getSetting('piprapay_sandbox', 0),
        ];
    }

    public function createCheckoutSession(array $params): array
    {
        $config = $this->getConfig();
        if ($config['api_key'] === '') {
            return [
                'success'     => false,
                'payment_url' => null,
                'error'       => 'PipraPay API Key is missing. Please configure it in Payment Methods.',
            ];
        }

        $apiRoot = str_contains($config['base_url'], '/api')
            ? $config['base_url']
            : $config['base_url'] . '/api';

        $amount = number_format((float) ($params['amount'] ?? 0), 2, '.', '');
        $name = (string) ($params['customer_name'] ?? 'Customer');
        $email = (string) ($params['customer_email'] ?? 'customer@example.com');
        $phone = (string) ($params['customer_phone'] ?? '01700000000');

        $payload = [
            'full_name'      => $name,
            'email_mobile'   => $phone !== '' ? $phone : $email,
            'customer_name'  => $name,
            'customer_email' => $email,
            'customer_phone' => $phone,
            'mobile'         => $phone,
            'phone'          => $phone,
            'amount'         => $amount,
            'currency'       => (string) ($params['currency'] ?? 'BDT'),
            'metadata'       => $params['metadata'] ?? [],
            'redirect_url'   => (string) ($params['redirect_url'] ?? base_url()),
            'cancel_url'     => (string) ($params['cancel_url'] ?? $params['redirect_url'] ?? base_url()),
            'return_type'    => 'GET',
        ];

        if (!empty($params['webhook_url'])) {
            $payload['webhook_url'] = (string) $params['webhook_url'];
        }

        $endpoints = [
            $apiRoot . '/checkout/redirect',
            $apiRoot . '/create-charge',
        ];

        $lastError = 'Could not connect to PipraPay Gateway API endpoint.';
        foreach ($endpoints as $endpoint) {
            $res = $this->postJson($endpoint, $config['api_key'], $payload);
            if (!$res['ok']) {
                $lastError = $res['error'];
                continue;
            }

            $data = $res['data'];
            $paymentUrl = $data['pp_url']
                ?? ($data['data']['payment_url']
                ?? ($data['payment_url']
                ?? ($data['url'] ?? '')));

            if (!empty($paymentUrl) && filter_var($paymentUrl, FILTER_VALIDATE_URL)) {
                return [
                    'success'     => true,
                    'payment_url' => $paymentUrl,
                    'error'       => null,
                    'raw'         => $data,
                ];
            }

            $err = $data['message'] ?? ($data['error']['message'] ?? ($data['error'] ?? null));
            if ($err !== null) {
                $lastError = is_array($err) ? json_encode($err) : (string) $err;
            }

            // If endpoint returned 404 or endpoint not found, try the fallback endpoint
            if ($res['http_code'] !== 404 && !empty($data) && empty($paymentUrl) && $err !== null) {
                break;
            }
        }

        return [
            'success'     => false,
            'payment_url' => null,
            'error'       => $lastError,
        ];
    }

    public function verifyPayment(string $ppId): ?array
    {
        $config = $this->getConfig();
        if ($config['api_key'] === '' || $ppId === '') {
            return null;
        }

        $apiRoot = str_contains($config['base_url'], '/api')
            ? $config['base_url']
            : $config['base_url'] . '/api';

        $res = $this->postJson($apiRoot . '/verify-payments', $config['api_key'], ['pp_id' => $ppId]);
        return $res['ok'] ? $res['data'] : null;
    }

    private function postJson(string $endpoint, string $apiKey, array $payload): array
    {
        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
            'mh-piprapay-api-key: ' . $apiKey,
            'x-api-key: ' . $apiKey,
            'api-key: ' . $apiKey,
            'Authorization: Bearer ' . $apiKey,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false || $response === '') {
            return [
                'ok'        => false,
                'http_code' => $httpCode,
                'data'      => null,
                'error'     => $curlError !== '' ? ('Gateway connection error: ' . $curlError) : 'Empty response from PipraPay gateway.',
            ];
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            return [
                'ok'        => false,
                'http_code' => $httpCode,
                'data'      => null,
                'error'     => 'Invalid JSON response from PipraPay gateway (HTTP ' . $httpCode . ').',
            ];
        }

        return [
            'ok'        => true,
            'http_code' => $httpCode,
            'data'      => $decoded,
            'error'     => null,
        ];
    }
}
