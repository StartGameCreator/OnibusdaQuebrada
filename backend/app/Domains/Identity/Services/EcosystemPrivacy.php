<?php

namespace App\Domains\Identity\Services;

use App\Domains\Barbearia\Models\Post;
use App\Domains\Barbearia\Services\BbMedia;
use App\Domains\Carangos\Models\CarEventPhoto;
use App\Domains\Carangos\Models\CarPhoto;
use App\Domains\Carangos\Services\CarEventPhotoService;
use App\Domains\Carangos\Services\CarPhotoService;
use App\Domains\Culture\Services\CultureMediaService;
use App\Domains\Events\Services\EvMediaService;
use App\Domains\Gambiras\Models\GambiraPhoto;
use App\Domains\Gambiras\Services\GambiraPhotoService;
use App\Domains\Identity\Models\User;
use App\Domains\Pros\Models\ProVerificationFile;
use App\Domains\Pros\Services\ProMediaService;
use App\Domains\Pros\Services\ProProfileService;
use App\Domains\RealEstate\Models\PropertyPhoto;
use App\Domains\RealEstate\Services\PhotoService;
use App\Domains\Rides\Models\RideDriverDoc;
use App\Domains\Rides\Services\DriverService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * LGPD: o que sai dos sites do ecossistema quando a conta é excluída (chamado por onibus:process-deletions).
 * Mecânicos, Delivery e TV têm a própria classe.
 *
 * Três regras: (1) o que a pessoa publicou sai do ar; (2) contato, documento, endereço, arquivo e chave de acesso
 * são apagados; (3) o registro que também é de outra pessoa (corrida, venda, avaliação, conversa) fica, sem
 * identificar quem saiu. Curtidas e seguidores guardam só o número da conta, que não aponta mais para ninguém.
 *
 * Ficam por possível obrigação legal, até a decisão do encarregado de dados (docs/PENDENCIAS.md): documento e
 * razão social do anunciante e da marcenaria com cobrança ou nota, o cadastro que a marcenaria mantém dos próprios
 * clientes e a trilha de auditoria. Pode rodar de novo na mesma conta sem efeito extra.
 */
class EcosystemPrivacy
{
    private const NAME = 'Usuário removido';

    private const TEXT = '[removido]';

    public function forget(User $u): void
    {
        $id = (int) $u->id;
        $this->account($id);
        $this->messages($id);
        $this->gambiras($id);
        $this->carangos($id);
        $this->realEstate($id);
        $this->culture($id);
        $this->pros($id);
        $this->events($id);
        $this->rides($id);
        $this->barbershop($id);
        $this->woodwork($id);
        $this->botecos($id);
        $this->advertising($id);
    }

    /** Chaves de acesso a serviços de fora, aparelhos e o que é só da pessoa. */
    private function account(int $id): void
    {
        foreach (['push_subscriptions', 'google_accounts', 'ai_credentials', 'course_progress', 'news_tips', 'occurrence_votes'] as $t) {
            $this->drop($t, 'user_id', $id);
        }
        DB::table('occurrences')->where('reported_by', $id)->update(['reported_by' => null]);
    }

    private function messages(int $id): void
    {
        // Mesmo caminho de apagar uma mensagem: some da conversa agora e o texto é eliminado em 30 dias (denúncias)
        DB::table('messenger_messages')->where('sender_id', $id)->whereNull('deleted_at')->update(['deleted_at' => now()]);
        DB::table('messenger_connections')->where('requester_id', $id)->orWhere('addressee_id', $id)->delete();
        DB::table('messenger_profiles')->where('user_id', $id)->update(['display_name' => self::NAME, 'headline' => null, 'city' => null, 'status_text' => null,
            'show_photo' => false, 'discoverable' => false, 'show_online' => false, 'show_app' => false, 'show_listening' => false]);

        DB::table('radio_chat_messages')->where('user_id', $id)->update(['body' => self::TEXT, 'is_hidden' => true]);
        DB::table('radio_chat_profiles')->where('user_id', $id)->update(['nickname' => "removido-{$id}"]);
    }

    private function gambiras(int $id): void
    {
        $listings = DB::table('gambira_listings')->where('user_id', $id)->pluck('id');
        GambiraPhoto::whereIn('gambira_listing_id', $listings)->get()->each(fn ($p) => app(GambiraPhotoService::class)->delete($p));
        // O anúncio fica como casca porque as conversas dos interessados apontam para ele
        DB::table('gambira_listings')->where('user_id', $id)->update(['status' => 'removed', 'removed_reason' => 'conta excluída', 'title' => 'Anúncio removido', 'description' => self::TEXT,
            'trade_wishes' => null, 'neighborhood' => null, 'lat' => null, 'lng' => null, 'featured_until' => null]);
        DB::table('gambira_messages')->where('sender_id', $id)->update(['body' => null]);
        DB::table('gambira_reviews')->where('from_user_id', $id)->update(['comment' => null]);
        DB::table('gambira_profiles')->where('user_id', $id)->update(['display_name' => self::NAME]);
        $this->drop('gambira_favorites', 'user_id', $id);
    }

