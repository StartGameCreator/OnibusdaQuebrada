<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class AppointmentItem extends Model
{
    protected $table = 'bb_appointment_items';

    public $timestamps = false;

    protected $fillable = ['appointment_id', 'service_id', 'name', 'duration_min', 'price_cents'];
}
