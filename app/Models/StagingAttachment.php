<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StagingAttachment extends Model
{
    protected $table = 'staging_attachments';

    protected $fillable = [
        'staging_id',
        'file_name',
        'file_path',
        'file_size',
        'mime_type',
        'original_name',
    ];

    public function staging()
    {
        return $this->belongsTo(StagingTicket::class, 'staging_id');
    }

    /**
     * Tautan berkas untuk modal Ticket Validation. Berkas ada di disk public,
     * jalurnya sama dengan link_url yang dibuat StagingTicketService::approve
     * saat memindahkannya ke ticket_attachment. Relatif (bukan url()) karena di
     * produksi aplikasi berada di belakang proxy dan url() menghasilkan http.
     */
    public function getPublicUrlAttribute(): ?string
    {
        $path = (string) $this->file_path;
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        return '/storage/' . ltrim($path, '/');
    }

}
