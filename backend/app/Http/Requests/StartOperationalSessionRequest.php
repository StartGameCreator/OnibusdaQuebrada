<?php

namespace App\Http\Requests;

use App\Domains\Fleet\Models\VehicleAssignment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartOperationalSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('tracking.operate') ?? false;
    }

    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'integer'],
            'line_variant_id' => ['required', 'integer'],
            'shift' => ['required', Rule::in(VehicleAssignment::SHIFTS)],
            'device_label' => ['nullable', 'string', 'max:120'],
            'replace_active' => ['sometimes', 'boolean'],
            // App nativo (Capacitor) informa 'native'; o simulador tem rota própria
            'source' => ['sometimes', Rule::in(['pwa', 'native'])],
        ];
    }
}
