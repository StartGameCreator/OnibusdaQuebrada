<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Learning\Services\CourseVideo;
use App\Domains\Marcenaria\Jobs\ProcessMcMedia;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\PortfolioMedia;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Media\Services\WebpConverter;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Logo, capa e portfólio: fotos em WebP (sem metadados, mesmo processo dos outros portais) e vídeos por link. */
class McMediaService
{
    public function __construct(private readonly WebpConverter $converter) {}

    private function disk()
    {
        return Storage::disk(config('onibus.realestate.photo_disk'));
    }

    private function limit(Workshop $w): int
    {
        $limits = Plan::where('slug', $w->plan_slug)->value('limits');
        $limits = is_string($limits) ? json_decode($limits, true) : $limits;

        return (int) ($limits['portfolio_media'] ?? config('onibus.marcenaria.portfolio_media_default'));
    }

    public function upload(Workshop $w, string $role, UploadedFile $file, ?int $portfolioId = null, ?string $alt = null): PortfolioMedia
    {
        if ($role === 'portfolio' && PortfolioMedia::where('workshop_id', $w->id)->where('role', 'portfolio')->count() >= $this->limit($w)) {
            throw new TrackingException('too_many_media', 'Você chegou ao limite de fotos e vídeos do seu plano.', 422);
        }
        $uuid = (string) Str::uuid();
        $m = PortfolioMedia::create([
            'workshop_id' => $w->id, 'portfolio_id' => $portfolioId, 'role' => $role, 'kind' => 'photo', 'uuid' => $uuid, 'status' => 'processing',
            'position' => (int) PortfolioMedia::where('workshop_id', $w->id)->where('portfolio_id', $portfolioId)->max('position') + 1,
            'tmp_path' => $file->storeAs('marcenaria-tmp', $uuid.'.'.($file->guessExtension() ?: 'img'), 'local'), 'original_bytes' => $file->getSize(),
            'alt' => $alt ? Str::limit(strip_tags($alt), 160, '') : null,
        ]);
        ProcessMcMedia::dispatch($m->id);

        return $m->refresh();
    }

    public function addVideo(Workshop $w, int $portfolioId, string $url, ?string $alt): PortfolioMedia
    {
        $v = CourseVideo::parse($url) ?? throw new TrackingException('invalid_video', 'Link de vídeo não reconhecido (YouTube, Instagram, TikTok, Facebook, Vimeo…).', 422);
        if (PortfolioMedia::where('workshop_id', $w->id)->where('role', 'portfolio')->count() >= $this->limit($w)) {
            throw new TrackingException('too_many_media', 'Você chegou ao limite de fotos e vídeos do seu plano.', 422);
        }

        return PortfolioMedia::create([
            'workshop_id' => $w->id, 'portfolio_id' => $portfolioId, 'role' => 'portfolio', 'kind' => 'video', 'uuid' => (string) Str::uuid(), 'status' => 'ready',
            'video_provider' => $v['provider'], 'video_id' => $v['ref'], 'video_url' => mb_substr($url, 0, 300), 'alt' => $alt ? Str::limit(strip_tags($alt), 160, '') : null,
            'position' => (int) PortfolioMedia::where('workshop_id', $w->id)->where('portfolio_id', $portfolioId)->max('position') + 1,
        ]);
    }

    public function process(PortfolioMedia $m): void
    {
        $local = Storage::disk('local');
        $tmp = $m->tmp_path;
        if (! $tmp || ! $local->exists($tmp)) {
            $m->update(['status' => 'failed', 'error' => 'Arquivo não encontrado. Envie a foto de novo.']);

            return;
        }
        @ini_set('memory_limit', '512M');
        try {
            $widths = $m->role === 'logo' ? [160, 320] : config('onibus.marcenaria.photo_widths');
            $r = $this->converter->convert($local->path($tmp), $widths, (int) config('onibus.realestate.webp_quality'), $m->role === 'logo' ? 120 : 400);
            foreach ($r['files'] as $w => $data) {
                $this->disk()->put($m->path($w), $data, ['visibility' => 'public', 'ContentType' => 'image/webp', 'CacheControl' => 'public, max-age=31536000, immutable']);
            }
            $m->update(['status' => 'ready', 'widths' => array_keys($r['files']), 'width' => min(32767, $r['width']), 'height' => min(32767, $r['height']),
                'webp_bytes' => $r['bytes'], 'placeholder' => $r['placeholder'], 'tmp_path' => null, 'error' => null]);
            $this->attach($m);
        } catch (Throwable $e) {
            $m->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 240, ''), 'tmp_path' => null]);
        } finally {
            $local->delete($tmp);
        }
    }

    private function attach(PortfolioMedia $m): void
    {
        $field = match ($m->role) {
            'logo' => 'logo_media_id', 'cover' => 'cover_media_id', default => null
        };
        $w = $field ? Workshop::find($m->workshop_id) : null;
        if (! $w) {
            return;
        }
        $old = $w->{$field};
        $w->update([$field => $m->id]);
        if ($old && $old !== $m->id && ($prev = PortfolioMedia::find($old))) {
            $this->delete($prev);
        }
    }

    public function delete(PortfolioMedia $m): void
    {
        foreach ($m->widths ?? [] as $w) {
            $this->disk()->delete($m->path((int) $w));
        }
        if ($m->tmp_path) {
            Storage::disk('local')->delete($m->tmp_path);
        }
        $m->delete();
    }
}
