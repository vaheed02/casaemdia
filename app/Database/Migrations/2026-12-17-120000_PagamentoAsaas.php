<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Asaas: CPF/CNPJ do pagador (exigido pelo Asaas) e id do cliente no Asaas.
 */
class PagamentoAsaas extends Migration
{
    public function up(): void
    {
        $campos = [];
        if (! $this->db->fieldExists('cpf_cnpj', 'usuarios')) {
            $campos['cpf_cnpj'] = ['type' => 'VARCHAR', 'constraint' => 14, 'null' => true];
        }
        if (! $this->db->fieldExists('asaas_customer_id', 'usuarios')) {
            $campos['asaas_customer_id'] = ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true];
        }
        if ($campos !== []) {
            $this->forge->addColumn('usuarios', $campos);
        }
    }

    public function down(): void
    {
        foreach (['cpf_cnpj', 'asaas_customer_id'] as $c) {
            if ($this->db->fieldExists($c, 'usuarios')) {
                $this->forge->dropColumn('usuarios', $c);
            }
        }
    }
}
