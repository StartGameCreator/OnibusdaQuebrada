<?php

namespace App\Domains\Notification\Models;

use Illuminate\Database\Eloquent\Model;

class AppNotification extends Model
{
    protected $fillable = ['device_hash', 'company_id', 'type', 'title', 'body', 'data', 'read_at'];

    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime'];
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'data' => $this->data,
            'read' => $this->read_at !== null,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
