<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Conversation;
use App\Domains\Marcenaria\Models\Message;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Conversa de negócio cliente ↔ marcenaria: texto, anexos (foto, áudio, vídeo, documento em disco privado) e pedidos de aprovação (ADR-067). */
class ConversationService
{
    public function __construct(private readonly WorkshopAccess $access, private readonly McNotifier $notify) {}

    public function open(int $workshopId, int $customerId, ?string $subjectType, ?int $subjectId, ?string $title): Conversation
    {
        return Conversation::firstOrCreate(
            ['workshop_id' => $workshopId, 'customer_user_id' => $customerId, 'subject_type' => $subjectType, 'subject_id' => $subjectId],
            ['title' => $title ? mb_substr($title, 0, 120) : null],
        );
    }

    public function send(Conversation $c, User $u, string $side, string $body): Message
    {
        $body = trim(strip_tags($body));
        if ($body === '') {
            throw new TrackingException('empty', 'Escreva a mensagem.', 422);
        }
        $m = DB::transaction(function () use ($c, $u, $side, $body) {
            $m = Message::create(['conversation_id' => $c->id, 'sender_user_id' => $u->id, 'sender_side' => $side, 'kind' => 'text', 'body' => mb_substr($body, 0, 4000)]);
            $c->update(['last_message_at' => now()]);
            $c->increment($side === 'customer' ? 'workshop_unread' : 'customer_unread');

            return $m;
        });
        $to = $side === 'customer' ? $this->access->notifyIds($c->workshop_id, 'chat') : [$c->customer_user_id];
        $this->notify->send('mc.message', ['conversation_id' => $c->id, 'workshop_id' => $c->workshop_id, 'message' => $m->toApiArray()], $to);

        return $m;
    }

    /** Tipos aceitos nos anexos (conferidos pelo conteúdo do arquivo, não pela extensão). */
    public const ATTACH_MIMES = [
        'image/jpeg' => 'image', 'image/png' => 'image', 'image/webp' => 'image',
        'audio/webm' => 'audio', 'audio/ogg' => 'audio', 'audio/mpeg' => 'audio', 'audio/mp4' => 'audio', 'audio/x-m4a' => 'audio', 'video/webm' => 'audio',
        'video/mp4' => 'video', 'video/quicktime' => 'video',
        'application/pdf' => 'file',
    ];

    public function attach(Conversation $c, User $u, string $side, UploadedFile $file, ?string $caption): Message
    {
        $mime = (string) $file->getMimeType();
        $kind = self::ATTACH_MIMES[$mime] ?? throw new TrackingException('file_type', 'Tipo de arquivo não aceito. Envie foto, áudio, vídeo MP4 ou PDF.', 422);
        $ext = match ($mime) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'video/quicktime' => 'mov',
            'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg', default => 'webm' };
        ['disk' => $disk, 'path' => $path] = \App\Domains\Marcenaria\Support\PrivateFiles::put($file, "marcenaria/chat/{$c->id}", Str::uuid().'.'.$ext);
        $m = DB::transaction(function () use ($c, $u, $side, $kind, $mime, $path, $disk, $file, $caption) {
            $m = Message::create(['conversation_id' => $c->id, 'sender_user_id' => $u->id, 'sender_side' => $side, 'kind' => $kind,
                'body' => $caption ? mb_substr(trim(strip_tags($caption)), 0, 500) : null, 'attachment_path' => $path, 'attachment_mime' => $mime,
                'attachment_bytes' => (int) $file->getSize(), 'meta' => ['name' => mb_substr(preg_replace('/[^\w.\- ]+/u', '_', (string) $file->getClientOriginalName()), 0, 120), 'disk' => $disk]]);
            $c->update(['last_message_at' => now()]);
            $c->increment($side === 'customer' ? 'workshop_unread' : 'customer_unread');

            return $m;
        });
        $to = $side === 'customer' ? $this->access->notifyIds($c->workshop_id, 'chat') : [$c->customer_user_id];
        $this->notify->send('mc.message', ['conversation_id' => $c->id, 'workshop_id' => $c->workshop_id, 'message' => $m->toApiArray()], $to);

