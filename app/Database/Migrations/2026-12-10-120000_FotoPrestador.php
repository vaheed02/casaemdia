<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Foto do prestador (obrigatória no cadastro e no perfil; exibida aos clientes).
 * Guarda só o nome do arquivo; a imagem fica em writable/uploads/prestadores/.
 */
class FotoPrestador extends Migration
{
    public function up(): void
    {
        if ($this->db->fieldExists('foto', 'perfis_prestador')) {
            return;
        }

        $this->forge->addColumn('perfis_prestador', [
            'foto' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => true,
                'after'      => 'usuario_id',
            ],
        ]);
    }

    public function down(): void
    {
        if ($this->db->fieldExists('foto', 'perfis_prestador')) {
            $this->forge->dropColumn('perfis_prestador', 'foto');
        }
    }
}
