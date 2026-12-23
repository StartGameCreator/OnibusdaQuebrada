<?php

namespace App\Domains\Radio\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Radio\Support\StudioVideo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class RadioStation extends Model
{
    protected $fillable = [
        'name', 'slug', 'municipality_id', 'is_default', 'sort', 'stream_url', 'nowplaying_api_url', 'logo_url', 'description', 'is_active',
        'azuracast_base_url', 'azuracast_station', 'azuracast_api_key', 'auto_recover',
        'health_status', 'health_checked_at', 'offline_since', 'last_recovery_at', 'public_site_url',
        'video_enabled', 'video_provider', 'video_ref', 'video_title',
    ];

    protected $hidden = ['azuracast_api_key', 'video_key_hash'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'sort' => 'integer',
            'auto_recover' => 'boolean',
            'video_enabled' => 'boolean',
            'azuracast_api_key' => 'encrypted',
            'health_checked_at' => 'datetime',
            'offline_since' => 'datetime',
            'last_recovery_at' => 'datetime',
            'video_key_set_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Endereço curto único (radio.daquebrada.app.br/?radio=slug), gerado do nome.
        static::creating(function (RadioStation $s) {
            if (! $s->slug) {
                $base = Str::slug((string) $s->name) ?: 'radio';
                $slug = $base;
                for ($n = 2; static::where('slug', $slug)->exists(); $n++) {
                    $slug = $base.'-'.$n;
                }
                $s->slug = $slug;
            }
            if (! static::query()->exists()) {
                $s->is_default = true; // a primeira estação é a padrão
            }
        });
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * Estação ativa pelo endereço curto; sem endereço (ou endereço desconhecido), a padrão.
     * Nunca devolve estação desligada ao público.
     */
    public static function resolvePublic(?string $slug = null): ?self
    {
        $q = static::query()->where('is_active', true)->with('programs');
        if ($slug && ($s = (clone $q)->where('slug', $slug)->first())) {
            return $s;
        }

        return (clone $q)->orderByDesc('is_default')->orderBy('sort')->orderBy('id')->first();
    }

    /** Estação para o painel: pelo id informado, senão a padrão (ativa ou não). */
    public static function resolveAdmin(mixed $id = null): ?self
    {
        if ($id !== null && $id !== '' && ($s = static::find((int) $id))) {
            return $s;
        }

        return static::query()->orderByDesc('is_default')->orderBy('sort')->orderBy('id')->first();
    }

    public function programs(): HasMany
    {
        return $this->hasMany(RadioProgram::class)->orderBy('weekday')->orderBy('starts_at');
    }

    public function healthEvents(): HasMany
    {
        return $this->hasMany(RadioHealthEvent::class)->latest('id');
    }

    public function hasAzuraCast(): bool
    {
        return (bool) ($this->azuracast_base_url && $this->azuracast_station);
    }

    /** Janela de vídeo do locutor (dados públicos), ou null se a câmera estiver desligada. */
    public function studioVideo(): ?array
    {
        if (! $this->video_enabled || ! $this->video_provider || ! $this->video_ref) {
            return null;
        }

        return [...StudioVideo::toArray($this->video_provider, $this->video_ref), 'title' => $this->video_title];
    }

    /** Estação com AzuraCast configurado e chave de API (operações administrativas). */
    public function canManageAzuraCast(): bool
    {
        return $this->hasAzuraCast() && (bool) $this->azuracast_api_key;
    }
}
