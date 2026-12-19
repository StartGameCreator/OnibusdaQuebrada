<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Documento técnico liberado (manual, plano de corte, etiquetas, lista de materiais) com checksum do conteúdo. */
class TechnicalDocument extends Model
{
    protected $table = 'mc_technical_documents';

    protected $fillable = ['project_id', 'project_version_id', 'kind', 'version', 'status', 'path', 'checksum', 'approved_by_user_id', 'approved_at'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }
}
