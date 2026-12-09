<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\Auditable;

class DeliverySupportDocument extends Model
{
    use HasFactory, Auditable;

    protected static ?string $auditModule = 'Delivery Support';

    protected $table = 'delivery_support_documents';

    protected $fillable = [
        'delivery_support_id',
        'folder_id',
        'document_name',
        'link_document',
        'onedrive_item_id',
        'document_type',
    ];

    public function deliverySupport()
    {
        return $this->belongsTo(DeliverySupport::class, 'delivery_support_id');
    }

    public function folder()
    {
        return $this->belongsTo(DeliverySupportDocumentFolder::class, 'folder_id');
    }

    public function scopeByType($query, $type)
    {
        return $query->where('document_type', $type);
    }

    public static function getDocumentTypes()
    {
        return [
            'BAST/BAPP',
            'Service Agreement',
            'Problem Report',
            'Solution Document',
            'Test Results',
            'Others',
        ];
    }
}
