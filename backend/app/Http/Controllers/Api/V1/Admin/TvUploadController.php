<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\IntegrationSettings;
use App\Domains\Tv\Models\TvUpload;
use App\Domains\Tv\Services\TvAccess;
use App\Domains\Tv\Services\UploadService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Envio de vídeo da TV ao serviço externo (ADR-105): autorização de envio, situação, lista e chaves. */
class TvUploadController extends Controller
{
    public function __construct(private readonly UploadService $uploads, private readonly AuditLogger $audit) {}

    private function row(TvUpload $x, bool $usage = false): array
    {
        return $x->only('id', 'title', 'status', 'progress', 'size_bytes', 'stored_bytes') + ['duration' => $x->duration_seconds, 'url' => $this->uploads->url($x), 'created_at' => $x->created_at?->toIso8601String()]
            + ($usage ? ['author' => $x->creator?->name, 'used_in' => $this->uploads->usedIn($x)] : []);
    }

    /** GET /admin/tv/envios — vídeos enviados, com o que ocupam no serviço. */
    public function index(Request $r): JsonResponse
    {
        $u = $r->user();
        abort_unless(TvAccess::can($u, 'content'), 403);
        $q = fn () => TvUpload::query()->when(! TvAccess::seesAll($u), fn ($x) => $x->where('created_by', $u->id));
        $p = $q()->with('creator:id,name')->orderByDesc('id')->paginate(20);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => $this->row($x, true)), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage(), 'stored_bytes' => (int) $q()->sum('stored_bytes')]]);
    }

    /** POST /admin/tv/envios — abre o vídeo no serviço e devolve a autorização para o navegador enviar o arquivo direto. */
    public function store(Request $r): JsonResponse
    {
        abort_unless(TvAccess::can($r->user(), 'content'), 403);
        $d = $r->validate(['name' => ['required', 'string', 'max:250'], 'size' => ['required', 'integer', 'min:1']]);
        [$x, $ticket] = $this->uploads->start($r->user(), $d['name'], (int) $d['size']);
        $this->audit->log('tv.upload_started', $x, ['size_bytes' => $x->size_bytes], $r->user()->id);

        return response()->json(['data' => $this->row($x), 'ticket' => $ticket], 201);
    }

    /** GET /admin/tv/envios/{id} — situação, consultada no serviço enquanto não termina. */
    public function show(Request $r, int $id): JsonResponse
    {
        abort_unless(TvAccess::can($r->user(), 'content'), 403);
        $x = $this->uploads->find($r->user(), $id);

        return response()->json(['data' => $this->row(in_array($x->status, ['uploading', 'processing'], true) ? $this->uploads->sync($x) : $x)]);
    }

    public function destroy(Request $r, int $id): JsonResponse
    {
        abort_unless(TvAccess::can($r->user(), 'content'), 403);
        $x = $this->uploads->find($r->user(), $id);
        $this->uploads->delete($x);
        $this->audit->log('tv.upload_deleted', $x, ['title' => $x->title], $r->user()->id);

        return response()->json(null, 204);
    }

    /** GET /admin/tv/servico-de-video — chaves do serviço; segredo só mascarado. */
    public function keys(Request $r, IntegrationSettings $settings): JsonResponse
    {
        abort_unless(TvAccess::can($r->user(), 'settings'), 403);

        return response()->json(['data' => ['keys' => $settings->describe('tv'), 'notice_url' => route('api.v1.tv.uploads.notice')]]);
    }

    public function saveKeys(Request $r, IntegrationSettings $settings): JsonResponse
    {
        abort_unless(TvAccess::can($r->user(), 'settings'), 403);
        $keys = IntegrationSettings::keysOf('tv');
        $r->merge(['values' => collect((array) $r->input('values'))->map(fn ($v, $k) => is_string($v) ? ($k === 'tv_bunny_cdn_host' ? Str::lower(trim((string) preg_replace('#^https?://|/.*$#', '', trim($v)))) : trim($v)) : $v)->all()]);
        $rules = ['values' => ['present', 'array:'.implode(',', $keys)], 'clear' => ['sometimes', 'array'], 'clear.*' => ['string', Rule::in($keys)]];
        foreach ($keys as $k) {
            $rules["values.{$k}"] = ['nullable', 'string', 'max:200', 'regex:'.IntegrationSettings::KEYS[$k][4]];
        }
        $d = $r->validate($rules, ['values.*.regex' => 'Formato inválido. Copie de novo no painel do Bunny Stream, sem espaços.']);
        if ($changed = $settings->save($d['values'], $d['clear'] ?? [], $r->user()->id)) {
            $this->audit->log('tv.video_service_updated', null, ['keys' => $changed], $r->user()->id);
        }

        return $this->keys($r, $settings);
    }
}
