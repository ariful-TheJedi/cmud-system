<?php

namespace App\Models\Academy\Certificate;

use App\Models\Security\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One completed handover; original deliveries have no reissue application. */
class CertificateDelivery extends Model
{
    protected $fillable = [
        'certificate_id',
        'certificate_reissue_request_id',
        'delivered_at',
        'received_by',
        'delivered_by',
        'delivery_method',
        'delivery_reference',
        'notes',
    ];

    protected function casts(): array
    {
        return ['delivered_at' => 'datetime'];
    }

    /** @return BelongsTo<Certificate, $this> */
    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class);
    }

    /** @return BelongsTo<CertificateReissueRequest, $this> */
    public function reissueRequest(): BelongsTo
    {
        return $this->belongsTo(CertificateReissueRequest::class, 'certificate_reissue_request_id');
    }

    /** @return BelongsTo<User, $this> */
    public function deliveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }
}
