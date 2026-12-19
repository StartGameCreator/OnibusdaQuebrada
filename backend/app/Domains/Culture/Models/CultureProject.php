<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\CultureCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CultureProject extends Model
{
    protected $fillable = ['user_id', 'culture_profile_id', 'title', 'program', 'call_name', 'call_deadline', 'area', 'summary', 'objectives', 'justification', 'target_audience',
        'accessibility', 'democratization', 'communication', 'start_month', 'duration_months', 'budget', 'schedule', 'team', 'checklist', 'total_cents', 'status'];

    protected function casts(): array
    {
        return ['call_deadline' => 'date', 'start_month' => 'date', 'budget' => 'array', 'schedule' => 'array', 'team' => 'array', 'checklist' => 'array'];
    }

    public function advisory(): HasOne
    {
        return $this->hasOne(CultureAdvisory::class)->latestOfMany();
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CultureProjectNote::class)->orderBy('created_at');
    }

    /** Totais por categoria do orçamento. */
    public function totals(): array
    {
        $by = [];
        foreach ($this->budget ?? [] as $i) {
            $by[$i['category'] ?? 'other'] = ($by[$i['category'] ?? 'other'] ?? 0) + (int) round(($i['qty'] ?? 0) * ($i['unit_cents'] ?? 0));
        }

        return collect(CultureCatalog::BUDGET_CATEGORIES)->map(fn ($label, $k) => ['key' => $k, 'label' => $label, 'cents' => $by[$k] ?? 0])->filter(fn ($x) => $x['cents'] > 0)->values()->all();
    }

    /** O que ainda falta preencher (ajuda o artista e a equipe). */
    public function missing(): array
    {
        $m = [];
        foreach (['summary' => 'Resumo', 'objectives' => 'Objetivos', 'justification' => 'Justificativa', 'target_audience' => 'Público', 'accessibility' => 'Acessibilidade', 'democratization' => 'Democratização do acesso / contrapartida'] as $k => $label) {
            if (mb_strlen(trim((string) $this->{$k})) < 30) {
                $m[] = $label;
            }
        }
        if (empty($this->budget)) {
            $m[] = 'Orçamento';
        }
        if (empty($this->schedule)) {
            $m[] = 'Cronograma';
        }
        if (empty($this->team)) {
            $m[] = 'Equipe';
        }

        return $m;
    }

    public function card(): array
    {
        $a = $this->relationLoaded('advisory') ? $this->advisory : null;

        return [
            'id' => $this->id, 'title' => $this->title, 'program' => $this->program, 'program_label' => CultureCatalog::PROGRAMS[$this->program] ?? $this->program,
            'call_name' => $this->call_name, 'call_deadline' => $this->call_deadline?->toDateString(), 'area' => $this->area, 'area_label' => CultureCatalog::AREAS[$this->area] ?? $this->area,
            'total_cents' => $this->total_cents, 'status' => $this->status, 'status_label' => CultureCatalog::PROJECT_STATUSES[$this->status] ?? $this->status,
            'advisory' => $a ? $a->toApiArray() : null, 'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
