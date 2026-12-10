<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;

/**
 * Upload, redimensionamento e URL da foto do prestador.
 * Arquivos em writable/uploads/prestadores/ (fora da pasta pública, sobrevive ao deploy)
 * e servidos por FotoController com nome aleatório (cache longo seguro).
 */
class FotoPrestador
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const LADO      = 600;
    public const PADRAO    = '/^u\d+-[a-f0-9]{16}\.(jpg|png|webp)$/';

    private const MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public static function pasta(): string
    {
        return WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'prestadores' . DIRECTORY_SEPARATOR;
    }

    /**
     * Retorna mensagem de erro, ou null se o arquivo é uma foto aceitável.
     */
    public static function validar(?UploadedFile $file): ?string
    {
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return 'Envie uma foto sua (rosto visível) para o perfil de prestador.';
        }
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || $file->getSize() > self::MAX_BYTES) {
            return 'A foto é muito grande. Envie uma imagem de até 8 MB.';
        }
        if (! $file->isValid() || $file->hasMoved()) {
            return 'Não foi possível receber a foto. Tente novamente.';
        }
        if (! isset(self::MIMES[$file->getMimeType()]) || @getimagesize($file->getTempName()) === false) {
            return 'Formato de foto não aceito. Use JPG, PNG ou WEBP.';
        }

        return null;
    }

    /**
     * Salva a foto (já validada) e devolve o nome do arquivo. Remove a foto anterior, se houver.
     */
    public static function salvar(UploadedFile $file, int $usuarioId, ?string $anterior = null): string
    {
        $dir = self::pasta();
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Pasta de fotos não pôde ser criada.');
        }

        $base = 'u' . $usuarioId . '-' . bin2hex(random_bytes(8));

        try {
            // Redimensiona/corta em quadrado e converte para JPG (fotos de celular ficam leves)
            $nome = $base . '.jpg';
            $ok   = service('image')
                ->withFile($file->getTempName())
                ->reorient(true)
                ->fit(self::LADO, self::LADO, 'center')
                ->convert(IMAGETYPE_JPEG)
                ->save($dir . $nome, 85);
            if (! $ok || ! is_file($dir . $nome)) {
                throw new RuntimeException('Falha ao gravar a imagem redimensionada.');
            }
        } catch (\Throwable $e) {
            log_message('warning', 'Foto prestador sem redimensionar: {msg}', ['msg' => $e->getMessage()]);
            $nome = $base . '.' . self::MIMES[$file->getMimeType()];
            $file->move($dir, $nome);
        }

        self::remover($anterior);

        return $nome;
    }

    public static function remover(?string $nome): void
    {
        if ($nome !== null && preg_match(self::PADRAO, $nome) && is_file(self::pasta() . $nome)) {
            @unlink(self::pasta() . $nome);
        }
    }

    public static function url(?string $nome): ?string
    {
        return ($nome !== null && preg_match(self::PADRAO, $nome))
            ? base_url('fotos/prestadores/' . $nome)
            : null;
    }

    /**
     * HTML do avatar: foto, ou iniciais quando o prestador ainda não enviou foto.
     */
    public static function avatar(?string $foto, string $nome, string $classe = 'foto-avatar'): string
    {
        $url = self::url($foto);
        if ($url !== null) {
            return '<img class="' . esc($classe, 'attr') . '" src="' . esc($url, 'attr') . '" alt="Foto de '
                . esc($nome, 'attr') . '" loading="lazy" width="96" height="96">';
        }

        $partes = preg_split('/\s+/', trim($nome)) ?: [];
        $ini    = mb_strtoupper(mb_substr($partes[0] ?? '?', 0, 1) . (count($partes) > 1 ? mb_substr(end($partes), 0, 1) : ''));

        return '<span class="' . esc($classe, 'attr') . ' foto-avatar-ini" aria-hidden="true">' . esc($ini) . '</span>';
    }
}
