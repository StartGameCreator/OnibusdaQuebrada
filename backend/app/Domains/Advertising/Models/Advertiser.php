<?php

namespace App\Domains\Advertising\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Advertiser extends Model
{
    public const CATEGORIES = ['supermercado', 'farmacia', 'restaurante', 'lanchonete', 'academia', 'oficina', 'roupas', 'eletronicos', 'servicos', 'comercio'];

    protected $fillable = ['user_id', 'business_name', 'document', 'category', 'phone', 'email', 'address', 'municipality_id', 'status', 'payment_customer_ref'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(AdvertisingCampaign::class);
    }
}
