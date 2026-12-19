<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\CultureCatalog;
use Illuminate\Database\Eloquent\Model;

class CultureLink extends Model
{
    public $timestamps = false;

    protected $fillable = ['culture_profile_id', 'platform', 'url', 'position', 'featured'];

    protected function casts(): array
    {
        return ['featured' => 'boolean'];
    }

    public function toApiArray(): array
    {
        [$label, $type] = CultureCatalog::PLATFORMS[$this->platform] ?? [$this->platform, 'site'];

        return ['id' => $this->id, 'platform' => $this->platform, 'label' => $label, 'type' => $type, 'url' => $this->url, 'featured' => $this->featured, 'embed' => CultureCatalog::embed($this->platform, $this->url)];
    }
}
