<?php

namespace App\Domains\Events\Services;

use App\Domains\Events\Jobs\ProcessEvMedia;
use App\Domains\Events\Models\EvCoverage;
use App\Domains\Events\Models\EvEvent;
use App\Domains\Events\Models\EvMedia;
use App\Domains\Events\Models\EvPartner;
use App\Domains\Media\Services\WebpConverter;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fotos do Eventos em WebP: 480 / 960 / 1600 / 2400 px, qualidade 84, sem metadados (EXIF/GPS),
 * rotação do celular corrigida e miniatura borrada para carregar sem "pulos". O arquivo original é
 * apagado depois da conversão: só o WebP fica guardado.
 */
class EvMediaService
{
    public function __construct(private readonly WebpConverter $converter) {}

    private function disk()
    {
        return Storage::disk(config('onibus.realestate.photo_disk'));
    }

    public function upload(string $ownerType, int $ownerId, string $role, UploadedFile $file, ?string $caption = null): EvMedia
    {
        if ($role === 'photo') {
            $max = (int) config('onibus.events.max_photos_per_coverage');
            if (EvMedia::where('owner_type', $ownerType)->where('owner_id', $ownerId)->where('role', 'photo')->count() >= $max) {
                throw new TrackingException('too_many_photos', "Limite de {$max} fotos por cobertura.", 422);
            }
        }
        $uuid = (string) Str::uuid();
        $m = EvMedia::create([
            'owner_type' => $ownerType, 'owner_id' => $ownerId, 'role' => $role, 'uuid' => $uuid, 'status' => 'processing',
            'position' => (int) EvMedia::where('owner_type', $ownerType)->where('owner_id', $ownerId)->where('role', $role)->max('position') + 1,
            'tmp_path' => $file->storeAs('eventos-tmp', $uuid.'.'.($file->guessExtension() ?: 'img'), 'local'), 'original_bytes' => $file->getSize(),
            'caption' => $caption ? Str::limit(strip_tags($caption), 200, '') : null,
        ]);
        ProcessEvMedia::dispatch($m->id);

        return $m->refresh();
    }

    public function process(EvMedia $m): void
    {
        $local = Storage::disk('local');
        $tmp = $m->tmp_path;
        if (! $tmp || ! $local->exists($tmp)) {
            $m->update(['status' => 'failed', 'error' => 'Arquivo não encontrado. Envie a foto de novo.']);

            return;
        }
        @ini_set('memory_limit', '768M');
        try {
            $r = $this->converter->convert($local->path($tmp), config('onibus.events.photo_widths'), (int) config('onibus.events.webp_quality'), $m->role === 'avatar' ? 200 : 500);
            foreach ($r['files'] as $w => $data) {
                $this->disk()->put($m->path($w), $data, ['visibility' => 'public', 'ContentType' => 'image/webp', 'CacheControl' => 'public, max-age=31536000, immutable']);
            }
            $m->update(['status' => 'ready', 'widths' => array_keys($r['files']), 'width' => $r['width'], 'height' => $r['height'], 'webp_bytes' => $r['bytes'], 'placeholder' => $r['placeholder'], 'tmp_path' => null, 'error' => null]);
            $this->attach($m);
        } catch (Throwable $e) {
            $m->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250, ''), 'tmp_path' => null]);
        } finally {
            $local->delete($tmp);
        }
    }

    /** Liga flyer/avatar ao dono (troca o anterior); a 1ª foto pronta vira capa da cobertura se não houver. */
    private function attach(EvMedia $m): void
    {
        if ($m->owner_type === 'coverage' && $m->role === 'photo' && ($c = EvCoverage::find($m->owner_id))) {
            $c->update(['photos_count' => EvMedia::where('owner_type', 'coverage')->where('owner_id', $c->id)->where('role', 'photo')->visible()->count()]
                + ($c->cover_media_id ? [] : ['cover_media_id' => $m->id]));

            return;
        }
        [$model, $field] = match (true) {
            $m->owner_type === 'event' && $m->role === 'flyer' => [EvEvent::find($m->owner_id), 'flyer_media_id'],
            $m->owner_type === 'partner' && $m->role === 'avatar' => [EvPartner::find($m->owner_id), 'avatar_media_id'],
            default => [null, null],
        };
        if (! $model) {
            return;
        }
        $old = $model->{$field};
        $model->update([$field => $m->id]);
        if ($old && $old !== $m->id && ($prev = EvMedia::find($old))) {
            $this->delete($prev);
        }
    }

    public function delete(EvMedia $m): void
    {
        foreach ($m->widths ?? [] as $w) {
            $this->disk()->delete($m->path((int) $w));
        }
        if ($m->tmp_path) {
            Storage::disk('local')->delete($m->tmp_path);
        }
        Storage::disk(config('onibus.events.download_disk'))->delete("eventos-download/{$m->uuid}.jpg");
        DB::transaction(function () use ($m) {
            if ($m->owner_type === 'coverage') {
                EvCoverage::where('cover_media_id', $m->id)->update(['cover_media_id' => null]);
            }
            DB::table('ev_likes')->where('target_type', 'photo')->where('target_id', $m->id)->delete();
            $m->delete();
        });
        if ($m->owner_type === 'coverage' && ($c = EvCoverage::find($m->owner_id))) {
            $c->update(['photos_count' => EvMedia::where('owner_type', 'coverage')->where('owner_id', $c->id)->where('role', 'photo')->visible()->count()]);
        }
    }

    public function deleteAllOf(string $ownerType, int $ownerId): void
    {
        EvMedia::where('owner_type', $ownerType)->where('owner_id', $ownerId)->get()->each(fn ($m) => $this->delete($m));
    }

    public function recount(int $coverageId): void
    {
        EvCoverage::whereKey($coverageId)->update(['photos_count' => EvMedia::where('owner_type', 'coverage')->where('owner_id', $coverageId)->where('role', 'photo')->visible()->count()]);
    }
}
