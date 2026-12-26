<?php

namespace App\Domains\Mecanica\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Mecanica\Engine\BookingRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Oficina mecânica (ADR-102). */
class Workshop extends Model
{
    use SoftDeletes;

    protected $table = 'me_workshops';

    protected $fillable = ['owner_user_id', 'main_category_id', 'slug', 'name', 'legal_name', 'responsible_name', 'document', 'document_hash', 'email', 'phone', 'whatsapp', 'whatsapp_message', 'about', 'address', 'address_number', 'complement', 'neighborhood', 'zip', 'municipality_id', 'lat', 'lng', 'timezone', 'website', 'instagram', 'facebook', 'youtube', 'hours', 'logo_path', 'status', 'paused', 'review_note', 'submitted_at', 'approved_at', 'google_place_id', 'google_state', 'google_url', 'google_verified_at', 'google_verified_by', 'rating_avg', 'rating_count', 'booking_enabled', 'booking', 'featured_until'];

    protected function casts(): array
    {
        return ['legal_name' => 'encrypted', 'responsible_name' => 'encrypted', 'document' => 'encrypted', 'email' => 'encrypted', 'hours' => 'array', 'booking' => 'array', 'lat' => 'float', 'lng' => 'float', 'paused' => 'boolean',
            'booking_enabled' => 'boolean', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'google_verified_at' => 'datetime', 'featured_until' => 'datetime', 'rating_avg' => 'integer', 'rating_count' => 'integer'];
    }

    /** Dados do responsável nunca saem por descuido num toArray(). */
    protected $hidden = ['legal_name', 'responsible_name', 'document', 'document_hash', 'email', 'whatsapp'];

    /** Só o que está no ar para o visitante. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('me_workshops.status', 'approved')->where('me_workshops.paused', false);
    }

    public function isLive(): bool
    {
        return $this->status === 'approved' && ! $this->paused;
    }

    public function isFeatured(): bool
    {
        return $this->featured_until !== null && $this->featured_until->isFuture();
    }

    public function rules(): array
    {
        return BookingRules::normalize($this->booking ?? []);
    }

    public function connection(string $purpose): ?GoogleConnection
    {
        return $this->connections->firstWhere('purpose', $purpose);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function mainCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'main_category_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'me_workshop_category')->orderBy('me_categories.position');
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class)->orderBy('position')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderByDesc('is_main')->orderBy('position')->orderBy('id');
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class)->orderByDesc('is_main')->orderBy('position')->orderBy('id');
    }

    public function resources(): HasMany
    {
        return $this->hasMany(Resource::class)->orderBy('kind')->orderBy('id');
    }

    public function connections(): HasMany
    {
        return $this->hasMany(GoogleConnection::class);
    }
}
