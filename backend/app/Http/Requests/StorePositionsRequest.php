<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePositionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Só o dono da sessão transmite posições para ela.
        return $this->route('session')?->user_id === $this->user()?->id;
    }

    public function rules(): array
    {
        $max = (int) config('onibus.tracking.max_batch_size');

        return [
            'samples' => ['required', 'array', 'min:1', 'max:'.$max],
            'samples.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'samples.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'samples.*.recorded_at' => ['required', 'date'],
            'samples.*.accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'samples.*.speed' => ['nullable', 'numeric'],
            'samples.*.heading' => ['nullable', 'numeric', 'between:0,360'],
            'samples.*.offline' => ['sometimes', 'boolean'],
        ];
    }
}
