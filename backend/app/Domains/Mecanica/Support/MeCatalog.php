<?php

namespace App\Domains\Mecanica\Support;

use App\Domains\Identity\Enums\RoleSlug;
use Illuminate\Support\Str;

/** Listas fixas do Mecânicos da Quebrada (rótulos, permissões e regras sem valor comercial). */
final class MeCatalog
{
    /** Quem faz o quê no painel administrativo (além do superadministrador, que faz tudo). */
    public const PERMS = [
        'workshops' => ['mechanic_admin', 'moderator'],               // analisar, editar, suspender
        'moderation' => ['mechanic_admin', 'moderator'],              // fotos, vídeos, serviços, avaliações e denúncias
        'catalog' => ['mechanic_admin'],                              // especialidades e cidades
        'bookings' => ['mechanic_admin'],                             // agendamentos, sem os dados do cliente
        'highlights' => ['mechanic_admin', 'commercial_manager'],     // destaque pago
        'people' => ['mechanic_admin'],                               // mecânicos e clientes
        'integrations' => ['mechanic_admin'],                         // situação das conexões Google
        'reports' => ['mechanic_admin', 'commercial_manager'],
        'audit' => [],                                                // só superadministrador
    ];

    /** O que cada papel da oficina pode fazer. */
    public const MEMBER_ROLES = ['owner' => 'Responsável', 'manager' => 'Gerente', 'attendant' => 'Atendente'];

    public const MEMBER_PERMS = [
        'owner' => ['profile', 'content', 'agenda', 'bookings', 'reviews', 'metrics', 'google', 'team'],
        'manager' => ['profile', 'content', 'agenda', 'bookings', 'reviews', 'metrics'],
        'attendant' => ['bookings'],
    ];

    public const STATUS = ['draft' => 'Rascunho', 'pending' => 'Pendente', 'reviewing' => 'Em análise', 'approved' => 'Aprovado', 'rejected' => 'Rejeitado', 'suspended' => 'Suspenso'];

    /** Situação no Google. Escolher o lugar no mapa nunca vale como prova de que a pessoa é dona. */
    public const GOOGLE_STATES = ['none' => 'Sem vínculo com o Google', 'found' => 'Localização encontrada no Google', 'claimed' => 'Cadastro reivindicado', 'verified' => 'Propriedade comercial verificada'];

    public const BOOKING_STATUS = ['pending' => 'Aguardando confirmação', 'confirmed' => 'Confirmado', 'in_service' => 'Em atendimento', 'done' => 'Concluído', 'cancelled' => 'Cancelado', 'refused' => 'Recusado', 'no_show' => 'Não compareceu'];

    public const PHOTO_KINDS = ['facade' => 'Fachada', 'reception' => 'Recepção', 'area' => 'Área de manutenção', 'equipment' => 'Equipamentos', 'tools' => 'Ferramentas', 'team' => 'Equipe',
        'work' => 'Serviços realizados', 'before_after' => 'Antes e depois', 'structure' => 'Estrutura física'];

    public const VIDEO_KINDS = ['intro' => 'Apresentação da oficina', 'mechanics' => 'Apresentação dos mecânicos', 'work' => 'Serviços realizados', 'diagnosis' => 'Diagnósticos', 'repair' => 'Reparos',
        'preventive' => 'Manutenção preventiva', 'before_after' => 'Antes e depois', 'testimonial' => 'Depoimentos', 'demo' => 'Demonstrações técnicas', 'backstage' => 'Bastidores'];

    public const RESOURCE_KINDS = ['mechanic' => 'Mecânico', 'lift' => 'Elevador', 'box' => 'Box', 'equipment' => 'Equipamento'];

    public const BLOCK_KINDS = ['holiday' => 'Feriado', 'vacation' => 'Férias', 'dayoff' => 'Folga', 'manual' => 'Bloqueio'];

