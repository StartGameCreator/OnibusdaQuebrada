<?php

namespace App\Domains\Pros\Services;

use App\Domains\Media\Services\WebpConverter;
use App\Domains\Pros\Jobs\ProcessProMedia;
use App\Domains\Pros\Models\ProMedia;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Fotos do Profissionais em WebP (400/800/1600, sem metadados), mesmo processo dos outros portais. */
class ProMediaService
{
    public function __construct(private readonly WebpConverter $converter) {}

    private function disk()
    {
        return Storage::disk(config('onibus.realestate.photo_disk'));
    }

    /** avatar e capa substituem a anterior; portfólio respeita o limite do plano; pedido e avaliação têm limite fixo. */
    public function upload(string $ownerType, int $ownerId, string $role, UploadedFile $file, ?string $alt = null, ?int $categoryId = null, ?int $max = null): ProMedia
    {
        if ($max !== null && ProMedia::where('owner_type', $ownerType)->where('owner_id', $ownerId)->where('role', $role)->count() >= $max) {
            throw new TrackingException('too_many_photos', "Limite de {$max} fotos aqui.", 422);
        }
        $uuid = (string) Str::uuid();
        $m = ProMedia::create([
            'owner_type' => $ownerType, 'owner_id' => $ownerId, 'role' => $role, 'uuid' => $uuid, 'status' => 'processing', 'pro_category_id' => $categoryId,
            'position' => (int) ProMedia::where('owner_type', $ownerType)->where('owner_id', $ownerId)->max('position') + 1,
            'tmp_path' => $file->storeAs('pros-tmp', $uuid.'.'.($file->guessExtension() ?: 'img'), 'local'), 'original_bytes' => $file->getSize(),
            'alt' => $alt ? Str::limit(strip_tags($alt), 160, '') : null,
        ]);
        ProcessProMedia::dispatch($m->id);

        return $m->refresh();
    }

    public function process(ProMedia $m): void
    {
        $local = Storage::disk('local');
        $tmp = $m->tmp_path;
        if (! $tmp || ! $local->exists($tmp)) {
            $m->update(['status' => 'failed', 'error' => 'Arquivo não encontrado. Envie a foto de novo.']);

            return;
        }
        @ini_set('memory_limit', '512M');
        try {
            $r = $this->converter->convert($local->path($tmp), config('onibus.pros.photo_widths'), (int) config('onibus.realestate.webp_quality'), $m->role === 'avatar' ? 200 : 400);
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

    private function attach(ProMedia $m): void
    {
        $field = match ($m->role) {
            'avatar' => 'avatar_media_id', 'cover' => 'cover_media_id', default => null
        };
        if (! $field || $m->owner_type !== 'profile' || ! ($p = ProProfile::find($m->owner_id))) {
            return;
        }
        $old = $p->{$field};
        $p->update([$field => $m->id]);
        if ($old && $old !== $m->id && ($prev = ProMedia::find($old))) {
            $this->delete($prev);
        }
    }

    public function delete(ProMedia $m): void
    {
        foreach ($m->widths ?? [] as $w) {
            $this->disk()->delete($m->path((int) $w));
        }
        if ($m->tmp_path) {
            Storage::disk('local')->delete($m->tmp_path);
        }
        $m->delete();
    }

    public function deleteAllOf(string $ownerType, int $ownerId): void
    {
        ProMedia::where('owner_type', $ownerType)->where('owner_id', $ownerId)->get()->each(fn ($m) => $this->delete($m));
    }
}
