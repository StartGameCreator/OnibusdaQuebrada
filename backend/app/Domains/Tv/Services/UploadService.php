<?php

namespace App\Domains\Tv\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvMedia;
use App\Domains\Tv\Models\TvUpload;
use App\Domains\Tv\Support\TvCatalog;
use App\Domains\Tv\Support\TvSettings;
use App\Integrations\Tv\VideoHost;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Envio de vídeo pelo painel: o navegador manda o arquivo direto ao serviço externo, e aqui fica só a situação (ADR-105). */
class UploadService
{
    public const TYPES = ['mp4', 'm4v', 'mov', 'mkv', 'webm', 'avi', 'mpg', 'mpeg', 'ts'];

    public function __construct(private readonly VideoHost $host) {}

    /** Esta pessoa pode enviar arquivo? Cada envio gera custo no serviço, então o colaborador depende da regra do painel. */
    public function allowed(User $u): bool
    {
        return $this->host->configured() && TvAccess::can($u, 'content') && (TvAccess::seesAll($u) || TvSettings::get('contributors_upload'));
    }

    public function find(User $u, int $id): TvUpload
    {
        return TvUpload::when(! TvAccess::seesAll($u), fn ($q) => $q->where('created_by', $u->id))->find($id) ?? throw new TrackingException('not_found', 'Vídeo não encontrado.', 404);
    }

    /** @return array{0: TvUpload, 1: array} o registro e a autorização de envio */
    public function start(User $u, string $name, int $bytes): array
    {
        if (! $this->allowed($u)) {
            throw new TrackingException('upload_disabled', 'O envio de arquivo não está liberado para o seu acesso.', 403);
        }
        if (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::TYPES, true)) {
            throw new TrackingException('invalid_file', 'Envie um arquivo de vídeo: '.implode(', ', self::TYPES).'.', 422);
        }
        $max = (int) TvSettings::get('upload_max_gb');
        if ($bytes > $max * 1024 ** 3) {
            throw new TrackingException('file_too_big', "O arquivo passa do limite de {$max} GB por vídeo.", 422);
        }
        $title = TvCatalog::clean(pathinfo($name, PATHINFO_FILENAME), 160) ?? 'Vídeo';
        $code = $this->call(fn () => $this->host->create($title));

        return [TvUpload::create(['code' => $code, 'title' => $title, 'size_bytes' => $bytes, 'status' => 'uploading', 'created_by' => $u->id]), $this->host->ticket($code)];
    }

    private function call(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            Log::warning('tv.video_host_failed', ['error' => class_basename($e)]);
            throw new TrackingException('video_host_failed', 'O serviço de vídeo não respondeu. Tente de novo em instantes.', 502);
        }
    }

    /** Pergunta a situação ao serviço. O aviso recebido só diz "olhe este vídeo"; o que vale é esta consulta. */
    public function sync(TvUpload $x): TvUpload
    {
        if (! $this->host->configured()) {
            return $x;
        }
        $v = $this->call(fn () => $this->host->find($x->code));
        $was = $x->status;
        $x->update($v === null ? ['status' => 'failed'] : ['status' => $v['status'], 'progress' => $v['status'] === 'ready' ? 100 : $v['progress'], 'duration_seconds' => $v['seconds'] ?? $x->duration_seconds, 'stored_bytes' => $v['bytes'] ?? $x->stored_bytes]);
        if ($x->status === 'ready' && $x->duration_seconds) {
            TvMedia::where('ref_hash', self::hash($this->host->url($x->code)))->whereNull('duration_seconds')->update(['duration_seconds' => $x->duration_seconds]);
        }
        if ($was !== $x->status) {
            ProgramService::forgetCache();
        }

        return $x;
    }

    public function notice(string $body, array $headers): bool
    {
        $code = $this->host->notice($body, $headers);
        if ($code === null) {
            return false;
        }
        ($x = TvUpload::where('code', $code)->first()) && $this->sync($x);

        return true;
    }

    /** Rede de segurança do aviso: confere o que ainda não terminou e desiste do envio abandonado há dois dias. */
    public function sweep(): void
    {
        if (! $this->host->configured()) {
            return;
        }
        foreach (TvUpload::whereIn('status', ['uploading', 'processing'])->orderBy('updated_at')->limit(50)->get() as $x) {
            try {
                $this->sync($x);
                $x->touch();
                if ($x->status === 'uploading' && $x->created_at->lt(now()->subDays(2))) {
                    $this->host->delete($x->code);
                    $x->update(['status' => 'failed']);
                }
            } catch (Throwable) {
                // tenta de novo na próxima volta
            }
        }
    }

    /** Endereço do serviço só vale para vídeo enviado por aqui; null = o endereço é de outro lugar. */
    public function source(string $url): ?array
    {
        $code = $this->host->codeOf($url);
        if ($code === null) {
            return null;
        }
        if ($code === '' || ! TvUpload::where('code', $code)->exists()) {
            throw new TrackingException('unknown_upload', 'Este vídeo não foi enviado pelo painel. Use o botão Enviar arquivo.', 422);
        }

        return ['provider' => 'hls', 'ref' => $url];
    }

    /** O vídeo ainda está sendo preparado? null = pronto ou de outra fonte. */
    public function pending(TvMedia $m): ?string
    {
        $code = $m->provider === 'hls' ? $this->host->codeOf($m->ref) : null;
        if (! $code) {
            return null;
        }

        return match (TvUpload::where('code', $code)->value('status')) {
            'ready' => null, 'uploading', 'processing' => 'o vídeo terminar de ser preparado', default => 'um vídeo que funcione (o envio falhou)'
        };
    }

    private static function hash(string $url): string
    {
        return hash('sha256', "hls:{$url}");
    }

    public function url(TvUpload $x): string
    {
        return $this->host->url($x->code);
    }

    /** Onde o vídeo é usado: nome do programa, ou null. Programa excluído não segura o vídeo. */
    public function usedIn(TvUpload $x): ?string
    {
        $m = TvMedia::where('ref_hash', self::hash($this->url($x)))->value('id');

        return $m ? TvEpisode::with('program:id,title')->whereHas('program')->where('media_id', $m)->first()?->program?->title : null;
    }

    /** Apaga do serviço, para não pagar por vídeo sem uso. Não tem volta. */
    public function delete(TvUpload $x): void
    {
        if ($p = $this->usedIn($x)) {
            throw new TrackingException('in_use', "Este vídeo está em “{$p}”. Tire de lá antes de apagar.", 409);
        }
        $this->call(fn () => $this->host->delete($x->code));
        $x->delete();
    }
}
