<?php

namespace App\Models\Academy\Certificate;

use App\Models\Security\User;
use App\Modules\Academy\Certificate\Enums\CertificateReissueStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CertificateReissueRequest extends Model
{
    protected $fillable = [
        'original_certificate_id',
        'replacement_certificate_id',
        'requested_by',
        'decided_by',
        'reason',
        'requested_at',
        'decision_at',
        'status',
        'decision_note',
        'reissued_at',
        'reissued_by',
        'printed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'decision_at' => 'datetime',
            'reissued_at' => 'datetime',
            'printed_at' => 'datetime',
            'status' => CertificateReissueStatus::class,
        ];
    }

    /** @return BelongsTo<Certificate, $this> */
    public function originalCertificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class, 'original_certificate_id');
    }

    /** @return BelongsTo<Certificate, $this> */
    public function replacementCertificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class, 'replacement_certificate_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decisionMaker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return HasOne<CertificateDelivery, $this> */
    public function delivery(): HasOne
    {
        return $this->hasOne(CertificateDelivery::class, 'certificate_reissue_request_id');
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reissued_by');
    }
}
