<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Registro do crédito da comissão à plataforma no momento do repasse
 * (o admin define líquido e comissão; o líquido vai ao prestador e a comissão à plataforma).
 */
class ComissaoCreditada extends Migration
{
    public function up(): void
    {
        $campos = [];
        if (! $this->db->fieldExists('comissao_creditada_em', 'pagamentos')) {
            $campos['comissao_creditada_em'] = ['type' => 'DATETIME', 'null' => true];
        }
        if (! $this->db->fieldExists('repasse_admin_id', 'pagamentos')) {
            $campos['repasse_admin_id'] = ['type' => 'INT', 'unsigned' => true, 'null' => true];
        }
        if ($campos !== []) {
            $this->forge->addColumn('pagamentos', $campos);
        }

        // Repasses já registrados antes desta versão: comissão considerada creditada na data do repasse
        $this->db->query("UPDATE pagamentos SET comissao_creditada_em = payout_em
                          WHERE payout_status = 'pago' AND comissao_creditada_em IS NULL AND payout_em IS NOT NULL");
    }

    public function down(): void
    {
        foreach (['comissao_creditada_em', 'repasse_admin_id'] as $c) {
            if ($this->db->fieldExists($c, 'pagamentos')) {
                $this->forge->dropColumn('pagamentos', $c);
            }
        }
    }
}
