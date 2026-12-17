<?php

namespace App\Models;

use CodeIgniter\Model;

class PagamentoModel extends Model
{
    protected $table         = 'pagamentos';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'agendamento_id', 'gateway', 'gateway_ref', 'status',
        'valor_bruto', 'valor_comissao', 'valor_liquido_prestador',
        'autorizado_em', 'capturado_em',
        'mp_preference_id', 'mp_payment_id', 'mp_status', 'checkout_url',
        'payout_status', 'payout_ref', 'payout_em', 'payout_nota', 'meta_json',
        'comissao_creditada_em', 'repasse_admin_id', 'taxa_gateway',
    ];

    public function doAgendamento(int $agendamentoId): ?array
    {
        return $this->where('agendamento_id', $agendamentoId)->first();
    }

    public function listarComDetalhes(?string $status = null): array
    {
        $builder = $this->db->table('pagamentos pg')
            ->select('pg.*, a.data_servico, a.tipo_servico, a.status AS agendamento_status,
                      c.nome AS cliente_nome, p.nome AS prestador_nome')
            ->join('agendamentos a', 'a.id = pg.agendamento_id')
            ->join('usuarios c', 'c.id = a.cliente_id')
            ->join('usuarios p', 'p.id = a.prestador_id')
            ->orderBy('pg.id', 'DESC');

        if ($status) {
            $builder->where('pg.status', $status);
        }

        return $builder->get()->getResultArray();
    }

    /** Data contábil do pagamento (quando o cliente pagou). */
    private const DATA_PAG = 'COALESCE(pg.autorizado_em, pg.created_at)';

    /**
     * Totais financeiros da plataforma, no período opcional [ini, fim] (datas Y-m-d).
     * Todos os cartões do admin usam este cálculo, para os números baterem entre as telas.
     */
    /**
     * Pix do Asaas devolvido ao cliente: o valor volta inteiro, mas a taxa do recebimento não.
     * No cartão devolvido, o Asaas não cobrou taxa.
     */
    private const PIX_DEVOLVIDO = "pg.gateway = 'asaas' AND pg.status = 'estornado' AND pg.mp_status = 'REFUNDED'
        AND JSON_UNQUOTE(JSON_EXTRACT(pg.meta_json, '$.ultima_cobranca.billingType')) = 'PIX'";

    public function totaisPlataforma(?string $ini = null, ?string $fim = null): array
    {
        $b = $this->db->table('pagamentos pg')->select("
            COALESCE(SUM(CASE WHEN " . self::PIX_DEVOLVIDO . " THEN pg.taxa_gateway END),0)                         AS taxas_devolvidos,
            COALESCE(SUM(CASE WHEN pg.status IN ('autorizado','capturado') THEN pg.valor_bruto END),0)              AS recebido,
            COALESCE(SUM(CASE WHEN pg.status IN ('autorizado','capturado') THEN pg.taxa_gateway END),0)             AS taxas,
            COALESCE(SUM(CASE WHEN pg.status IN ('autorizado','capturado') THEN 1 ELSE 0 END),0)                    AS qtd,
            COALESCE(SUM(CASE WHEN pg.status = 'autorizado' THEN pg.valor_bruto END),0)                             AS retido_aguardando_servico,
            COALESCE(SUM(CASE WHEN pg.status = 'autorizado' THEN pg.valor_liquido_prestador END),0)                 AS liquido_em_andamento,
            COALESCE(SUM(CASE WHEN pg.status = 'autorizado' THEN pg.valor_comissao END),0)                          AS comissao_em_andamento,
            COALESCE(SUM(CASE WHEN pg.status = 'capturado' AND pg.payout_status <> 'pago' THEN pg.valor_liquido_prestador END),0) AS a_repassar,
            COALESCE(SUM(CASE WHEN pg.status = 'capturado' AND pg.payout_status <> 'pago' THEN pg.valor_comissao END),0)          AS comissao_a_creditar,
            COALESCE(SUM(CASE WHEN pg.status = 'capturado' AND pg.payout_status <> 'pago' THEN 1 ELSE 0 END),0)                   AS qtd_a_repassar,
            COALESCE(SUM(CASE WHEN pg.payout_status = 'pago' THEN pg.valor_liquido_prestador END),0)                AS repassado,
            COALESCE(SUM(CASE WHEN pg.payout_status = 'pago' THEN pg.valor_comissao END),0)                         AS comissao_creditada,
            COALESCE(SUM(CASE WHEN pg.payout_status = 'pago' THEN pg.taxa_gateway END),0)                           AS taxas_creditadas,
            COALESCE(SUM(CASE WHEN pg.payout_status = 'pago' THEN 1 ELSE 0 END),0)                                  AS qtd_repassado
        ");
        $this->filtrarPeriodo($b, $ini, $fim);
        $t = array_map('floatval', $b->get()->getRowArray() ?: []);

        // Lucro da plataforma = comissões creditadas − taxas desses pagamentos − taxas perdidas em devoluções
        $t['lucro_liquido'] = round($t['comissao_creditada'] - $t['taxas_creditadas'] - $t['taxas_devolvidos'], 2);
        // O que deve estar na conta de pagamentos (dinheiro recebido que ainda não saiu)
        $t['saldo_esperado_mp'] = round($t['recebido'] - $t['taxas'] - $t['taxas_devolvidos'] - $t['repassado'], 2);
        $t['saldo_prestadores'] = round($t['a_repassar'] + $t['liquido_em_andamento'], 2);
        $t['saldo_plataforma']  = round($t['saldo_esperado_mp'] - $t['saldo_prestadores'], 2);

        // Chaves antigas usadas por outras telas
        $t['bruto']    = $t['recebido'];
        $t['comissao'] = $t['comissao_creditada'];
        $t['liquido']  = $t['repassado'];

        return $t;
    }

    /** Pagamentos recebidos no período, com situação financeira. */
    public function extrato(?string $ini = null, ?string $fim = null): array
    {
        $b = $this->db->table('pagamentos pg')
            ->select('pg.*, ' . self::DATA_PAG . ' AS data_pagamento, a.tipo_servico, a.data_servico, a.status AS agendamento_status,
                      c.nome AS cliente_nome, p.nome AS prestador_nome')
            ->join('agendamentos a', 'a.id = pg.agendamento_id')
            ->join('usuarios c', 'c.id = a.cliente_id')
            ->join('usuarios p', 'p.id = a.prestador_id')
            ->whereIn('pg.status', ['autorizado', 'capturado'])
            ->orderBy('data_pagamento', 'DESC');
        $this->filtrarPeriodo($b, $ini, $fim);

        return $b->get()->getResultArray();
    }

    /** Resumo por prestador no período: quanto já foi repassado e quanto falta. */
    public function porPrestador(?string $ini = null, ?string $fim = null): array
    {
        $b = $this->db->table('pagamentos pg')
            ->select("p.id, p.nome AS prestador_nome, pf.pix_tipo, pf.pix_chave, COUNT(*) AS qtd,
                      COALESCE(SUM(CASE WHEN pg.payout_status = 'pago' THEN pg.valor_liquido_prestador END),0) AS repassado,
                      COALESCE(SUM(CASE WHEN pg.status = 'capturado' AND pg.payout_status <> 'pago' THEN pg.valor_liquido_prestador END),0) AS a_repassar,
                      COALESCE(SUM(CASE WHEN pg.status = 'autorizado' THEN pg.valor_liquido_prestador END),0) AS em_andamento,
                      COALESCE(SUM(pg.valor_comissao),0) AS comissao")
            ->join('agendamentos a', 'a.id = pg.agendamento_id')
            ->join('usuarios p', 'p.id = a.prestador_id')
            ->join('perfis_prestador pf', 'pf.usuario_id = p.id', 'left')
            ->whereIn('pg.status', ['autorizado', 'capturado'])
            ->groupBy('p.id, p.nome, pf.pix_tipo, pf.pix_chave')
            ->orderBy('a_repassar', 'DESC');
        $this->filtrarPeriodo($b, $ini, $fim);

        return $b->get()->getResultArray();
    }

    private function filtrarPeriodo($builder, ?string $ini, ?string $fim): void
    {
        // Expressão sem escape, mas a data sempre entre aspas (escape do valor)
        if ($ini !== null) {
            $builder->where(self::DATA_PAG . ' >= ' . $this->db->escape($ini . ' 00:00:00'), null, false);
        }
        if ($fim !== null) {
            $builder->where(self::DATA_PAG . ' <= ' . $this->db->escape($fim . ' 23:59:59'), null, false);
        }
    }

    public function aRepassar(): array
    {
        return $this->db->table('pagamentos pg')
            ->select('pg.*, a.data_servico, a.tipo_servico, c.nome AS cliente_nome, p.nome AS prestador_nome, pf.pix_tipo, pf.pix_chave')
            ->join('agendamentos a', 'a.id = pg.agendamento_id')
            ->join('usuarios c', 'c.id = a.cliente_id')
            ->join('usuarios p', 'p.id = a.prestador_id')
            ->join('perfis_prestador pf', 'pf.usuario_id = a.prestador_id', 'left')
            ->where('pg.status', 'capturado')
            ->where('pg.payout_status !=', 'pago')
            ->orderBy('pg.capturado_em', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Serviços concluídos aguardando confirmação do cliente (ou travados)
     * — admin pode liberar para a fila de repasse sem webhook.
     */
    public function aguardandoLiberacao(): array
    {
        return $this->db->table('pagamentos pg')
            ->select('pg.*, a.data_servico, a.tipo_servico, a.status AS agendamento_status,
                      c.nome AS cliente_nome, p.nome AS prestador_nome')
            ->join('agendamentos a', 'a.id = pg.agendamento_id')
            ->join('usuarios c', 'c.id = a.cliente_id')
            ->join('usuarios p', 'p.id = a.prestador_id')
            ->whereIn('a.status', ['aguardando_confirmacao', 'em_andamento', 'aceito'])
            ->whereIn('pg.status', ['autorizado', 'capturado', 'pendente'])
            ->orderBy('a.id', 'DESC')
            ->get()
            ->getResultArray();
    }

    /**
     * Ganhos do prestador: só conta como recebido depois que o admin registra o repasse.
     */
    public function ganhosPrestador(int $prestadorId): array
    {
        $row = $this->db->table('pagamentos pg')
            ->select("COALESCE(SUM(CASE WHEN pg.payout_status = 'pago' THEN pg.valor_liquido_prestador END),0) AS total_recebido,
                      COALESCE(SUM(CASE WHEN pg.status = 'capturado' AND pg.payout_status <> 'pago' THEN pg.valor_liquido_prestador END),0) AS a_receber,
                      COALESCE(SUM(CASE WHEN pg.status = 'autorizado' THEN pg.valor_liquido_prestador END),0) AS em_andamento,
                      COALESCE(SUM(CASE WHEN pg.status IN ('autorizado','capturado') THEN pg.valor_comissao END),0) AS total_comissao,
                      COALESCE(SUM(CASE WHEN pg.payout_status = 'pago' THEN 1 ELSE 0 END),0) AS qtd")
            ->join('agendamentos a', 'a.id = pg.agendamento_id')
            ->where('a.prestador_id', $prestadorId)
            ->get()
            ->getRowArray();

        return array_map('floatval', $row ?: ['total_recebido' => 0, 'a_receber' => 0, 'em_andamento' => 0, 'total_comissao' => 0, 'qtd' => 0]);
    }
}
