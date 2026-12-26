<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Estabelecimento do Delivery Food (ADR-107). */
class Store extends Model
{
    use SoftDeletes;

    protected $table = 'dl_stores';

    protected $fillable = ['owner_user_id', 'main_category_id', 'plan_id', 'slug', 'name', 'legal_name', 'responsible_name', 'document', 'document_hash', 'email', 'phone', 'whatsapp', 'about', 'address', 'address_number', 'complement', 'neighborhood', 'zip', 'municipality_id',
        'lat', 'lng', 'timezone', 'hours', 'logo_path', 'cover_path', 'cover_widths', 'status', 'review_note', 'license_note', 'license_verified_at', 'submitted_at', 'approved_at', 'paused', 'paused_until', 'pickup', 'delivers', 'delivery_mode', 'freight', 'min_order_cents',
        'prep_min', 'prep_max', 'max_open_orders', 'auto_accept', 'online_payment', 'door_payments', 'loyalty', 'rating_avg', 'rating_count', 'sold_count', 'featured_until'];

    protected $hidden = ['legal_name', 'responsible_name', 'document', 'document_hash', 'email', 'whatsapp'];

    protected $attributes = ['status' => 'draft', 'paused' => false, 'pickup' => true, 'delivers' => false, 'delivery_mode' => 'own', 'min_order_cents' => 0, 'prep_min' => 20, 'prep_max' => 40, 'auto_accept' => false, 'online_payment' => false, 'timezone' => 'America/Sao_Paulo', 'rating_count' => 0, 'sold_count' => 0];

    protected function casts(): array
    {
        return ['legal_name' => 'encrypted', 'responsible_name' => 'encrypted', 'document' => 'encrypted', 'email' => 'encrypted', 'lat' => 'float', 'lng' => 'float', 'hours' => 'array', 'cover_widths' => 'array', 'freight' => 'array', 'door_payments' => 'array', 'loyalty' => 'array',
            'license_verified_at' => 'datetime', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'paused_until' => 'datetime', 'featured_until' => 'datetime', 'paused' => 'boolean', 'pickup' => 'boolean', 'delivers' => 'boolean', 'auto_accept' => 'boolean', 'online_payment' => 'boolean',
            'min_order_cents' => 'integer', 'prep_min' => 'integer', 'prep_max' => 'integer', 'max_open_orders' => 'integer', 'rating_avg' => 'integer', 'rating_count' => 'integer', 'sold_count' => 'integer'];
    }

    /** Página no ar. Loja fechada ou pausada continua visível, marcada como tal. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('dl_stores.status', 'approved');
    }

    public function isPaused(): bool
    {
        return $this->paused && ($this->paused_until === null || $this->paused_until->isFuture());
    }

    public function isFeatured(): bool
    {
        return $this->featured_until !== null && $this->featured_until->isFuture();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function mainCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'main_category_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'dl_store_category')->orderBy('dl_categories.position');
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class)->orderBy('neighborhood');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('position')->orderBy('id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('position')->orderBy('id');
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    public function paymentAccount(): HasOne
    {
        return $this->hasOne(PaymentAccount::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
