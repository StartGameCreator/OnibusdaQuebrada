<?php

namespace App\Domains\Tv\Services;

use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Tv\Models\TvBanner;
use App\Domains\Tv\Models\TvCategory;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvPerson;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvStream;
use App\Support\Og\OgCoverImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Capas e banners em WebP sem metadados, com o conversor comum dos portais. */
class TvImages
{
    public const OG_FOLDER = 'tv/og';

    /** tipo => [model, coluna, largura, menor lado aceito] */
    public const TYPES = [
        'programa-capa' => [TvProgram::class, 'cover_path', 960, 360],
        'programa-banner' => [TvProgram::class, 'banner_path', 1920, 500],
        'episodio' => [TvEpisode::class, 'cover_path', 960, 360],
        'canal' => [TvCategory::class, 'image_path', 1920, 360],
        'pessoa' => [TvPerson::class, 'photo_path', 480, 200],
        'banner' => [TvBanner::class, 'image_path', 1920, 500],
        'transmissao' => [TvStream::class, 'cover_path', 960, 360],
    ];

    public function __construct(private readonly BtMedia $media) {}

    public function put(string $type, Model $m, ?UploadedFile $file): void
    {
        [, $col, $width, $min] = self::TYPES[$type];
        $new = $file ? $this->media->single($file, "tv/{$type}", $width, $min) : null;
        self::erase($m->{$col});
        $m->update([$col => $new]);
    }

    /** Cópia do arquivo: apagar a original não derruba a da cópia. */
    public static function copy(?string $path): ?string
    {
        if (! $path || ! BtMedia::disk()->exists($path)) {
            return null;
        }
        $to = dirname($path).'/'.Str::uuid().'.webp';
        BtMedia::disk()->copy($path, $to);

        return $to;
    }

    public static function erase(?string $path): void
    {
        if ($path) {
            OgCoverImage::forget(BtMedia::diskName(), $path, self::OG_FOLDER);
            BtMedia::delete($path);
        }
    }

    public static function url(?string $path): ?string
    {
        return BtMedia::url($path);
    }
}
