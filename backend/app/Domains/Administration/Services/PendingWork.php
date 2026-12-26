<?php

namespace App\Domains\Administration\Services;

use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Advertising\Models\AdvertisingCampaign;
use App\Domains\Barbearia\Models\Report as BarberReport;
use App\Domains\Botecos\Models\Entry as BotecoEntry;
use App\Domains\Botecos\Models\Place as BotecoPlace;
use App\Domains\Botecos\Services\BtAccess;
use App\Domains\Carangos\Models\CarAdvertiser;
use App\Domains\Carangos\Models\CarEvent;
use App\Domains\Carangos\Models\CarEventReport;
use App\Domains\Carangos\Models\CarListing;
use App\Domains\Carangos\Models\CarReport;
use App\Domains\Communication\Models\MessageReport;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Enums\MemberStatus;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Culture\Models\CultureAdvisory;
use App\Domains\Culture\Models\CultureReport;
use App\Domains\Delivery\Models\Courier as DeliveryCourier;
use App\Domains\Delivery\Models\Payment as DeliveryPayment;
use App\Domains\Delivery\Models\Report as DeliveryReport;
use App\Domains\Delivery\Models\Store as DeliveryStore;
use App\Domains\Delivery\Services\DlAccess;
use App\Domains\Events\Models\EvCoverage;
use App\Domains\Events\Models\EvEvent;
use App\Domains\Events\Models\EvPartner;
use App\Domains\Events\Models\EvRemoval;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Gambiras\Models\GambiraReport;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Supplier;
use App\Domains\Marcenaria\Models\SupportTicket;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Mecanica\Models\Report as MechanicReport;
use App\Domains\Mecanica\Models\Workshop as MechanicWorkshop;
use App\Domains\Mecanica\Services\MeAccess;
use App\Domains\Messenger\Models\MessengerReport;
use App\Domains\News\Models\NewsArticle;
use App\Domains\News\Models\NewsTip;
use App\Domains\News\Services\NewsWorkflow;
use App\Domains\Occurrence\Models\Occurrence;
use App\Domains\Pros\Models\ProLicense;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProReport;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyReport;
use App\Domains\Rides\Models\RideDriver;
use App\Domains\Rides\Models\RideDriverDoc;
use App\Domains\Rides\Models\RideVehicle;
use App\Domains\Transit\Models\TransitLine;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvReport;
use App\Domains\Tv\Services\TvAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filas de todos os setores para o painel único (ADR-091): só contagens, e só das filas que a pessoa pode abrir.
 * A regra de cada fila repete a do controller que a mostra; o rótulo e o link ficam em
 * frontend/src/modules/admin/catalog.ts (PENDING), com as mesmas chaves.
 */
