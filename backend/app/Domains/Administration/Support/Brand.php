<?php

namespace App\Domains\Administration\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/** Marca do site central, editada em Admin → Logo do site. Sem logo salva, o site usa a padrão dele. */
final class Brand
{
    public static function disk(): Filesystem
    {
        return Storage::disk('public');
    }

    public static function path(): ?string
    {
        return config('onibus.brand.logo_path') ?: null;
    }

    /** @return array{logo_url: ?string, show_name: bool} */
    public static function toArray(): array
    {
        $path = self::path();

        return ['logo_url' => $path ? self::disk()->url($path) : null, 'show_name' => (string) config('onibus.brand.show_name') !== '0'];
    }
}
