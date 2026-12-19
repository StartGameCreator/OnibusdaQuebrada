<?php

namespace App\Domains\Administration\Services;

use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Advertising\Models\AdvertisingCampaign;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Company\Enums\MemberStatus;
use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Occurrence\Models\Occurrence;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Support\Facades\DB;

/** Indicadores da Fase 1. Itens de fases futuras retornam null (não zero) para não sugerir dado medido. */
final class DashboardMetrics
{
    public function __construct(private readonly LivePositionStore $live) {}

    public function summary(): array
    {
        $countRole = fn (RoleSlug $r) => User::whereHas('roles', fn ($q) => $q->where('slug', $r->value))->count();
        $live = $this->live->all();

        return [
            'users_total' => User::count(),
            'passengers_active_30d' => User::where('last_login_at', '>=', now()->subDays(30))->count(),
            'drivers' => $countRole(RoleSlug::Driver),
            'conductors' => $countRole(RoleSlug::Conductor),
            'companies' => Company::count(),
            'vehicles' => Vehicle::count(),
            'vehicles_pending_approval' => Vehicle::where('status', Vehicle::STATUS_PENDING)->count(),
            'vehicles_in_operation' => OperationalSession::active()->count(),
            'vehicles_live_now' => count($live),
            'lines_monitored' => count(array_unique(array_map(fn ($p) => $p->lineId, $live))),
            'lines_total' => TransitLine::count(),
            'lines_pending_validation' => TransitLine::where('validation_status', 'pending')->count(),
            'trips_today' => OperationalSession::whereDate('started_at', today())->count(),
            'municipalities' => Municipality::where('is_active', true)->count(),
            'memberships_pending' => CompanyMember::where('status', MemberStatus::Pending->value)->count(),
            // Fases futuras
            'occurrences' => Occurrence::active()->count(),
            'advertisers_active' => Advertiser::where('status', 'approved')->count(),
            'ad_revenue' => (int) Invoice::where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())->sum('amount_cents'),
            'campaigns_active' => AdvertisingCampaign::where('status', 'active')->count(),
            'radio_audience' => null, // depende das estatísticas do AzuraCast
            'marketplace_clicks' => (int) DB::table('marketplace_clicks')->where('day', '>=', now()->subDays(30)->toDateString())->sum('total'),
        ];
    }
}
