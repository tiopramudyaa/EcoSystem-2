<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Tanda tangan satu peran pada form timesheet. Lihat migrasi 2026_12_16_000001. */
class TimesheetSignature extends Model
{
    use Auditable;

    protected static ?string $auditModule = 'Timesheet Signature';

    protected $fillable = [
        'employee_id', 'delivery_projects_id', 'period_year', 'period_month', 'role',
        'signer_employee_id', 'signature_path', 'data_hash', 'signed_at', 'generated_by_employee_id',
    ];

    protected $hidden = ['signature_path'];

    protected $casts = ['signed_at' => 'datetime'];
}
