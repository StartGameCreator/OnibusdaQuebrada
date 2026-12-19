<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Preferência de aviso por WhatsApp (consentimento explícito, com data; sair a qualquer momento). */
class NotificationPref extends Model
{
    protected $table = 'mc_notification_prefs';

    protected $fillable = ['user_id', 'whatsapp_opt_in', 'whatsapp_phone', 'whatsapp_opt_in_at', 'whatsapp_opt_out_at', 'events'];

    protected $hidden = ['whatsapp_phone'];

    protected function casts(): array
    {
        return ['whatsapp_opt_in' => 'boolean', 'whatsapp_phone' => 'encrypted', 'whatsapp_opt_in_at' => 'datetime', 'whatsapp_opt_out_at' => 'datetime', 'events' => 'array'];
    }
}
