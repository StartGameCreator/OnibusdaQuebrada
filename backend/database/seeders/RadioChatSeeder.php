<?php

namespace Database\Seeders;

use App\Domains\RadioChat\Models\RadioChatRoom;
use Illuminate\Database\Seeder;

/** Salas iniciais do site da rádio (podem ser editadas ou desativadas no painel). */
class RadioChatSeeder extends Seeder
{
    public function run(): void
    {
        $rooms = [
            ['slug' => 'geral', 'name' => 'Resenha geral', 'emoji' => '📻', 'description' => 'Papo sobre o que está tocando agora.', 'slow_mode_seconds' => 5],
            ['slug' => 'pedidos', 'name' => 'Pedidos e salves', 'emoji' => '🎤', 'description' => 'Mande seu salve e combine pedidos com a galera.', 'slow_mode_seconds' => 10],
            ['slug' => 'rap-trap', 'name' => 'Rap e trap', 'emoji' => '🎧', 'description' => 'Lançamentos, batalhas e cena local.', 'slow_mode_seconds' => 5],
            ['slug' => 'funk', 'name' => 'Funk', 'emoji' => '🔊', 'description' => 'Bailes, MCs e DJs da quebrada.', 'slow_mode_seconds' => 5],
            ['slug' => 'pagode-samba', 'name' => 'Pagode e samba', 'emoji' => '🥁', 'description' => 'Roda de conversa do pagode.', 'slow_mode_seconds' => 5],
            ['slug' => 'games', 'name' => 'Games e internet', 'emoji' => '🎮', 'description' => 'Jogos, streams e memes (sem links).', 'slow_mode_seconds' => 5],
        ];
        foreach ($rooms as $i => $room) {
            RadioChatRoom::firstOrCreate(['slug' => $room['slug']], [...$room, 'sort' => $i]);
        }
    }
}
