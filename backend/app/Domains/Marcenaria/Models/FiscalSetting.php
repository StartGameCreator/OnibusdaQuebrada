<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Configuração fiscal da empresa (módulo preparado e desligado). Segredos criptografados. */
class FiscalSetting extends Model
{
    protected $table = 'mc_fiscal_settings';

    protected $fillable = ['workshop_id', 'regime', 'environment', 'state_registration', 'municipal_registration', 'nfse_standard', 'nfe_series', 'nfe_next_number', 'nfce_series', 'nfce_next_number', 'nfce_csc_id', 'nfce_csc', 'certificate_path', 'certificate_password', 'certificate_subject', 'certificate_document', 'certificate_valid_until', 'accountant_name', 'accountant_contact', 'enabled'];

    protected function casts(): array
    {
        return ['nfce_csc_id' => 'encrypted', 'nfce_csc' => 'encrypted', 'certificate_password' => 'encrypted', 'accountant_contact' => 'encrypted', 'certificate_valid_until' => 'datetime', 'enabled' => 'boolean'];
    }
}
