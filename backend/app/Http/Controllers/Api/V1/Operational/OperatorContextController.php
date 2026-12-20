<?php

namespace App\Http\Controllers\Api\V1\Operational;

use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Fleet\Models\VehicleAssignment;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Transit\Models\TransitLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperatorContextController extends Controller
{
    /**
     * GET /api/v1/operational/context
     * Tudo que a tela "Iniciar operação" precisa em uma chamada: empresas aprovadas, veículos e linhas.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $companyIds = $request->user()->approvedCompanyIds(MemberPosition::operators());
        $busy = OperationalSession::active()->pluck('vehicle_id')->all();

        $companies = Company::whereIn('id', $companyIds)->where('operational_status', 'active')->get()
            ->map(fn (Company $c) => [
                'id' => $c->id,
                'name' => $c->trade_name,
                'is_demo' => $c->is_demo,
                'vehicles' => Vehicle::where('company_id', $c->id)->operable()->orderBy('prefix')->get()
                    ->map(fn (Vehicle $v) => [
                        'id' => $v->id,
                        'prefix' => $v->prefix,
                        'plate' => $v->plate,
                        'default_line_id' => $v->default_line_id,
                        'in_use' => in_array($v->id, $busy, true),
                    ]),
                'lines' => TransitLine::where('company_id', $c->id)->where('is_active', true)->with(['variants' => fn ($q) => $q->orderBy('direction')->orderBy('id')])->orderBy('code')->get()
                    ->map(fn (TransitLine $l) => [
                        'id' => $l->id,
                        'code' => $l->code,
                        'name' => $l->name,
                        'variants' => $l->variants->map(fn ($v) => [
                            'id' => $v->id, 'direction' => $v->direction, 'origin' => $v->origin, 'destination' => $v->destination,
                        ]),
                    ]),
            ]);

        return response()->json([
            'companies' => $companies,
            'shifts' => VehicleAssignment::SHIFTS,
            'pending_memberships' => $request->user()->memberships()->where('status', 'pending')->count(),
        ]);
    }
}