    private function carangos(int $id): void
    {
        CarPhoto::whereIn('car_listing_id', DB::table('car_listings')->where('user_id', $id)->select('id'))->get()->each(fn ($p) => app(CarPhotoService::class)->delete($p));
        CarEventPhoto::whereIn('car_event_id', DB::table('car_events')->where('user_id', $id)->select('id'))->get()->each(fn ($p) => app(CarEventPhotoService::class)->delete($p));
        // Contatos recebidos, favoritos e denúncias do anúncio saem junto (chave estrangeira)
        foreach (['car_listings', 'car_events', 'car_advertisers', 'car_leads', 'car_favorites'] as $t) {
            $this->drop($t, 'user_id', $id);
        }
    }

    private function realEstate(int $id): void
    {
        PropertyPhoto::whereIn('property_id', DB::table('properties')->where('user_id', $id)->select('id'))->get()->each(fn ($p) => app(PhotoService::class)->delete($p));
        foreach (['properties', 'property_advertisers', 'property_leads', 'property_favorites'] as $t) {
            $this->drop($t, 'user_id', $id);
        }
    }

    private function culture(int $id): void
    {
        $media = app(CultureMediaService::class);
        $profiles = DB::table('culture_profiles')->where('user_id', $id)->pluck('id');
        $posts = DB::table('culture_posts')->where('user_id', $id)->orWhereIn('culture_profile_id', $profiles)->pluck('id');
        $posts->each(fn ($p) => $media->deleteAllOf('post', (int) $p));
        $profiles->each(fn ($p) => $media->deleteAllOf('profile', (int) $p));

        $commented = DB::table('culture_comments')->where('user_id', $id)->distinct()->pluck('culture_post_id');
        foreach (['culture_comments', 'culture_posts', 'culture_projects', 'culture_profiles'] as $t) {
            $this->drop($t, 'user_id', $id);   // agenda, currículo, links e pedidos de show do perfil saem junto
        }
        foreach ($commented as $post) {
            DB::table('culture_posts')->where('id', $post)->update(['comments_count' => DB::table('culture_comments')->where('culture_post_id', $post)->where('status', 'visible')->count()]);
        }
        DB::table('culture_bookings')->where('user_id', $id)->update(['contact_name' => self::NAME, 'contact_phone' => null, 'contact_email' => null, 'message' => self::TEXT, 'venue' => null]);
        DB::table('culture_members')->where('user_id', $id)->update(['display_name' => self::NAME, 'municipality_id' => null]);
    }

    private function pros(int $id): void
    {
        $media = app(ProMediaService::class);
        foreach (DB::table('pro_profiles')->where('user_id', $id)->pluck('id') as $p) {
            $media->deleteAllOf('profile', (int) $p);
            ProVerificationFile::where('pro_profile_id', $p)->get()->each(fn ($f) => app(ProProfileService::class)->dropFile($f));
            foreach (['pro_credentials', 'pro_experiences', 'pro_licenses', 'pro_services', 'pro_availability', 'pro_availability_sessions'] as $t) {
                $this->drop($t, 'pro_profile_id', (int) $p);
            }
            DB::table('pro_orders')->where('pro_profile_id', $p)->whereIn('status', ['requested', 'accepted'])->update(['status' => 'cancelled', 'cancelled_by' => $id, 'cancel_reason' => 'conta excluída']);
            // O perfil fica fora do ar, sem dado pessoal, porque o histórico de serviços dos clientes aponta para ele
            DB::table('pro_profiles')->where('id', $p)->update(['status' => 'suspended', 'suspended_reason' => 'conta excluída', 'name' => self::NAME, 'slug' => "removido-{$p}", 'headline' => null, 'bio' => null,
                'whatsapp' => null, 'show_whatsapp' => false, 'socials' => null, 'document_type' => null, 'document_hash' => null, 'document_last' => null, 'document_note' => null,
                'neighborhood' => null, 'lat' => null, 'lng' => null, 'live_lat' => null, 'live_lng' => null, 'live_accuracy_m' => null, 'live_at' => null, 'is_available' => false,
                'avatar_media_id' => null, 'cover_media_id' => null]);
        }
        foreach (DB::table('pro_requests')->where('user_id', $id)->pluck('id') as $r) {
            $media->deleteAllOf('request', (int) $r);
        }
        DB::table('pro_requests')->where('user_id', $id)->where('status', 'open')->update(['status' => 'cancelled', 'closed_at' => now()]);
        DB::table('pro_requests')->where('user_id', $id)->update(['title' => 'Pedido removido', 'description' => self::TEXT, 'answers' => null, 'neighborhood' => null, 'lat' => null, 'lng' => null]);
        DB::table('pro_orders')->where('client_id', $id)->whereIn('status', ['requested', 'accepted'])->update(['status' => 'cancelled', 'cancelled_by' => $id, 'cancel_reason' => 'conta excluída']);
        DB::table('pro_orders')->where('client_id', $id)->update(['address' => null, 'details' => null]);
        DB::table('pro_messages')->where('sender_id', $id)->update(['body' => self::TEXT]);
        DB::table('pro_reviews')->where('client_id', $id)->update(['comment' => null]);
        $this->drop('pro_favorites', 'user_id', $id);
    }

