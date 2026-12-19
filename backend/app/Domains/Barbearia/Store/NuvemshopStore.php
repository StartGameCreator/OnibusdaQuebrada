<?php

namespace App\Domains\Barbearia\Store;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Barbearia\Models\Integration;
use App\Domains\Barbearia\Models\StoreCategory;
use App\Domains\Barbearia\Models\StoreProduct;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Loja de produtos masculinos do Barbeiros da Quebrada, integrada à Nuvemshop (ADR-088).
 * Documentação oficial consultada em 19/12/2026 (nuvemshop.dev): API 2025-03, base https://api.nuvemshop.com.br/2025-03/{store_id},
 * header Authorization: Bearer {token}, User-Agent obrigatório com nome do app e contato (sem ele: 400), paginação por page/per_page
 * (até 200) seguindo o header Link, limite "leaky bucket" (40 de balde, 2 por segundo; 429 ao passar). OAuth: o lojista instala o app
 * em https://www.nuvemshop.com.br/apps/{app_id}/authorize; o código (vale 5 min) é trocado em POST https://www.tiendanube.com/apps/authorize/token
 * com client_id, client_secret, grant_type=authorization_code e code; a resposta traz access_token (não expira) e user_id (= id da loja).
 * Escopo necessário: read_products (produtos, variações, imagens e categorias).
 * Os produtos são copiados para bb_store_products (a vitrine não depende da Nuvemshop no ar e o token nunca vai ao navegador);
 * a compra e o pagamento acontecem na loja da Nuvemshop (canonical_url).
 *
 * NÃO TESTADO contra uma loja real (sem credenciais neste ambiente).
 */
