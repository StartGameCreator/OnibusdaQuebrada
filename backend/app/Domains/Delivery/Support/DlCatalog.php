<?php

namespace App\Domains\Delivery\Support;

use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Mecanica\Support\MeCatalog;
use Illuminate\Support\Str;

/** Listas fixas do Delivery Food (rótulos e permissões). Nenhum valor comercial aqui. */
final class DlCatalog
{
    /** Quem faz o quê no painel administrativo (além do superadministrador, que faz tudo). */
    public const PERMS = [
        'stores' => ['delivery_admin', 'moderator'],                // analisar, editar, suspender
        'couriers' => ['delivery_admin', 'moderator'],              // documentos e bloqueio
        'orders' => ['delivery_admin'],
        'payments' => ['delivery_admin'],                           // transações, webhooks e conciliação
        'commercial' => ['delivery_admin'],                         // comissão, planos e acerto
        'marketing' => ['delivery_admin', 'commercial_manager'],    // cupons da plataforma, banners e destaque
        'catalog' => ['delivery_admin'],                            // categorias e cidades
        'moderation' => ['delivery_admin', 'moderator'],            // avaliações e denúncias
        'support' => ['delivery_admin', 'moderator'],
        'people' => ['delivery_admin'],
        'reports' => ['delivery_admin', 'commercial_manager'],
        'settings' => [],                                           // só superadministrador
        'audit' => [],
    ];

    public const MEMBER_ROLES = ['owner' => 'Responsável', 'manager' => 'Gerente', 'attendant' => 'Atendente', 'cashier' => 'Caixa', 'kitchen' => 'Cozinha', 'dispatch' => 'Expedição'];

    /**
     * profile: dados, horários, entrega · menu: cardápio · orders: atender pedidos · kitchen: ver e marcar preparo (sem
     * dados do cliente) · dispatch: entregas · payments: pagamentos e reembolso · mp: ligar a conta · promos · reviews · team · reports
     */
    public const MEMBER_PERMS = [
        'owner' => ['profile', 'menu', 'orders', 'kitchen', 'dispatch', 'couriers', 'payments', 'mp', 'promos', 'reviews', 'team', 'reports'],
        'manager' => ['profile', 'menu', 'orders', 'kitchen', 'dispatch', 'couriers', 'payments', 'promos', 'reviews', 'reports'],
        'attendant' => ['orders', 'kitchen', 'dispatch', 'reviews'],
        'cashier' => ['orders', 'payments'],
        'kitchen' => ['kitchen'],
        'dispatch' => ['kitchen', 'dispatch'],
    ];

    public const STORE_STATUS = ['draft' => 'Rascunho', 'pending' => 'Pendente', 'reviewing' => 'Em análise', 'approved' => 'Aprovada', 'rejected' => 'Precisa de ajuste', 'suspended' => 'Suspensa'];

    public const COURIER_STATUS = ['draft' => 'Rascunho', 'pending' => 'Em análise', 'approved' => 'Aprovado', 'rejected' => 'Precisa de ajuste', 'blocked' => 'Bloqueado'];

    public const PAY_METHODS = ['online' => 'Pago pelo site', 'cash' => 'Dinheiro', 'card' => 'Cartão na maquininha', 'pix' => 'Pix direto à loja'];

    public const PAY_STATUS = ['awaiting' => 'Aguardando', 'pending' => 'Pendente', 'approved' => 'Aprovado', 'on_delivery' => 'Na entrega', 'received' => 'Recebido pela loja', 'refunding' => 'Devolvendo', 'refunded' => 'Devolvido', 'chargeback' => 'Contestado', 'void' => 'Não cobrado'];

    public const PAYMENT_STATUS = ['created' => 'Aguardando', 'pending' => 'Pendente', 'approved' => 'Aprovado', 'rejected' => 'Recusado', 'cancelled' => 'Cancelado', 'refunding' => 'Devolvendo', 'refunded' => 'Devolvido', 'chargeback' => 'Contestado'];

    public const MODES = ['own' => 'Entrega da loja', 'network' => 'Entregadores do Delivery Food', 'external' => 'Outro serviço de entrega'];

