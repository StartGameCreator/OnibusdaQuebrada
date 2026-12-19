<?php

use App\Domains\Communication\Models\ChatRoomMember;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Canais públicos (sem autorização): tracking.live e tracking.line.{id}
 * — transportam apenas dados do veículo.
 *
 * Canais privados abaixo exigem autorização.
 */

// Painel operacional da empresa (Fase 1: reservado; Fase 3: comunicados internos)
Broadcast::channel('company.{companyId}', function (User $user, int $companyId) {
    return $user->hasPermission('companies.manage')
        || $user->belongsToCompany($companyId, [...MemberPosition::managers(), MemberPosition::Inspector->value]);
});

// Notificações pessoais
Broadcast::channel('user.{userId}', fn (User $user, int $userId) => $user->id === $userId);

// Rede de profissionais: só membros da sala
Broadcast::channel('chat.room.{roomId}', function (User $user, int $roomId) {
    return ChatRoomMember::where('chat_room_id', $roomId)->where('user_id', $user->id)->exists();
});