    private function events(int $id): void
    {
        foreach (DB::table('ev_partners')->where('user_id', $id)->pluck('id') as $p) {
            app(EvMediaService::class)->deleteAllOf('partner', (int) $p);
            DB::table('ev_partners')->where('id', $p)->update(['status' => 'suspended', 'name' => self::NAME, 'slug' => "removido-{$p}", 'bio' => null, 'instagram' => null, 'avatar_media_id' => null]);
        }
        // "Me achei!": o que liga o rosto da foto à pessoa
        $tagged = DB::table('ev_photo_tags')->where('user_id', $id)->pluck('ev_media_id');
        $this->drop('ev_photo_tags', 'user_id', $id);
        $commented = DB::table('ev_comments')->where('user_id', $id)->distinct()->pluck('ev_coverage_id');
        $this->drop('ev_comments', 'user_id', $id);
        foreach ($tagged as $m) {
            DB::table('ev_media')->where('id', $m)->update(['tags_count' => DB::table('ev_photo_tags')->where('ev_media_id', $m)->count()]);
        }
        foreach ($commented as $c) {
            DB::table('ev_coverages')->where('id', $c)->update(['comments_count' => DB::table('ev_comments')->where('ev_coverage_id', $c)->where('status', 'visible')->count()]);
        }
        // Pedido de remoção ainda aberto mantém o contato até a equipe decidir
        DB::table('ev_removals')->where('user_id', $id)->where('status', '!=', 'pending')->update(['name' => self::NAME, 'contact' => Crypt::encryptString(''), 'message' => null, 'ip_hash' => null]);
    }

    private function rides(int $id): void
    {
        // Passageiro: a corrida continua no histórico do motorista, sem endereço e com o ponto arredondado (~1 km)
        DB::table('rides')->where('passenger_id', $id)->update(['origin_address' => 'Endereço removido', 'dest_address' => 'Endereço removido', 'polyline' => null, 'notes' => null, 'delivery' => null,
            'origin_lat' => DB::raw('round(origin_lat, 2)'), 'origin_lng' => DB::raw('round(origin_lng, 2)'), 'dest_lat' => DB::raw('round(dest_lat, 2)'), 'dest_lng' => DB::raw('round(dest_lng, 2)')]);
        DB::table('ride_messages')->where('user_id', $id)->update(['body' => self::TEXT]);

        foreach (DB::table('ride_drivers')->where('user_id', $id)->pluck('id') as $d) {
            RideDriverDoc::where('ride_driver_id', $d)->get()->each(fn ($doc) => app(DriverService::class)->dropDoc($doc));   // CNH, antecedentes, selfie
            DB::table('ride_vehicles')->where('ride_driver_id', $d)->update(['plate' => 'REMOVIDA', 'active' => false]);
            DB::table('ride_drivers')->where('id', $d)->update(['status' => 'suspended', 'display_name' => self::NAME, 'phone' => Crypt::encryptString(''), 'pix_key' => null, 'pix_key_type' => null, 'pix_name' => null,
                'mp_status' => 'revoked', 'mp_user_id' => null, 'mp_access_token' => null, 'mp_refresh_token' => null, 'mp_public_key' => null, 'is_online' => false,
                'live_lat' => null, 'live_lng' => null, 'live_heading' => null, 'live_accuracy_m' => null, 'live_at' => null]);
        }
    }

