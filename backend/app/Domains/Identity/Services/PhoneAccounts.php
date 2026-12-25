<?php

namespace App\Domains\Identity\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Contas que têm um telefone no cadastro (ADR-098). O telefone fica criptografado no banco e não dá para buscar por ele,
 * então montamos um índice em memória com HMAC do número: nenhum telefone aberto vai para o cache.
 * O telefone é declarado pela pessoa, não confirmado: serve para a equipe reconhecer o cliente, nunca para liberar acesso.
 */
class PhoneAccounts
{
    private const MINUTES = 10;

    /** [tabela, coluna do usuário, telefone criptografado?] */
    private const SOURCES = [
        ['users', 'id', true],
        ['advertisers', 'user_id', false],
        ['car_advertisers', 'user_id', true],
        ['property_advertisers', 'user_id', true],
    ];

    /** Telefone anotado pela marcenaria na ficha do cliente: só serve para achar pedidos, não identifica a conta. */
    private const WORKSHOP_CUSTOMERS = [['mc_customers', 'user_id', true]];

    /** DDD + 8 últimos dígitos (o WhatsApp às vezes omite o 9 dos celulares brasileiros). */
    public static function key(?string $phone): ?string
    {
        $p = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($p, '55') && strlen($p) >= 12) {
            $p = substr($p, 2);
        }

        return strlen($p) >= 10 ? substr($p, 0, 2).substr($p, -8) : null;
    }

    /** @return list<int> contas com esse telefone no cadastro */
    public function userIds(string $phone): array
    {
        return $this->find('accounts', self::SOURCES, $phone);
    }

    /** @return list<int> contas cuja ficha em alguma marcenaria tem esse telefone (o pedido ainda precisa ser conferido) */
    public function workshopCustomerIds(string $phone): array
    {
        return $this->find('workshop', self::WORKSHOP_CUSTOMERS, $phone);
    }

    private function find(string $name, array $sources, string $phone): array
    {
        $key = self::key($phone);
        if ($key === null) {
            return [];
        }
        $index = Cache::remember('identity:phones:'.$name, now()->addMinutes(self::MINUTES), fn () => $this->build($sources));

        return $index[$this->hash($key)] ?? [];
    }

    private function hash(string $key): string
    {
        return substr(hash_hmac('sha256', $key, (string) config('app.key')), 0, 24);
    }

    /** @return array<string, list<int>> */
    private function build(array $sources): array
    {
        $index = [];
        foreach ($sources as [$table, $userColumn, $encrypted]) {
            foreach (DB::table($table)->whereNotNull('phone')->whereNotNull($userColumn)->select([$userColumn.' as uid', 'phone'])->orderBy($userColumn)->cursor() as $row) {
                try {
                    $key = self::key($encrypted ? Crypt::decryptString($row->phone) : $row->phone);
                } catch (DecryptException) {
                    continue; // valor antigo ou de outra chave: não identifica ninguém
                }
                if ($key !== null) {
                    $h = $this->hash($key);
                    $index[$h] = array_values(array_unique([...($index[$h] ?? []), (int) $row->uid]));
                }
            }
        }

        return $index;
    }
}
