<?php

namespace App\Domains\Culture\Services;

use App\Domains\Culture\Jobs\ProcessCultureMedia;
use App\Domains\Culture\Models\CultureCredential;
use App\Domains\Culture\Models\CultureGroup;
use App\Domains\Culture\Models\CultureMedia;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Media\Services\WebpConverter;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Imagens da Cultura em WebP (400/800/1600, sem metadados), mesmo processo dos outros portais. */
class CultureMediaService
{
    public function __construct(private readonly WebpConverter $converter) {}

    private function disk()
    {
        return Storage::disk(config('onibus.realestate.photo_disk'));
    }

    /** avatar e capa substituem a anterior; galeria (post) aceita até cultura.post_max_photos. */
    public function upload(string $ownerType, int $ownerId, string $role, UploadedFile $file, ?string $alt = null): CultureMedia
    {
        if ($role === 'gallery') {
            $max = (int) config('onibus.cultura.post_max_photos');
            if (CultureMedia::where('owner_type', $ownerType)->where('owner_id', $ownerId)->where('role', 'gallery')->count() >= $max) {
                throw new TrackingException('too_many_photos', "Até {$max} imagens por publicação.");
            }
        }
        $uuid = (string) Str::uuid();
        $m = CultureMedia::create([
            'owner_type' => $ownerType, 'owner_id' => $ownerId, 'role' => $role, 'uuid' => $uuid, 'status' => 'processing',
            'position' => (int) CultureMedia::where('owner_type', $ownerType)->where('owner_id', $ownerId)->max('position') + 1,
            'tmp_path' => $file->storeAs('cultura-tmp', $uuid.'.'.($file->guessExtension() ?: 'img'), 'local'), 'original_bytes' => $file->getSize(),
            'alt' => $alt ? Str::limit(strip_tags($alt), 160, '') : null,
        ]);
        ProcessCultureMedia::dispatch($m->id);

        return $m->refresh();
    }

    public function process(CultureMedia $m): void
    {
        $local = Storage::disk('local');
        $tmp = $m->tmp_path;
        if (! $tmp || ! $local->exists($tmp)) {
            $m->update(['status' => 'failed', 'error' => 'Arquivo não encontrado. Envie a imagem de novo.']);

            return;
        }
        @ini_set('memory_limit', '512M');
        try {
            $r = $this->converter->convert($local->path($tmp), config('onibus.cultura.photo_widths'), (int) config('onibus.realestate.webp_quality'), $m->role === 'avatar' ? 200 : 400);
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

    /** Liga avatar/capa (ou a foto do certificado) ao dono e apaga a imagem anterior. */
    private function attach(CultureMedia $m): void
    {
        $field = match ($m->role) {
            'avatar' => 'avatar_media_id', 'cover' => 'cover_media_id', 'document' => 'media_id', default => null
        };
        if (! $field) {
            return;
        }
        $owner = match ($m->owner_type) {
            'profile' => CultureProfile::find($m->owner_id), 'group' => CultureGroup::find($m->owner_id), 'credential' => CultureCredential::find($m->owner_id), default => null
        };
        if (! $owner || ! array_key_exists($field, $owner->getAttributes())) {
            return;
        }
        $old = $owner->{$field};
        $owner->update([$field => $m->id]);
        if ($old && $old !== $m->id && ($prev = CultureMedia::find($old))) {
            $this->delete($prev);
        }
    }

    public function delete(CultureMedia $m): void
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
        CultureMedia::where('owner_type', $ownerType)->where('owner_id', $ownerId)->get()->each(fn ($m) => $this->delete($m));
    }
}
