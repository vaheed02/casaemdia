<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Qual meio de pagamento a plataforma usa.
 * .env: pagamentos.gateway = asaas | mercadopago | mock
 * Vazio = segue mercadopago.driver (comportamento antigo).
 */
class Pagamentos extends BaseConfig
{
    public string $gateway = '';
}
