<?php

namespace App\Controllers;

use App\Libraries\FotoPrestador;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Serve as fotos de prestadores guardadas em writable/uploads/prestadores/.
 */
class FotoController extends BaseController
{
    public function prestador(string $arquivo): ResponseInterface
    {
        $caminho = FotoPrestador::pasta() . $arquivo;

        if (! preg_match(FotoPrestador::PADRAO, $arquivo) || ! is_file($caminho)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $tipos = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        $ext   = pathinfo($arquivo, PATHINFO_EXTENSION);

        $this->response->removeHeader('Cache-Control')->removeHeader('Pragma');

        return $this->response
            ->setHeader('Content-Type', $tipos[$ext])
            ->setHeader('Cache-Control', 'public, max-age=31536000, immutable')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody((string) file_get_contents($caminho));
    }
}