class NuvemshopStore
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function configured(): bool
    {
        return (string) config('services.nuvemshop.app_id') !== '' && (string) config('services.nuvemshop.client_secret') !== '';
    }

    private function base(): string
    {
        return rtrim((string) config('services.nuvemshop.api_base', 'https://api.nuvemshop.com.br/2025-03'), '/');
    }

    private function userAgent(): string
    {
        return (string) (config('services.nuvemshop.user_agent') ?: 'Barbeiros da Quebrada (https://barbeiros.daquebrada.app.br)');
    }

    public function integration(): ?Integration
    {
        return Integration::where('provider', 'nuvemshop')->first();
    }

    public function authorizeUrl(int $userId): string
    {
        if (! $this->configured()) {
            throw new TrackingException('nuvemshop_not_configured', 'Preencha NUVEMSHOP_APP_ID e NUVEMSHOP_CLIENT_SECRET no servidor primeiro.', 422);
        }
        $state = Crypt::encryptString(json_encode(['u' => $userId, 't' => now()->timestamp, 'n' => Str::random(16)]));

        return 'https://www.nuvemshop.com.br/apps/'.rawurlencode((string) config('services.nuvemshop.app_id')).'/authorize?state='.rawurlencode($state);
    }

    public function connect(string $code, string $state): Integration
    {
        try {
            $s = json_decode(Crypt::decryptString($state), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new TrackingException('nuvemshop_state', 'Link de instalação inválido. Comece de novo pelo painel da plataforma.', 422);
        }
        if (now()->timestamp - (int) ($s['t'] ?? 0) > 900) {
            throw new TrackingException('nuvemshop_state', 'O link de instalação expirou. Comece de novo.', 422);
        }
        $res = Http::asJson()->timeout(15)->withHeaders(['User-Agent' => $this->userAgent()])->post('https://www.tiendanube.com/apps/authorize/token', [
            'client_id' => (string) config('services.nuvemshop.app_id'), 'client_secret' => (string) config('services.nuvemshop.client_secret'),
            'grant_type' => 'authorization_code', 'code' => $code]);
        if (! $res->ok() || ! $res->json('access_token')) {
            throw new TrackingException('nuvemshop_exchange', 'A Nuvemshop não confirmou a instalação. Tente de novo (o código vale 5 minutos).', 422);
        }
        $i = Integration::updateOrCreate(['provider' => 'nuvemshop'], ['store_id' => (string) ($res->json('user_id') ?? $res->json('store_id')),
            'access_token' => (string) $res->json('access_token'), 'scope' => mb_substr((string) $res->json('scope'), 0, 200), 'connected_at' => now(), 'last_error' => null]);
        if (! str_contains((string) $i->scope, 'products')) {
            $i->update(['last_error' => 'O app foi instalado sem permissão de produtos (read_products).']);
        }
        $this->audit->log('barbearia.nuvemshop_connected', $i, ['store_id' => $i->store_id], (int) ($s['u'] ?? 0) ?: null);

        return $i;
    }

    private function http(Integration $i)
    {
        return Http::withToken((string) $i->access_token)->withHeaders(['User-Agent' => $this->userAgent()])->acceptJson()->timeout(20)
            ->retry(3, function (int $attempt, Throwable $e) {
                $r = method_exists($e, 'response') ? $e->response : null;

                return $r && $r->status() === 429 ? 1000 * $attempt : 300;
            }, fn (Throwable $e) => method_exists($e, 'response') && in_array($e->response?->status(), [429, 500, 502, 503], true), throw: false);
    }

    /** Copia produtos publicados e categorias. Produto que sumiu da loja sai da vitrine. */
    public function sync(): array
    {
        $i = $this->integration();
        if (! $i || ! $i->access_token || ! $i->store_id) {
            throw new TrackingException('nuvemshop_not_connected', 'A loja da Nuvemshop ainda não foi ligada.', 422);
        }
        try {
            $cats = $this->fetchAll($i, '/categories', ['per_page' => 200, 'fields' => 'id,name,handle,parent']);
            $products = $this->fetchAll($i, '/products', ['per_page' => 200, 'published' => 'true']);
        } catch (Throwable $e) {
            $i->update(['last_error' => mb_substr($e->getMessage(), 0, 300)]);
            throw $e instanceof TrackingException ? $e : new TrackingException('nuvemshop_sync', 'Falha ao ler a loja da Nuvemshop: '.mb_substr($e->getMessage(), 0, 160), 502);
        }
        $rows = array_values(array_filter(array_map([NuvemshopMapper::class, 'product'], $products)));
        DB::transaction(function () use ($cats, $rows) {
            $catIds = [];
            foreach ($cats as $c) {
                if (empty($c['id'])) {
                    continue;
                }
                $catIds[] = (int) $c['id'];
                StoreCategory::updateOrCreate(['remote_id' => (int) $c['id']], ['name' => mb_substr(NuvemshopMapper::text($c['name'] ?? null) ?? 'Categoria', 0, 120),
                    'handle' => mb_substr((string) NuvemshopMapper::text($c['handle'] ?? null), 0, 160) ?: null, 'parent_remote_id' => ! empty($c['parent']) ? (int) $c['parent'] : null]);
            }
            StoreCategory::whereNotIn('remote_id', $catIds ?: [0])->delete();
            $ids = [];
            foreach ($rows as $r) {
                $ids[] = $r['remote_id'];
                StoreProduct::updateOrCreate(['remote_id' => $r['remote_id']], $r);
            }
            StoreProduct::whereNotIn('remote_id', $ids ?: [0])->delete();
        });
        $i->update(['last_sync_at' => now(), 'last_error' => null, 'products_count' => count($rows)]);

        return ['products' => count($rows), 'categories' => count($cats), 'skipped' => count($products) - count($rows)];
    }

    private function fetchAll(Integration $i, string $path, array $query): array
    {
        $url = $this->base().'/'.rawurlencode((string) $i->store_id).$path;
        $all = [];
        for ($page = 0; $url && $page < 50; $page++) {
            $res = $page === 0 ? $this->http($i)->get($url, $query) : $this->http($i)->get($url);
            if ($res->status() === 404 && $page > 0) {
                break;   // fim da paginação
            }
            if ($res->status() === 401) {
                throw new TrackingException('nuvemshop_unauthorized', 'A Nuvemshop recusou o acesso (app desinstalado ou token trocado). Ligue a loja de novo.', 502);
            }
            if (! $res->successful()) {
                throw new TrackingException('nuvemshop_http', "A Nuvemshop respondeu {$res->status()} em {$path}.", 502);
            }
            $all = array_merge($all, array_values(array_filter((array) $res->json(), 'is_array')));
            $url = NuvemshopMapper::nextLink($res->header('Link'));
        }

        return $all;
    }
}
