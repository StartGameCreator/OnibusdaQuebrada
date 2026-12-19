<?php

namespace App\Domains\RealEstate\Services;

use App\Domains\RealEstate\Jobs\ProcessPropertyPhoto;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyPhoto;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Media\Services\WebpConverter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Banco de fotos dos imóveis: recebe o arquivo, guarda o original só até converter, gera as
 * versões WebP (480/960/1600 px) no disco público com cache de 1 ano e apaga o original.
 * Assim o servidor entrega arquivos 3–10× menores, sem metadados (EXIF/GPS) e já no tamanho
 * certo para cada tela (srcset).
 */
class PhotoService
{
    public function __construct(private readonly WebpConverter $converter) {}

    private function disk()
    {
        return Storage::disk(config('onibus.realestate.photo_disk'));
    }

    public function upload(Property $p, UploadedFile $file): PropertyPhoto
    {
        $max = (int) config('onibus.realestate.max_photos');
        if ($p->photos()->count() >= $max) {
            throw new TrackingException('too_many_photos', "Cada anúncio pode ter até {$max} fotos.");
        }
        $uuid = (string) Str::uuid();
        $tmp = $file->storeAs('imoveis-tmp', $uuid.'.'.($file->guessExtension() ?: 'img'), 'local');
        $photo = PropertyPhoto::create([
            'property_id' => $p->id,
            'uuid' => $uuid,
            'position' => (int) $p->photos()->max('position') + 1,
            'status' => 'processing',
            'tmp_path' => $tmp,
            'original_bytes' => $file->getSize(),
        ]);
        ProcessPropertyPhoto::dispatch($photo->id);

        return $photo->refresh();
    }

    public function process(PropertyPhoto $photo): void
    {
        $local = Storage::disk('local');
        if (! $photo->tmp_path || ! $local->exists($photo->tmp_path)) {
            $photo->update(['status' => 'failed', 'error' => 'Arquivo original não encontrado. Envie a foto de novo.']);

            return;
        }
        $tmpPath = $photo->tmp_path;
        @ini_set('memory_limit', '512M');
        try {
            $r = $this->converter->convert(
                $local->path($photo->tmp_path),
                config('onibus.realestate.photo_widths'),
                (int) config('onibus.realestate.webp_quality'),
                (int) config('onibus.realestate.min_photo_px'),
            );
            foreach ($r['files'] as $w => $data) {
                $this->disk()->put($photo->path($w), $data, ['visibility' => 'public', 'ContentType' => 'image/webp', 'CacheControl' => 'public, max-age=31536000, immutable']);
            }
            $photo->update([
                'status' => 'ready', 'widths' => array_keys($r['files']), 'width' => $r['width'], 'height' => $r['height'],
                'webp_bytes' => $r['bytes'], 'placeholder' => $r['placeholder'], 'error' => null, 'tmp_path' => null,
            ]);
            $p = $photo->property;
            if ($p && ! $p->cover_photo_id) {
                $p->update(['cover_photo_id' => $photo->id]);
            }
        } catch (Throwable $e) {
            $photo->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250, ''), 'tmp_path' => null]);
        } finally {
            $local->delete($tmpPath);   // o original nunca fica guardado
        }
    }

    public function delete(PropertyPhoto $photo): void
    {
        foreach ($photo->widths ?? [] as $w) {
            $this->disk()->delete($photo->path((int) $w));
        }
        if ($photo->tmp_path) {
            Storage::disk('local')->delete($photo->tmp_path);
        }
        $p = $photo->property;
        $photo->delete();
        if ($p && $p->cover_photo_id === $photo->id) {
            $p->update(['cover_photo_id' => $p->photos()->where('status', 'ready')->value('id')]);
        }
    }

    /** @param int[] $orderedIds */
    public function reorder(Property $p, array $orderedIds): void
    {
        foreach (array_values($orderedIds) as $i => $id) {
            PropertyPhoto::where('property_id', $p->id)->where('id', $id)->update(['position' => $i + 1]);
        }
    }

    /**
     * Reconverte fotos já prontas a partir da maior versão WebP (ex.: mudou a qualidade ou os
     * tamanhos). Como o original não é guardado, reconverter perde um pouco de qualidade:
     * use só quando necessário.
     */
    public function reencode(PropertyPhoto $photo): bool
    {
        $widths = $photo->widths ?? [];
        if (! $widths) {
            return false;
        }
        $largest = $photo->path((int) max($widths));
        $tmp = 'imoveis-tmp/'.$photo->uuid.'-reencode.webp';
        Storage::disk('local')->put($tmp, (string) $this->disk()->get($largest));
        foreach ($widths as $w) {
            $this->disk()->delete($photo->path((int) $w));
        }
        $photo->update(['status' => 'processing', 'tmp_path' => $tmp]);
        $this->process($photo->refresh());

        return $photo->refresh()->status === 'ready';
    }
}
