<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Chave Pix do prestador para o repasse (qualquer banco), no lugar do e-mail do Mercado Pago.
 */
class ChavePixPrestador extends Migration
{
    public function up(): void
    {
        $campos = [];
        if (! $this->db->fieldExists('pix_tipo', 'perfis_prestador')) {
            $campos['pix_tipo'] = ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true];
        }
        if (! $this->db->fieldExists('pix_chave', 'perfis_prestador')) {
            $campos['pix_chave'] = ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true];
        }
        if ($campos !== []) {
            $this->forge->addColumn('perfis_prestador', $campos);
        }

        // Quem já tinha e-mail do Mercado Pago passa a ter esse e-mail como chave Pix (pode trocar no perfil)
        $rows = $this->db->table('perfis_prestador')
            ->select('id, mp_email')
            ->where('pix_chave IS NULL', null, false)
            ->where('mp_email IS NOT NULL', null, false)
            ->where('mp_email !=', '')
            ->get()->getResultArray();
        foreach ($rows as $r) {
            [$chave] = \App\Libraries\PixChave::normalizar('email', (string) $r['mp_email']);
            if ($chave !== null) {
                $this->db->table('perfis_prestador')->where('id', $r['id'])
                    ->update(['pix_tipo' => 'email', 'pix_chave' => $chave]);
            }
        }
    }

    public function down(): void
    {
        foreach (['pix_tipo', 'pix_chave'] as $c) {
            if ($this->db->fieldExists($c, 'perfis_prestador')) {
                $this->forge->dropColumn('perfis_prestador', $c);
            }
        }
    }
}
