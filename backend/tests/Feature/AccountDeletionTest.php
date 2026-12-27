<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Throwable;

/**
 * LGPD: depois do prazo, nada do que a pessoa escreveu ou informou continua no banco nem no ar, em nenhum site.
 * Todo dado pessoal semeado leva a marca MARK, e o teste varre todas as tabelas (abrindo o que é criptografado).
 */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const MARK = 'ZZPESSOALZZ';

    /** Guarda decidida em docs/PENDENCIAS.md (possível obrigação legal): tabela.coluna => motivo. */
    private const KEPT = ['advertisers.business_name', 'advertisers.document', 'mc_workshops.document', 'mc_workshops.legal_name', 'mc_workshops.trade_name'];

    private int $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->city = Municipality::firstOrFail()->id;
        Storage::fake('local');
        Storage::fake('public');
    }

    /** Insere uma linha completando as colunas obrigatórias que o teste não informou. */
    private function row(string $table, array $data): int
    {
        foreach (Schema::getColumns($table) as $c) {
            $n = $c['name'];
            if (array_key_exists($n, $data) || $c['nullable'] || $c['auto_increment'] || $c['default'] !== null) {
                continue;
            }
            $type = strtolower($c['type_name']);
            $data[$n] = match (true) {
                $n === 'municipality_id' => $this->city,
                in_array($n, ['slug', 'uuid', 'code', 'share_token', 'pair_key'], true) => (string) Str::uuid(),
                str_contains($type, 'json') => '[]',
                str_contains($type, 'bool'), str_contains($type, 'tinyint') => false,
                (bool) preg_match('/int|num|dec|float|double|real/', $type) => 1,
                (bool) preg_match('/date|time/', $type) => now()->addDay()->toDateTimeString(),
                default => '1',
            };
        }
        if (Schema::hasColumn($table, 'id')) {
            return (int) DB::table($table)->insertGetId($data);
        }
        DB::table($table)->insert($data);

        return 0;
    }

    private function seedEverything(User $u, User $other): array
    {
        $m = self::MARK;
        $e = Crypt::encryptString($m);
        $me = ['user_id' => $u->id];

        $this->row('push_subscriptions', $me + ['endpoint' => "https://push.test/{$m}"]);
        $this->row('google_accounts', $me + ['email' => "{$m}@x.test", 'refresh_token' => $e]);
        $this->row('ai_credentials', $me + ['google_email' => $m, 'api_key' => $e]);
        $this->row('news_tips', $me + ['title' => $m, 'body' => $m, 'location' => $m]);

        // Messenger e salas da rádio
        $this->row('messenger_profiles', $me + ['display_name' => $m, 'headline' => $m, 'city' => $m, 'status_text' => $m]);
        $conv = $this->row('messenger_conversations', ['user_a_id' => $u->id, 'user_b_id' => $other->id]);
        $msg = $this->row('messenger_messages', ['messenger_conversation_id' => $conv, 'sender_id' => $u->id, 'body' => Crypt::encryptString('oi')]);
        $this->row('messenger_connections', ['requester_id' => $other->id, 'addressee_id' => $u->id, 'status' => 'accepted']);
        $room = $this->row('radio_chat_rooms', ['name' => 'Sala']);
        $this->row('radio_chat_profiles', $me + ['nickname' => $m]);
        $this->row('radio_chat_messages', $me + ['radio_chat_room_id' => $room, 'body' => $m]);

        // Gambiras, Carangos e Imóveis
        $this->row('gambira_profiles', $me + ['display_name' => $m]);
        $cat = $this->row('gambira_categories', ['name' => 'Cat']);
        $gambira = $this->row('gambira_listings', $me + ['gambira_category_id' => $cat, 'title' => $m, 'description' => $m, 'neighborhood' => $m, 'trade_wishes' => $m, 'status' => 'active']);
        $this->row('gambira_photos', ['gambira_listing_id' => $gambira, 'status' => 'ready', 'widths' => '[]']);
        $chat = $this->row('gambira_chats', ['gambira_listing_id' => $gambira, 'buyer_id' => $other->id, 'seller_id' => $u->id]);
        $this->row('gambira_messages', ['gambira_chat_id' => $chat, 'sender_id' => $u->id, 'body' => $e]);
        $brand = $this->row('car_brands', ['name' => 'Marca']);
        $this->row('car_advertisers', $me + ['display_name' => $m, 'phone' => $e, 'cpf' => $e, 'cpf_hash' => 'h', 'address' => $m]);
        $car = $this->row('car_listings', $me + ['car_brand_id' => $brand, 'title' => $m, 'description' => $m, 'plate' => $e, 'status' => 'published']);
        $this->row('car_leads', ['car_listing_id' => $car, 'user_id' => $other->id, 'name' => 'Interessado', 'message' => 'oi']);
        $this->row('car_events', $me + ['title' => $m, 'organizer' => $m, 'status' => 'published']);
        $this->row('property_advertisers', $me + ['display_name' => $m, 'phone' => $e, 'creci' => $m]);
        $home = $this->row('properties', $me + ['title' => $m, 'description' => $m, 'street' => $m, 'postal_code' => '70000', 'status' => 'published']);
        $this->row('property_photos', ['property_id' => $home, 'status' => 'ready', 'widths' => '[]']);

        // Cultura
        $this->row('culture_members', $me + ['display_name' => $m]);
        $cp = $this->row('culture_profiles', $me + ['name' => $m, 'bio' => $m, 'slug' => $m, 'fee_notes' => $m]);
        $this->row('culture_posts', $me + ['culture_profile_id' => $cp, 'body' => $m]);
        $ocp = $this->row('culture_profiles', ['user_id' => $other->id, 'name' => 'Outro']);
        $op = $this->row('culture_posts', ['user_id' => $other->id, 'culture_profile_id' => $ocp, 'body' => 'post de outra pessoa', 'comments_count' => 1]);
        $this->row('culture_comments', $me + ['culture_post_id' => $op, 'body' => $m]);
        $this->row('culture_bookings', $me + ['culture_profile_id' => $ocp, 'contact_name' => $m, 'contact_phone' => $e, 'contact_email' => $m, 'message' => $m, 'venue' => $m]);
        $this->row('culture_projects', $me + ['title' => $m, 'summary' => $m]);

        // Profissionais
        $pc = $this->row('pro_categories', ['name' => 'Cat']);
        $pro = $this->row('pro_profiles', $me + ['name' => $m, 'slug' => $m, 'bio' => $m, 'whatsapp' => $e, 'socials' => json_encode([$m]), 'document_last' => '1234', 'status' => 'active']);
        Storage::disk('local')->put("pros-private/{$pro}/doc.jpg", 'x');
        $this->row('pro_verification_files', ['pro_profile_id' => $pro, 'purpose' => 'identity', 'path' => "pros-private/{$pro}/doc.jpg", 'mime' => 'image/jpeg']);
        $this->row('pro_credentials', ['pro_profile_id' => $pro, 'title' => $m]);
        $this->row('pro_requests', $me + ['pro_category_id' => $pc, 'title' => $m, 'description' => $m, 'neighborhood' => $m, 'status' => 'open']);
        $opro = $this->row('pro_profiles', ['user_id' => $other->id, 'name' => 'Outro profissional', 'status' => 'active']);
        $order = $this->row('pro_orders', ['pro_profile_id' => $opro, 'client_id' => $u->id, 'title' => 'Serviço', 'address' => $e, 'details' => $m, 'status' => 'accepted']);

        // Eventos
        $this->row('ev_partners', $me + ['name' => $m, 'slug' => $m, 'bio' => $m, 'instagram' => $m, 'status' => 'approved']);
        $cov = $this->row('ev_coverages', ['title' => 'Festa', 'comments_count' => 1]);
        $this->row('ev_comments', $me + ['ev_coverage_id' => $cov, 'body' => $m]);

        // Motorista e passageiro
        $driver = $this->row('ride_drivers', $me + ['display_name' => $m, 'phone' => $e, 'pix_key' => $e, 'pix_name' => $m, 'mp_access_token' => $e, 'status' => 'approved', 'is_online' => true]);
        $this->row('ride_vehicles', ['ride_driver_id' => $driver, 'plate' => 'ZZPLACA']);
        Storage::disk('local')->put('rides/cnh.jpg', 'x');
        $this->row('ride_driver_docs', ['ride_driver_id' => $driver, 'kind' => 'cnh', 'path' => 'rides/cnh.jpg', 'mime' => 'image/jpeg']);
        $ride = $this->row('rides', ['code' => 'R1', 'passenger_id' => $u->id, 'status' => 'completed', 'origin_address' => $m, 'dest_address' => $m, 'notes' => $m, 'origin_lat' => -15.812345, 'origin_lng' => -48.112345, 'start_pin' => '1234']);
        $this->row('ride_messages', $me + ['ride_id' => $ride, 'body' => $m]);

        // Barbeiros
        $shop = $this->row('bb_shops', ['owner_user_id' => $u->id, 'name' => 'Barbearia', 'status' => 'published', 'whatsapp' => $m, 'address' => $m]);
        $this->row('bb_payment_accounts', ['shop_id' => $shop, 'access_token' => $e, 'refresh_token' => $e, 'mp_user_id' => $m]);
        $member = $this->row('bb_members', $me + ['shop_id' => $shop, 'role' => 'owner', 'display_name' => $m, 'bio' => $m]);
        $this->row('bb_appointments', ['code' => 'A1', 'shop_id' => $shop, 'member_id' => $member, 'customer_user_id' => $u->id, 'customer_name' => $e, 'customer_phone' => $e, 'notes' => $m, 'status' => 'confirmed', 'source' => 'site']);
        $this->row('bb_posts', $me + ['path' => 'barbeiros/x', 'widths' => '[480]', 'caption' => $m]);

        // Marceneiros, Botecos, anúncios
        $ws = $this->row('mc_workshops', ['owner_user_id' => $u->id, 'trade_name' => $m, 'legal_name' => $m, 'document' => $e, 'phone' => $e, 'public_email' => $m, 'address' => $e, 'status' => 'active', 'kind' => 'company']);
        $this->row('mc_payment_accounts', ['workshop_id' => $ws, 'access_token' => $e, 'refresh_token' => $e, 'mp_user_id' => $m]);
        $this->row('mc_notification_prefs', $me + ['whatsapp_phone' => $e]);
        $bcat = (int) (DB::table('bt_categories')->value('id') ?? $this->row('bt_categories', ['name' => 'Bar']));
        $this->row('bt_places', ['owner_user_id' => $u->id, 'category_id' => $bcat, 'name' => 'Boteco', 'legal_name' => $e, 'responsible_name' => $e, 'email' => $e, 'phone' => $m, 'whatsapp' => $m, 'status' => 'published']);
        $adv = $this->row('advertisers', $me + ['business_name' => $m, 'document' => $m, 'category' => 'x', 'phone' => $m, 'email' => $m, 'address' => $m]);

        return compact('conv', 'msg', 'gambira', 'home', 'car', 'op', 'pro', 'order', 'cov', 'driver', 'ride', 'shop', 'ws', 'adv', 'ocp', 'opro');
    }

    /** @return list<string> tabela.coluna onde a marca ainda aparece */
    private function leaks(): array
    {
        $out = [];
        foreach (Schema::getTables(DB::connection()->getDriverName() === 'pgsql' ? 'public' : null) as $t) {
            foreach (DB::table($t['name'])->get() as $r) {
                foreach ((array) $r as $col => $v) {
                    if (! is_string($v)) {
                        continue;
                    }
                    if (str_starts_with($v, 'eyJ')) {
                        try {
                            $v = Crypt::decryptString($v);
                        } catch (Throwable) {
                            // não é texto criptografado pelo sistema
                        }
                    }
                    if (str_contains($v, self::MARK) || str_contains($v, 'ZZPLACA')) {
                        $out["{$t['name']}.{$col}"] = true;
                    }
                }
            }
        }

        return array_keys($out);
    }

    public function test_deletion_clears_personal_data_in_every_site(): void
    {
        $u = User::factory()->withRole('passenger')->create(['name' => self::MARK, 'email' => 'pessoa@x.test', 'phone' => self::MARK]);
        $other = User::factory()->withRole('passenger')->create(['name' => 'Outra Pessoa']);
        $x = $this->seedEverything($u, $other);
        $this->assertGreaterThan(60, count($this->leaks()), 'A semente precisa cobrir as áreas.');

        // Antes do prazo nada muda
        $u->forceFill(['deletion_requested_at' => now()->subDays(3)])->save();
        $this->artisan('onibus:process-deletions')->assertSuccessful();
        $this->assertSame('published', DB::table('properties')->where('id', $x['home'])->value('status'));

        $u->forceFill(['deletion_requested_at' => now()->subDays(20)])->save();
        $this->artisan('onibus:process-deletions')->assertSuccessful();

        $this->assertSame([], array_values(array_diff($this->leaks(), self::KEPT)));

        // Fora do ar
        $this->assertDatabaseMissing('properties', ['id' => $x['home']]);
        $this->assertDatabaseMissing('car_listings', ['id' => $x['car']]);
        $this->assertDatabaseHas('gambira_listings', ['id' => $x['gambira'], 'status' => 'removed']);
        $this->assertDatabaseHas('pro_profiles', ['id' => $x['pro'], 'status' => 'suspended']);
        $this->assertDatabaseHas('bb_shops', ['id' => $x['shop'], 'status' => 'suspended']);
        $this->assertDatabaseHas('mc_workshops', ['id' => $x['ws'], 'status' => 'suspended']);
        $this->assertDatabaseHas('ride_drivers', ['id' => $x['driver'], 'status' => 'suspended', 'is_online' => false]);
        Storage::disk('local')->assertMissing("pros-private/{$x['pro']}/doc.jpg");
        Storage::disk('local')->assertMissing('rides/cnh.jpg');

        // Mensagem segue o caminho normal: some agora, o texto é eliminado em 30 dias
        $this->assertNotNull(DB::table('messenger_messages')->where('id', $x['msg'])->value('deleted_at'));
        $this->assertDatabaseCount('messenger_connections', 0);

        // O que é de outra pessoa continua
        $this->assertDatabaseHas('culture_posts', ['id' => $x['op'], 'body' => 'post de outra pessoa', 'comments_count' => 0]);
        $this->assertDatabaseHas('culture_profiles', ['id' => $x['ocp']]);
        $this->assertDatabaseHas('pro_profiles', ['id' => $x['opro'], 'status' => 'active']);
        $this->assertDatabaseHas('pro_orders', ['id' => $x['order'], 'status' => 'cancelled']);
        $this->assertDatabaseHas('rides', ['id' => $x['ride'], 'status' => 'completed']);
        $this->assertEqualsWithDelta(-15.81, (float) DB::table('rides')->where('id', $x['ride'])->value('origin_lat'), 0.0001);
        $this->assertSame('Outra Pessoa', $other->refresh()->name);
    }

    public function test_again_option_cleans_accounts_removed_by_an_older_version(): void
    {
        $u = User::factory()->withRole('passenger')->create();
        $x = $this->seedEverything($u, User::factory()->withRole('passenger')->create());
        $u->forceFill(['deletion_requested_at' => now()->subDays(40), 'name' => 'Usuário removido'])->save();
        $u->delete();

        $this->artisan('onibus:process-deletions')->assertSuccessful();
        $this->assertDatabaseHas('properties', ['id' => $x['home'], 'status' => 'published']);

        $this->artisan('onibus:process-deletions', ['--again' => true])->assertSuccessful();
        $this->artisan('onibus:process-deletions', ['--again' => true])->assertSuccessful();
        $this->assertSame([], array_values(array_diff($this->leaks(), self::KEPT)));
    }

    public function test_workshop_with_another_active_owner_keeps_running(): void
    {
        $u = User::factory()->withRole('passenger')->create(['deletion_requested_at' => now()->subDays(20)]);
        $partner = User::factory()->withRole('passenger')->create();
        $ws = $this->row('mc_workshops', ['owner_user_id' => $u->id, 'trade_name' => 'Marcenaria', 'status' => 'active', 'kind' => 'company']);
        foreach ([$u, $partner] as $p) {
            $this->row('mc_workshop_members', ['workshop_id' => $ws, 'user_id' => $p->id, 'role' => 'owner', 'status' => 'active']);
        }
        $this->artisan('onibus:process-deletions')->assertSuccessful();

        $this->assertDatabaseHas('mc_workshops', ['id' => $ws, 'status' => 'active']);
        $this->assertDatabaseHas('mc_workshop_members', ['user_id' => $u->id, 'status' => 'removed']);
        $this->assertDatabaseHas('mc_workshop_members', ['user_id' => $partner->id, 'status' => 'active']);
    }
}
