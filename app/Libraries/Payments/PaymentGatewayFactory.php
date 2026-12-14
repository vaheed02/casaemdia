<?php

namespace App\Libraries\Payments;

use Config\MercadoPago;

class PaymentGatewayFactory
{
    public static function make(?string $driver = null): PaymentGatewayInterface
    {
        $cfg    = config(MercadoPago::class);
        $driver = strtolower(trim((string) ($driver ?? self::driverConfigurado())));

        if ($driver === 'asaas') {
            if (! config(\Config\Asaas::class)->isConfigured()) {
                throw new \RuntimeException('Asaas selecionado, mas asaas.apiKey está vazio no .env');
            }

            return new AsaasGateway();
        }

        if ($driver === 'mercadopago') {
            if (! $cfg->isConfigured()) {
                throw new \RuntimeException(
                    'Mercado Pago selecionado, mas mercadopago.accessToken está vazio no .env'
                );
            }

            return new MercadoPagoGateway();
        }

        // Fallback seguro para desenvolvimento (driver=mock)
        return new MockGateway();
    }

    /** pagamentos.gateway (asaas | mercadopago | mock); vazio = mercadopago.driver */
    private static function driverConfigurado(): string
    {
        $g = strtolower(trim(config(\Config\Pagamentos::class)->gateway));

        return $g !== '' ? $g : config(MercadoPago::class)->driver;
    }

    /**
     * Gateway de um pagamento já criado (cada um segue o meio em que foi cobrado).
     */
    public static function paraPagamento(?array $pag): PaymentGatewayInterface
    {
        $g = (string) ($pag['gateway'] ?? '');

        return in_array($g, ['asaas', 'mercadopago', 'mock'], true) ? self::make($g) : self::make();
    }

    public static function driverAtivo(): string
    {
        if (self::driverConfigurado() === 'asaas' && config(\Config\Asaas::class)->isConfigured()) {
            return 'asaas';
        }
        $cfg = config(MercadoPago::class);

        return $cfg->usaMercadoPago() ? 'mercadopago' : 'mock';
    }
}