        return $m;
    }

    /** Arquivo do anexo — o controller já conferiu que quem pede participa da conversa. */
    public function attachment(Conversation $c, int $messageId): array
    {
        $m = Message::where('conversation_id', $c->id)->whereNotNull('attachment_path')->findOrFail($messageId);
        $disk = $m->meta['disk'] ?? 'local';
        if (! \App\Domains\Marcenaria\Support\PrivateFiles::exists($disk, $m->attachment_path)) {
            throw new TrackingException('gone', 'Arquivo não encontrado.', 404);
        }

        return ['disk' => $disk, 'path' => $m->attachment_path, 'mime' => $m->attachment_mime, 'name' => $m->meta['name'] ?? basename($m->attachment_path)];
    }

    /** A marcenaria pede aprovação de uma alteração; o cliente aprova ou recusa (fica no histórico). */
    public function requestApproval(Conversation $c, User $u, string $title, string $description): Message
    {
        $m = Message::create(['conversation_id' => $c->id, 'sender_user_id' => $u->id, 'sender_side' => 'workshop', 'kind' => 'approval',
            'body' => mb_substr(trim(strip_tags($description)), 0, 2000), 'meta' => ['title' => mb_substr(trim(strip_tags($title)), 0, 120), 'status' => 'pending']]);
        $c->update(['last_message_at' => now()]);
        $c->increment('customer_unread');
        $this->notify->send('mc.message', ['conversation_id' => $c->id, 'workshop_id' => $c->workshop_id, 'message' => $m->toApiArray()], [$c->customer_user_id]);

        return $m;
    }

    public function decideApproval(Conversation $c, User $u, int $messageId, bool $approved, ?string $comment): Message
    {
        if ($c->customer_user_id !== $u->id) {
            throw new TrackingException('not_yours', 'Conversa não encontrada.', 404);
        }
        $m = Message::where('conversation_id', $c->id)->where('kind', 'approval')->findOrFail($messageId);
        if (($m->meta['status'] ?? null) !== 'pending') {
            throw new TrackingException('decided', 'Este pedido já foi respondido.', 422);
        }
        $m->update(['meta' => [...$m->meta, 'status' => $approved ? 'approved' : 'rejected', 'decided_at' => now()->toIso8601String(), 'comment' => $comment ? mb_substr(trim(strip_tags($comment)), 0, 500) : null]]);
        $this->send($c, $u, 'customer', ($approved ? '✔ Aprovado: ' : '✖ Recusado: ').($m->meta['title'] ?? 'alteração').($comment ? " — {$comment}" : ''));

        return $m;
    }

    public function read(Conversation $c, string $side): void
    {
        $c->update([$side === 'customer' ? 'customer_unread' : 'workshop_unread' => 0]);
    }

    public function view(Conversation $c, string $side): array
    {
        $c->loadMissing(['workshop.logo', 'customer']);

        return [
            'id' => $c->id, 'title' => $c->title, 'subject_type' => $c->subject_type, 'subject_id' => $c->subject_id,
            'last_message_at' => $c->last_message_at?->toIso8601String(), 'unread' => $side === 'customer' ? $c->customer_unread : $c->workshop_unread,
            'workshop' => ['id' => $c->workshop_id, 'slug' => $c->workshop?->slug, 'trade_name' => $c->workshop?->trade_name, 'logo' => $c->workshop?->logo?->toApiArray()],
            'customer' => ['id' => $c->customer_user_id, 'name' => $c->customer?->name, 'avatar' => $c->customer?->avatar_url],
        ];
    }

    public function messages(Conversation $c, ?int $before = null): array
    {
        return Message::where('conversation_id', $c->id)->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')->limit(60)->get()->reverse()->map->toApiArray()->values()->all();
    }
}
