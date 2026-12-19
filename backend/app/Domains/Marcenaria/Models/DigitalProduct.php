<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Projeto digital à venda (seção 19). `files` e `package` são privados: só o comprador com pagamento confirmado acessa. */
class DigitalProduct extends Model
{
    protected $table = 'mc_digital_products';

    protected $fillable = ['workshop_id', 'template_id', 'project_id', 'slug', 'title', 'description', 'price_cents', 'commission_bp', 'license', 'license_terms', 'files',
        'package', 'cover_path', 'customizable', 'status', 'sales_count'];

    protected $hidden = ['files', 'package'];

    protected function casts(): array
    {
        return ['files' => 'array', 'package' => 'array', 'customizable' => 'boolean'];
    }

    public function workshop()
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    /** O que aparece na vitrine (antes da compra): nada de arquivo, só a descrição e o que vem no pacote. */
    public function toPublicArray(): array
    {
        $pkg = $this->package ?? [];

        return ['id' => $this->id, 'slug' => $this->slug, 'title' => $this->title, 'description' => $this->description, 'price_cents' => (int) $this->price_cents,
            'license' => $this->license, 'license_terms' => $this->license_terms, 'customizable' => (bool) $this->customizable, 'cover' => $this->coverUrl(),
            'sales_count' => (int) $this->sales_count, 'status' => $this->status,
            'includes' => array_values(array_filter([isset($pkg['result']) ? 'Modelo 3D' : null, isset($pkg['plan']) ? 'Plano de corte' : null, isset($pkg['bom']) ? 'Lista de materiais e ferragens' : null,
                isset($pkg['assembly']) ? 'Manual de montagem' : null, $this->files ? count($this->files).' arquivo(s) de fabricação' : null])),
            'summary' => $pkg['summary'] ?? null,
            'workshop' => $this->workshop ? ['id' => $this->workshop->id, 'slug' => $this->workshop->slug, 'trade_name' => $this->workshop->trade_name] : null];
    }
}
