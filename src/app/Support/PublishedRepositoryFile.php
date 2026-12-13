<?php

namespace App\Support;

use App\Models\Pagina;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Lee, sin modificar nada, un archivo de la última publicación de una página en el repositorio
 * del sitio público (GitHub). Sirve para recuperar logos y menús que ya no están en el almacenamiento.
 */
final class PublishedRepositoryFile
{
    /**
     * Indica si la página tiene una publicación de la que leer y hay credenciales de GitHub.
     */
    public function isAvailableFor(Pagina $page): bool
    {
        return trim((string) config('services.github.repository')) !== ''
            && trim((string) config('services.github.token')) !== ''
            && ($this->publishedCommit($page) !== null || $page->publicacion_estado === 'legado');
    }

    /**
     * Prueba primero el commit de la publicación y, si el archivo no está allí, la rama publicada.
     * Devuelve null si el archivo no existe o la página nunca se publicó.
     */
    public function fetch(Pagina $page, string $path, int $maxBytes): ?string
    {
        if (! $this->isAvailableFor($page)) {
            return null;
        }

        $commit = $this->publishedCommit($page);
        $base = rtrim((string) config('services.github.api_url', 'https://api.github.com'), '/')
            .'/repos/'.trim((string) config('services.github.repository'));
        $client = Http::withToken(trim((string) config('services.github.token')))
            ->acceptJson()->timeout(20)->withHeaders(['User-Agent' => 'ClickTap']);

        $response = null;
        if ($commit !== null) {
            $response = $client->get($base.'/contents/'.$path, ['ref' => $commit]);
        }
        if ($response === null || $response->status() === 404) {
            $response = $client->get($base.'/contents/'.$path, ['ref' => config('services.github.branch', 'main')]);
        }
        if ($response->status() === 404) {
            return null;
        }
        $response->throw();
        if ((int) $response->json('size', 0) > $maxBytes) {
            throw new RuntimeException('La copia publicada supera el tamaño permitido.');
        }
        $encoded = $response->json('content');
        if ($response->json('encoding') === 'base64' && is_string($encoded) && $encoded !== '') {
            return base64_decode(preg_replace('/\s+/', '', $encoded), true) ?: null;
        }

        $sha = (string) $response->json('sha');
        if (preg_match('/\A[a-f0-9]{40}\z/i', $sha) !== 1) {
            return null;
        }
        $blob = $client->get($base.'/git/blobs/'.$sha)->throw();
        $encoded = $blob->json('content');

        return $blob->json('encoding') === 'base64' && is_string($encoded)
            ? (base64_decode(preg_replace('/\s+/', '', $encoded), true) ?: null)
            : null;
    }

    private function publishedCommit(Pagina $page): ?string
    {
        $commit = (string) $page->publicacion_commit;

        return preg_match('/\A[a-f0-9]{40}\z/i', $commit) === 1 ? $commit : null;
    }
}
