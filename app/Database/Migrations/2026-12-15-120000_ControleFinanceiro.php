<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Controle financeiro: taxa cobrada pelo Mercado Pago em cada pagamento e
 * correção de pagamentos confirmados que ficaram fora da fila de repasse.
 */
class ControleFinanceiro extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('taxa_gateway', 'pagamentos')) {
            $this->forge->addColumn('pagamentos', [
                'taxa_gateway' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0, 'after' => 'valor_liquido_prestador'],
            ]);
        }

        // Serviço confirmado (capturado) sempre precisa de repasse ao prestador
        $this->db->query("UPDATE pagamentos SET payout_status = 'pendente'
                          WHERE status = 'capturado' AND payout_status = 'nao_aplicavel'");

        // Taxa do Mercado Pago dos pagamentos já aprovados (guardada no último retorno da API)
        $rows = $this->db->table('pagamentos')
            ->select('id, meta_json')
            ->whereIn('status', ['autorizado', 'capturado'])
            ->where('gateway', 'mercadopago')
            ->get()->getResultArray();

        foreach ($rows as $r) {
            $meta = json_decode((string) $r['meta_json'], true) ?: [];
            $taxa = \App\Libraries\Payments\MercadoPagoGateway::taxaDoPagamento($meta['last_payment'] ?? []);
            if ($taxa > 0) {
                $this->db->table('pagamentos')->where('id', $r['id'])->update(['taxa_gateway' => $taxa]);
            }
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('taxa_gateway', 'pagamentos')) {
            $this->forge->dropColumn('pagamentos', 'taxa_gateway');
        }
    }
}
