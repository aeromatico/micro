<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Cliente de `api/v1/pay` de Aero Pay. */
class AeroPayApi
{
    private $baseUrl;
    private $apiKey;

    public function __construct($baseUrl, $apiKey)
    {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->apiKey = trim($apiKey);
    }

    public function createQr(array $payload)
    {
        return $this->request('POST', '/api/v1/pay/qr', $payload);
    }

    public function getQr($qrId)
    {
        return $this->request('GET', '/api/v1/pay/qr/' . (int) $qrId);
    }

    public function imageUrl($reference)
    {
        return $this->baseUrl . '/api/v1/pay/public/qr/' . rawurlencode($reference) . '/image';
    }

    /** @return array{ok: bool, data: array|null, error: string} */
    private function request($method, $path, ?array $payload = null)
    {
        $curl = curl_init($this->baseUrl . $path);
        $headers = ['Authorization: Bearer ' . $this->apiKey, 'Accept: application/json'];

        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 25,
        ]);

        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        $body = json_decode((string) $raw, true);
        $ok = $status >= 200 && $status < 300 && isset($body['data']);

        return [
            'ok'    => $ok,
            'data'  => $ok ? $body['data'] : null,
            'error' => $ok ? '' : 'HTTP ' . $status . ' ' . (isset($body['message']) ? $body['message'] : (isset($body['error']) ? $body['error'] : $curlError)),
        ];
    }
}
