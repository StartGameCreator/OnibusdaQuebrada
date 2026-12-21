<?php

namespace App\Domains\Radio\Models;

use App\Domains\Radio\Support\StudioVideo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RadioStation extends Model
{
    protected $fillable = [
        'name', 'stream_url', 'nowplaying_api_url', 'logo_url', 'description', 'is_active',
        'azuracast_base_url', 'azuracast_station', 'azuracast_api_key', 'auto_recover',
        'health_status', 'health_checked_at', 'offline_since', 'last_recovery_at', 'public_site_url',
        'video_enabled', 'video_provider', 'video_ref', 'video_title',
    ];

    protected $hidden = ['azuracast_api_key'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'auto_recover' => 'boolean',
            'video_enabled' => 'boolean',
            'azuracast_api_key' => 'encrypted',
            'health_checked_at' => 'datetime',
            'offline_since' => 'datetime',
            'last_recovery_at' => 'datetime',
        ];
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
