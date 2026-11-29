<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    public const PRINT_TEMPLATE_KEY = 'print_template';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    /**
     * @return array{company_name: string, form_number: string, effective_date: string, template_revision: string, procedural_notices: string}
     */
    public static function printTemplateDefaults(): array
    {
        return [
            'company_name' => 'Mar-Vel Construction & Supply',
            'form_number' => 'MCS-OP-ACC-01F3',
            'effective_date' => '2026-04-01',
            'template_revision' => '0',
            'procedural_notices' => 'THIS IS A PART OF THE PROCEDURE SHEET AND IS NOT TO BE DISCARDED UNLESS BY A REVISED ISSUE. NOT TO BE REPRODUCED WITHOUT PERMISSION.',
        ];
    }
}
