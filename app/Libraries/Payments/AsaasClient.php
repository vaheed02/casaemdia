<?php

namespace App\Libraries\Payments;

use Config\Asaas;
use RuntimeException;

/**
 * Cliente HTTP mínimo da API v3 do Asaas.
 */
class AsaasClient
{
    public function __construct(private Asaas $config = new Asaas())
    {
    }

    public function request(string $method, string $path, ?array $body = null): array
    {
        if (! $this->config->isConfigured()) {
            throw new RuntimeException('Asaas não configurado: defina asaas.apiKey no .env');
        }

        $ch = curl_init(rtrim($this->config->apiBase(), '/') . '/' . ltrim($path, '/'));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => [
                'access_token: ' . trim($this->config->apiKey),
                'Content-Type: application/json',
                'Accept: application/json',
                'User-Agent: casaemdia',
            ],
            CURLOPT_TIMEOUT        => 45,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Falha de comunicação com o Asaas: ' . $err);
        }

        $data = json_decode((string) $raw, true);
        if (! is_array($data)) {
            $data = [];
        }

        if ($code >= 400) {
            $erros = array_filter(array_map(
                static fn ($e) => is_array($e) ? ($e['description'] ?? $e['code'] ?? '') : '',
                $data['errors'] ?? []
            ));
            throw new AsaasException(
                $erros !== [] ? implode(' ', $erros) : 'Erro Asaas HTTP ' . $code,
                $code,
                (string) ($data['errors'][0]['code'] ?? '')
            );
        }

        return $data;
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $body = []): array
    {
        return $this->request('POST', $path, $body);
    }

    public function delete(string $path): array
    {
        return $this->request('DELETE', $path);
    }
}