    public const REPORT_REASONS = ['wrong' => 'Informação errada', 'fake' => 'Oficina ou avaliação falsa', 'offense' => 'Ofensa ou preconceito', 'privacy' => 'Expõe dados de alguém', 'image' => 'Imagem ou vídeo impróprio', 'fraud' => 'Golpe ou cobrança indevida', 'other' => 'Outro motivo'];

    public const ICONS = ['cog', 'zap', 'cpu', 'hammer', 'paint', 'snowflake', 'activity', 'compass', 'disc', 'gauge', 'droplet', 'wind', 'package', 'car', 'truck', 'bike', 'battery', 'shield'];

    public const WHATSAPP_MESSAGE = 'Olá! Encontrei sua oficina pelo Marketplace Mecânicos Da Quebrada e gostaria de solicitar informações sobre um serviço.';

    /** @return string[] papéis que abrem a área administrativa */
    public static function staffRoles(): array
    {
        return array_values(array_unique([RoleSlug::SuperAdmin->value, ...array_merge(...array_values(self::PERMS))]));
    }

    /** Texto do usuário sem HTML e com espaços normais. */
    public static function clean(?string $s, int $max): ?string
    {
        if ($s === null) {
            return null;
        }
        $s = trim((string) preg_replace('/[ \t]+/u', ' ', strip_tags($s)));
        $s = (string) preg_replace("/\n{3,}/", "\n\n", $s);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    /** Endereço da página: nome-cidade-uf. */
    public static function slug(string $name, ?string $citySlug): string
    {
        return trim(substr(Str::slug($name) ?: 'oficina', 0, 60), '-').($citySlug ? "-{$citySlug}" : '');
    }

    public static function code(): string
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $s = '';
        for ($i = 0; $i < 8; $i++) {
            $s .= $abc[random_int(0, strlen($abc) - 1)];
        }

        return "MQ-{$s}";
    }

    /** Impressão com chave: compara documento, telefone ou e-mail sem guardar o valor aberto. */
    public static function hash(string $kind, string $value): string
    {
        return hash_hmac('sha256', "mecanicos:{$kind}:{$value}", (string) config('app.key'));
    }

    /** Número brasileiro com DDD, só dígitos, sem o 55; null se não for válido. */
    public static function phone(?string $v): ?string
    {
        $n = (string) preg_replace('/\D/', '', (string) $v);
        if (strlen($n) > 11 && str_starts_with($n, '55')) {
            $n = substr($n, 2);
        }

        return preg_match('/^[1-9]{2}(9\d{8}|[2-5]\d{7})$/', $n) ? $n : null;
    }

    /** CPF (11 dígitos) ou CNPJ, inclusive o alfanumérico emitido desde julho de 2026. Devolve só os caracteres úteis. */
    public static function document(?string $v): ?string
    {
        $c = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $v));
        if (preg_match('/^(.)\1+$/', $c)) {
            return null;
        }
        if (preg_match('/^\d{11}$/', $c)) {
            foreach ([9, 10] as $t) {
                $sum = 0;
                for ($i = 0; $i < $t; $i++) {
                    $sum += (int) $c[$i] * ($t + 1 - $i);
                }
                if ((int) $c[$t] !== (10 * $sum) % 11 % 10) {
                    return null;
                }
            }

            return $c;
        }
        if (! preg_match('/^[0-9A-Z]{12}\d{2}$/', $c)) {
            return null;
        }
        foreach ([12, 13] as $len) {
            $sum = 0;
            for ($i = 0; $i < $len; $i++) {
                $sum += (ord($c[$i]) - 48) * (($len - 1 - $i) % 8 + 2);
            }
            if ((int) $c[$len] !== ($sum % 11 < 2 ? 0 : 11 - $sum % 11)) {
                return null;
            }
        }

        return $c;
    }

    /** Link, e-mail ou telefone dentro de comentário público. */
    public static function hasContact(string $t): bool
    {
        return (bool) preg_match('~(https?://|www\.|@[a-z0-9._]{3,}|\b[a-z0-9-]+\.(com|net|org|io|me|app|br|ly|site|online|xyz)(/|\b)|(?:\d[\s().-]?){10,})~iu', $t);
    }
}