final class PendingWork
{
    /** @return array<string, int> */
    public function for(User $u): array
    {
        $mod = $u->hasRole(RoleSlug::Moderator, RoleSlug::SuperAdmin);
        $market = $mod || $u->hasRole(RoleSlug::CommercialManager);
        $out = [];

        // Ônibus: administração vê tudo; gestores só a própria empresa (regra 7)
        $all = $u->hasPermission('companies.manage');
        $companies = $all ? [] : $u->approvedCompanyIds(MemberPosition::managers());
        if ($all || $companies !== []) {
            $own = fn (Builder $q) => $q->when(! $all, fn ($w) => $w->whereIn('company_id', $companies));
            $out['members'] = $own(CompanyMember::where('status', MemberStatus::Pending->value))->count();
            $out['vehicles'] = $own(Vehicle::where('status', Vehicle::STATUS_PENDING))->count();
        }
        if ($u->hasPermission('lines.manage')) {
            $out['lines'] = TransitLine::where('validation_status', 'pending')->count();
        }
        if ($u->hasPermission('occurrences.moderate')) {
            $out['occurrences'] = Occurrence::active()->where('status', '!=', Occurrence::STATUS_OFFICIAL)->count();
            $out['network_reports'] = MessageReport::where('status', 'open')->count();
        }

        // Moderação
        if ($mod) {
            $out['messenger_reports'] = MessengerReport::where('status', 'open')->count();
            $out['culture_reports'] = CultureReport::where('status', 'open')->count();
            $out['pros_verifications'] = ProProfile::where('document_status', 'pending')->count() + ProLicense::where('status', 'pending')->count();
            $out['pros_reports'] = ProReport::where('status', 'open')->count();
            $out['barber_reports'] = BarberReport::where('status', 'open')->count();
        }
        if ($market) {
            $out['property_listings'] = Property::where('status', 'pending')->count();
            $out['property_reports'] = PropertyReport::where('status', 'open')->count();
            $out['gambira_listings'] = GambiraListing::where('status', 'review')->count();
            $out['gambira_reports'] = GambiraReport::where('status', 'open')->count();
            $out['car_listings'] = CarListing::where('status', 'review')->count();
            $out['car_dealers'] = CarAdvertiser::where('kind', 'dealer')->whereNull('cnpj_verified_at')->count();
            $out['car_events'] = CarEvent::where('status', 'pending')->count();
            $out['car_reports'] = CarReport::where('status', 'open')->count() + CarEventReport::where('status', 'open')->count();
        }
        if ($u->hasRole(RoleSlug::SuperAdmin, RoleSlug::Moderator, RoleSlug::RegionalAdmin)) {
            $out['ride_drivers'] = RideDriver::where('status', 'pending')->count();
            $out['ride_docs'] = RideDriverDoc::where('status', 'pending')->count() + RideVehicle::where('status', 'pending')->where('active', true)->count();
        }
        if ($u->hasRole(RoleSlug::SuperAdmin, RoleSlug::NewsEditor, RoleSlug::Moderator)) {
            $out['event_removals'] = EvRemoval::where('status', 'pending')->count();
            $out['event_reviews'] = EvCoverage::where('status', 'pending')->count() + EvEvent::where('status', 'pending')->count() + EvPartner::where('status', 'pending')->count();
        }

        if (BtAccess::staff($u, 'places')) {
            $out['boteco_places'] = BotecoPlace::where('status', 'pending')->when(($cities = BtAccess::scope($u, 'places')) !== null, fn ($q) => $q->whereIn('municipality_id', $cities))->count();
        }
        if (BtAccess::staff($u, 'contest')) {
            $out['boteco_entries'] = BotecoEntry::where('status', 'pending')->count();
        }

        if (MeAccess::staff($u, 'workshops')) {
            $out['mechanic_workshops'] = MechanicWorkshop::whereIn('status', ['pending', 'reviewing'])->count();
        }
        if (MeAccess::staff($u, 'moderation')) {
            $out['mechanic_reports'] = MechanicReport::where('status', 'open')->count();
        }

        if (DlAccess::staff($u, 'stores')) {
            $out['delivery_stores'] = DeliveryStore::whereIn('status', ['pending', 'reviewing'])->count();
        }
        if (DlAccess::staff($u, 'couriers')) {
            $out['delivery_couriers'] = DeliveryCourier::where('status', 'pending')->count();
        }
        if (DlAccess::staff($u, 'moderation')) {
            $out['delivery_reports'] = DeliveryReport::where('status', 'open')->count();
        }
        if (DlAccess::staff($u, 'payments')) {
            $out['delivery_payments'] = DeliveryPayment::whereNotNull('last_error')->whereIn('status', ['approved', 'refunding'])->count();
        }

        if (TvAccess::canApprove($u)) {
            $out['tv_review'] = TvProgram::where('status', 'review')->count() + TvEpisode::where('status', 'review')->whereHas('program', fn ($q) => $q->where('status', 'published'))->count();
        }
        if (TvAccess::can($u, 'reports')) {
            $out['tv_reports'] = TvReport::where('status', 'open')->count();
        }

        // Redação, cultura, comercial e marcenaria
        if (NewsWorkflow::canPublish($u)) {
            $out['news_review'] = NewsArticle::where('status', 'review')->count();
        }
        if (NewsWorkflow::isNewsroom($u)) {
            $out['news_tips'] = NewsTip::where('status', 'new')->count();
        }
        if ($u->hasRole(RoleSlug::CultureAdvisor, RoleSlug::SuperAdmin)) {
            $out['culture_advisories'] = CultureAdvisory::where('status', 'requested')->count();
        }
        if ($u->hasPermission('commercial.manage')) {
            $out['advertisers'] = Advertiser::where('status', 'pending')->count();
            $out['campaigns'] = AdvertisingCampaign::where('status', 'pending_review')->count();
        }
        if ($u->hasRole(RoleSlug::SuperAdmin, RoleSlug::WoodworkAdmin)) {
            $out['workshops'] = Workshop::where('status', 'pending')->count();
            $out['wood_suppliers'] = Supplier::where('status', 'pending')->count();
            $out['wood_support'] = SupportTicket::whereIn('status', ['open', 'waiting'])->count();
        }

        return $out;
    }
}
