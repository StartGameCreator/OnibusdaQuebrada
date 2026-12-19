<?php

namespace App\Domains\Gambiras\Services;

use App\Domains\Gambiras\Jobs\ProcessGambiraPhoto;
use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Gambiras\Models\GambiraPhoto;
use App\Domains\Media\Services\WebpConverter;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Fotos dos anúncios em WebP (320/640/1280 px), mesmo processo do Imóveis da Quebrada. */
class GambiraPhotoService
{
    public function __construct(private readonly WebpConverter $converter) {}

    private function disk()
    {
        return Storage::disk(config('onibus.realestate.photo_disk'));
    }

    public function upload(GambiraListing $l, UploadedFile $file): GambiraPhoto
    {
        $max = (int) config('onibus.gambiras.max_photos');
        if ($l->photos()->count() >= $max) {
            throw new TrackingException('too_many_photos', "Cada anúncio pode ter até {$max} fotos.");
        }
        $uuid = (string) Str::uuid();
        $photo = GambiraPhoto::create([
            'gambira_listing_id' => $l->id, 'uuid' => $uuid, 'position' => (int) $l->photos()->max('position') + 1, 'status' => 'processing',
            'tmp_path' => $file->storeAs('gambiras-tmp', $uuid.'.'.($file->guessExtension() ?: 'img'), 'local'), 'original_bytes' => $file->getSize(),
        ]);
        ProcessGambiraPhoto::dispatch($photo->id);

        return $photo->refresh();
    }

    public function process(GambiraPhoto $photo): void
    {
        $local = Storage::disk('local');
        $tmp = $photo->tmp_path;
        if (! $tmp || ! $local->exists($tmp)) {
            $photo->update(['status' => 'failed', 'error' => 'Arquivo não encontrado. Envie a foto de novo.']);

            return;
        }
        @ini_set('memory_limit', '512M');
        try {
            $r = $this->converter->convert($local->path($tmp), config('onibus.gambiras.photo_widths'), (int) config('onibus.realestate.webp_quality'), 400);
            foreach ($r['files'] as $w => $data) {
                $this->disk()->put($photo->path($w), $data, ['visibility' => 'public', 'ContentType' => 'image/webp', 'CacheControl' => 'public, max-age=31536000, immutable']);
            }
            $photo->update(['status' => 'ready', 'widths' => array_keys($r['files']), 'width' => $r['width'], 'height' => $r['height'], 'webp_bytes' => $r['bytes'], 'placeholder' => $r['placeholder'], 'tmp_path' => null, 'error' => null]);
            $l = $photo->listing;
            if ($l && ! $l->cover_photo_id) {
                $l->update(['cover_photo_id' => $photo->id]);
            }
        } catch (Throwable $e) {
            $photo->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250, ''), 'tmp_path' => null]);
        } finally {
            $local->delete($tmp);
        }
    }

    public function delete(GambiraPhoto $photo): void
    {
        foreach ($photo->widths ?? [] as $w) {
            $this->disk()->delete($photo->path((int) $w));
        }
        if ($photo->tmp_path) {
            Storage::disk('local')->delete($photo->tmp_path);
        }
        $l = $photo->listing;
        $photo->delete();
        if ($l && $l->cover_photo_id === $photo->id) {
            $l->update(['cover_photo_id' => $l->photos()->where('status', 'ready')->value('id')]);
        }
    }

    public function reorder(GambiraListing $l, array $ids): void
    {
        foreach (array_values($ids) as $i => $id) {
            GambiraPhoto::where('gambira_listing_id', $l->id)->where('id', $id)->update(['position' => $i + 1]);
        }
        $first = GambiraPhoto::where('gambira_listing_id', $l->id)->where('status', 'ready')->orderBy('position')->value('id');
        if ($first) {
            $l->update(['cover_photo_id' => $first]);   // a primeira foto é a capa
        }
    }
}
