<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris permintaan Accommodation: satu karyawan, satu jenis (plane, train, hotel).
 * Aturan ada di App\Services\AccommodationService.
 */
class AccommodationItem extends Model
{
    public const TYPES = ['plane' => 'Plane', 'train' => 'Train', 'hotel' => 'Hotel'];

    protected $table = 'accommodation_items';

    protected $fillable = [
        'accommodation_request_id',
        'employee_id',
        'accommodation_type',
        'start_date',
        'finish_date',
        'leave_from',
        'destination',
        'notes',
    ];

    protected $casts = [
        'accommodation_request_id' => 'integer',
        'employee_id'              => 'integer',
        'start_date'               => 'date',
        'finish_date'              => 'date',
    ];

    public function request()
    {
        return $this->belongsTo(AccommodationRequest::class, 'accommodation_request_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->accommodation_type] ?? ucfirst((string) $this->accommodation_type);
    }

    /** Jumlah malam (hanya berarti untuk hotel). */
    public function nights(): int
    {
        return max(0, (int) $this->start_date->diffInDays($this->finish_date));
    }
}
