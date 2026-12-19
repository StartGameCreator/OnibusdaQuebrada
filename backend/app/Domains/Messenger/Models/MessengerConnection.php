<?php

namespace App\Domains\Messenger\Models;

use Illuminate\Database\Eloquent\Model;

class MessengerConnection extends Model
{
    protected $fillable = ['pair_key', 'requester_id', 'addressee_id', 'status', 'responded_at'];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }

    public static function key(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }

    public static function between(int $a, int $b): ?self
    {
        return static::where('pair_key', static::key($a, $b))->first();
    }

    public static function connected(int $a, int $b): bool
    {
        return static::where('pair_key', static::key($a, $b))->where('status', 'accepted')->exists();
    }

    public function otherId(int $me): int
    {
        return $this->requester_id === $me ? $this->addressee_id : $this->requester_id;
    }
}