    private function barbershop(int $id): void
    {
        Post::where('user_id', $id)->get()->each(function (Post $p) {
            BbMedia::delete($p->path, $p->widths);
            $p->delete();
        });
        $commented = DB::table('bb_post_comments')->where('user_id', $id)->distinct()->pluck('post_id');
        foreach (['bb_post_comments', 'bb_notices', 'bb_follows'] as $t) {
            $this->drop($t, 'user_id', $id);
        }
        foreach ($commented as $p) {
            DB::table('bb_posts')->where('id', $p)->update(['comments_count' => DB::table('bb_post_comments')->where('post_id', $p)->where('hidden', false)->count()]);
        }
        DB::table('bb_reviews')->where('user_id', $id)->update(['comment' => null]);
        // Horário futuro sem sinal pago é liberado; com sinal, a barbearia resolve a devolução
        DB::table('bb_appointments')->where('customer_user_id', $id)->whereIn('status', ['pending_payment', 'confirmed'])->where('paid_cents', 0)->where('starts_at', '>', now())
            ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => 'conta excluída']);
        DB::table('bb_appointments')->where('customer_user_id', $id)->update(['customer_name' => null, 'customer_phone' => null, 'notes' => null]);
        DB::table('bb_sales')->where('customer_user_id', $id)->update(['customer_name' => null]);
        DB::table('bb_queue_entries')->where('customer_user_id', $id)->update(['customer_name' => Crypt::encryptString('Cliente')]);

        foreach (DB::table('bb_members')->where('user_id', $id)->get(['id', 'photo_path']) as $m) {
            BbMedia::delete($m->photo_path);
            DB::table('bb_members')->where('id', $m->id)->update(['status' => 'removed', 'display_name' => 'Profissional removido', 'bio' => null, 'photo_path' => null, 'takes_bookings' => false, 'invited_email' => null]);
        }
        $shops = DB::table('bb_shops')->where('owner_user_id', $id)->pluck('id');
        $this->revokeAccounts('bb_payment_accounts', 'shop_id', $shops->all());
        DB::table('bb_shops')->whereIn('id', $shops)->update(['status' => 'suspended', 'suspended_reason' => 'conta excluída', 'whatsapp' => null, 'instagram' => null, 'address' => null, 'lat' => null, 'lng' => null, 'queue_open' => false]);
    }

    private function woodwork(int $id): void
    {
        foreach (['mc_notifications', 'mc_notification_prefs', 'mc_whatsapp_outbox', 'mc_user_tours', 'mc_professional_profiles'] as $t) {
            $this->drop($t, 'user_id', $id);
        }
        DB::table('mc_reviews')->where('customer_user_id', $id)->update(['comment' => null]);
        DB::table('mc_workshop_members')->where('user_id', $id)->update(['status' => 'removed', 'invited_email' => null]);
        DB::table('mc_suppliers')->where('owner_user_id', $id)->update(['status' => 'suspended', 'document' => null, 'document_masked' => null, 'contact_phone' => null, 'contact_email' => null, 'website' => null, 'about' => null]);

        foreach (DB::table('mc_workshops')->where('owner_user_id', $id)->pluck('id') as $w) {
            // Empresa com outro dono ativo continua: os dados são dela, não só de quem saiu
            if (DB::table('mc_workshop_members')->where('workshop_id', $w)->where('role', 'owner')->where('status', 'active')->where('user_id', '!=', $id)->exists()) {
                continue;
            }
            $this->revokeAccounts('mc_payment_accounts', 'workshop_id', [$w]);
            DB::table('mc_workshops')->where('id', $w)->update(['status' => 'suspended', 'accepting_orders' => false, 'phone' => null, 'whatsapp' => null, 'public_email' => null, 'website' => null, 'instagram' => null,
                'address' => null, 'lat' => null, 'lng' => null, 'about' => null]);
        }
    }

    private function botecos(int $id): void
    {
        DB::table('bt_places')->where('owner_user_id', $id)->update(['status' => 'suspended', 'review_note' => 'conta excluída', 'legal_name' => null, 'responsible_name' => null, 'email' => null, 'phone' => null, 'whatsapp' => null,
            'instagram' => null, 'facebook' => null, 'featured_until' => null]);
        // A ficha enviada não muda (a assinatura usa o número do jurado, não o nome)
        DB::table('bt_jurors')->where('user_id', $id)->update(['name' => 'Jurado removido', 'invited_email' => "removido+{$id}@anonimo.invalid"]);
    }

    private function advertising(int $id): void
    {
        $ids = DB::table('advertisers')->where('user_id', $id)->pluck('id');
        DB::table('advertising_campaigns')->whereIn('advertiser_id', $ids)->whereIn('status', ['active', 'scheduled', 'paused', 'pending_review', 'pending_payment', 'draft'])->update(['status' => 'ended']);
        DB::table('advertisers')->whereIn('id', $ids)->update(['status' => 'suspended', 'phone' => null, 'email' => null, 'address' => null]);
    }

    private function revokeAccounts(string $table, string $column, array $ids): void
    {
        DB::table($table)->whereIn($column, $ids)->update(['status' => 'revoked', 'mp_user_id' => null, 'access_token' => null, 'refresh_token' => null, 'public_key' => null]);
    }

    private function drop(string $table, string $column, int $id): void
    {
        DB::table($table)->where($column, $id)->delete();
    }
}
