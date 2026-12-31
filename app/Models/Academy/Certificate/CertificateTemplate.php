<?php

namespace App\Models\Academy\Certificate;

use App\Models\Academy\Course;
use App\Models\Institute\Institute;
use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property CertificateTemplateType $document_type */
class CertificateTemplate extends Model
{
    protected $fillable = [
        'institute_id',
        'course_id',
        'name',
        'version_number',
        'template_file_path',
        'description',
        'is_active',
        'category',
        'document_type',
        'placeholders',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'placeholders' => 'array',
            'document_type' => CertificateTemplateType::class,
        ];
    }

    /** @return BelongsTo<Institute, $this> */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<Certificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }
}
