<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Credenciais do Asaas (cobrança Pix/cartão e Pix de repasse ao prestador).
 * Nunca versionar a chave — use o arquivo .env (asaas.apiKey, asaas.webhookToken).
 */
class Asaas extends BaseConfig
{
    /** Chave da API: $aact_hmlg_... (sandbox) ou $aact_prod_... (produção) */
    public string $apiKey = '';

    /** Token que o Asaas envia no cabeçalho asaas-access-token dos webhooks */
    public string $webhookToken = '';

    public function isConfigured(): bool
    {
        return str_starts_with(trim($this->apiKey), '$aact_');
    }

    public function sandbox(): bool
    {
        return str_contains($this->apiKey, '_hmlg_');
    }

    /** Identifica o ambiente Asaas (ids de cliente do sandbox não valem em produção) */
    public function ambiente(): string
    {
        return $this->sandbox() ? 'hmlg' : 'prod';
    }

    public function apiBase(): string
    {
        return $this->sandbox() ? 'https://api-sandbox.asaas.com/v3' : 'https://api.asaas.com/v3';
    }
}