    public const VEHICLES = ['bike' => 'Bicicleta', 'moto' => 'Moto', 'car' => 'Carro', 'foot' => 'A pé'];

    public const DOCS = ['identity' => 'Documento com foto', 'selfie' => 'Selfie segurando o documento', 'cnh' => 'CNH', 'crlv' => 'Documento do veículo (CRLV)'];

    public const GROUP_KINDS = ['variation' => 'Variação', 'addon' => 'Adicionais', 'flavor' => 'Sabores', 'combo' => 'Escolha do combo'];

    public const REPORT_REASONS = ['wrong' => 'Informação errada', 'fake' => 'Loja ou avaliação falsa', 'offense' => 'Ofensa ou preconceito', 'image' => 'Foto imprópria', 'health' => 'Problema com o alimento', 'fraud' => 'Golpe ou cobrança indevida', 'other' => 'Outro motivo'];

    public const SUBJECTS = ['late' => 'Pedido atrasado', 'wrong' => 'Veio errado', 'missing' => 'Faltou item', 'quality' => 'Problema com o produto', 'payment' => 'Pagamento', 'refund' => 'Reembolso', 'other' => 'Outro assunto'];

    public const ICONS = ['utensils', 'pizza', 'burger', 'sandwich', 'soup', 'fish', 'pot', 'croissant', 'cake', 'icecream', 'beef', 'cart', 'apple', 'cup', 'store', 'paw', 'pill', 'coffee', 'salad', 'gift'];

    /** Sites de rastreio aceitos quando a loja chama um serviço de entrega por fora. */
    public const TRACKING_HOSTS = ['uber.com', '99app.com', 'lalamove.com', 'borzodelivery.com', 'loggi.com'];

    /** Primeiro nível do endereço do site: nunca vira nome de cidade nem de loja. */
    public const RESERVED = ['loja', 'lojas', 'busca', 'mapa', 'categoria', 'cidade', 'cidades', 'sacola', 'finalizar', 'pedido', 'pedidos', 'conta', 'favoritos', 'cupons', 'painel', 'entregador', 'cadastrar', 'privacidade', 'termos', 'auth', 'api', 'assets', 'avisos'];

    /** @return string[] */
    public static function docsFor(string $vehicle): array
    {
        return in_array($vehicle, ['moto', 'car'], true) ? ['identity', 'selfie', 'cnh', 'crlv'] : ['identity', 'selfie'];
    }

    /** @return string[] papéis que abrem a área administrativa */
    public static function staffRoles(): array
    {
        return array_values(array_unique([RoleSlug::SuperAdmin->value, ...array_merge(...array_values(self::PERMS))]));
    }

    public static function clean(?string $s, int $max): ?string
    {
        return MeCatalog::clean($s, $max);
    }

    public static function phone(?string $v): ?string
    {
        return MeCatalog::phone($v);
    }

    public static function document(?string $v): ?string
    {
        return MeCatalog::document($v);
    }

    public static function hasContact(string $t): bool
    {
        return MeCatalog::hasContact($t);
    }

    public static function key(string $s): string
    {
        return Str::slug($s);
    }

    public static function code(string $prefix, int $n = 8): string
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $s = '';
        for ($i = 0; $i < $n; $i++) {
            $s .= $abc[random_int(0, strlen($abc) - 1)];
        }

        return "{$prefix}-{$s}";
    }

    public static function hash(string $kind, string $value): string
    {
        return hash_hmac('sha256', "delivery:{$kind}:{$value}", (string) config('app.key'));
    }

    /** Código que o entregador passa para a loja vinculá-lo, sem expor e-mail nem telefone. */
    public static function courierCode(int $id): string
    {
        return "E{$id}-".strtoupper(substr(self::hash('courier', (string) $id), 0, 5));
    }

    public static function readCourierCode(string $code): ?int
    {
        $code = strtoupper(trim($code));

        return preg_match('/^E(\d{1,12})-[0-9A-F]{5}$/', $code, $m) && hash_equals(self::courierCode((int) $m[1]), $code) ? (int) $m[1] : null;
    }

    public static function brl(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'R$ '.number_format(abs($cents) / 100, 2, ',', '.');
    }
}
