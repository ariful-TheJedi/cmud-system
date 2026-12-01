<?php

namespace App\Modules\Academy\Services\CertificateControl;

use App\Models\Academy\Certificate;
use App\Models\Academy\CertificateDelivery;
use App\Models\Academy\CertificateReissueRequest;
use App\Models\Academy\CertificateTemplate;
use App\Models\Security\AuditLog;
use App\Models\Security\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Each method records one explicit staff action; reads never advance the workflow. */
class CertificateWorkflowService
{
    public function __construct(private readonly CertificateAccessService $access, private readonly CertificateRecordService $records) {}

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function issue(int $enrollmentId, int $stageId, array $data, User $user): array
    {
        try {
            return DB::transaction(function () use ($enrollmentId, $stageId, $data, $user): array {
                $enrollment = $this->access->enrollment($enrollmentId, $user, true);
                $stage = $this->access->stage($enrollment, $stageId, true);
                $stage->load('courseStage');
                // Lock the actual attempt as well, including writers using the older result endpoint.
                $latestExam = $stage->examRecords()->orderByDesc('attempt_number')->orderByDesc('id')->lockForUpdate()->first();
                $stage->setRelation('latestExam', $latestExam);
                $this->assertAllowed($stage->courseStage->certificate_enabled && $stage->courseStage->is_active, 'certificate', 'This semester is not configured to award a certificate.');
                $this->assertAllowed($stage->latestExam?->getRawOriginal('result_status') === 'passed', 'certificate', 'The latest exam attempt must be passed before issuing a certificate.');
                $examDate = $stage->latestExam->getRawOriginal('result_published_on') ?? $stage->latestExam->getRawOriginal('exam_date');
                $this->assertAllowed($examDate === null || $data['issued_on'] >= Carbon::parse($examDate)->toDateString(), 'issued_on', 'Certificate issuance cannot precede the passing exam result.');
                $existing = $stage->certificates()->orderByDesc('id')->lockForUpdate()->get();
                $this->assertAllowed(! $existing->contains(fn (Certificate $certificate) => in_array($certificate->getRawOriginal('status'), ['issued', 'delivered'], true)), 'certificate', 'The original certificate has already been issued. Use the reissue workflow.');
                $certificate = $existing->first();
                $enrollment->loadMissing(['course', 'student']);
                $template = CertificateTemplate::query()->where('course_id', $enrollment->course_id)
                    ->where('institute_id', $enrollment->course->institute_id)->where('is_active', true)
                    ->when(filled($data['certificate_template_id'] ?? null), fn ($query) => $query->whereKey($data['certificate_template_id']))
                    ->orderByDesc('version_number')->orderByDesc('id')->first();
                $this->assertAllowed($template !== null, 'certificate_template_id', 'Select an active certificate template for this course.');
                $taken = Certificate::query()->where('certificate_number', $data['certificate_number'])
                    ->when($certificate !== null, fn ($query) => $query->whereKeyNot($certificate->id))->exists();
                $this->assertAllowed(! $taken, 'certificate_number', 'This certificate number has already been used.');
                $old = $certificate?->only(['status', 'certificate_number', 'issued_on']);
                $fields = [
                    'certificate_template_id' => $template->id, 'certificate_number' => $data['certificate_number'],
                    'recipient_name' => $enrollment->student->full_name, 'course_title' => $enrollment->course->name,
                    'issued_on' => $data['issued_on'], 'status' => 'issued', 'notes' => $data['notes'] ?? $certificate?->notes,
                ];
                if ($certificate !== null) {
                    $certificate->update($fields);
                } else {
                    $certificate = $stage->certificates()->create($fields);
                }
                $this->audit($user, $certificate, 'certificate.issued', $old, $fields);

                return $this->records->certificate($certificate->refresh());
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Another staff request can claim the same official number on a different enrollment.
            throw ValidationException::withMessages(['certificate_number' => 'The certificate or its number has already been issued.']);
        }
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function deliverOriginal(int $certificateId, array $data, User $user): array
    {
        return DB::transaction(function () use ($certificateId, $data, $user): array {
            $certificate = $this->access->lockCertificate($certificateId, $user);
            $this->assertAllowed($certificate->getRawOriginal('status') === 'issued', 'certificate', 'Only an issued original certificate can be delivered.');
            $this->assertAllowed(! $this->hasOriginalDelivery($certificate), 'certificate', 'Original delivery has already been recorded.');
            $deliveredAt = Carbon::parse($data['delivered_at'])->utc();
            $issuedOn = $certificate->getRawOriginal('issued_on');
            $this->assertAllowed($issuedOn !== null && $deliveredAt->copy()->setTimezone('Asia/Dhaka')->toDateString() >= Carbon::parse($issuedOn)->toDateString(), 'delivered_at', 'Delivery cannot precede certificate issuance.');
            $delivery = $this->createDelivery($certificate, null, $data, $user);
            // Compatibility fields always describe the first delivery, never a replacement handover.
            $certificate->update([
                'status' => 'delivered', 'delivered_at' => $deliveredAt, 'received_by' => $data['received_by'],
                'delivery_method' => $data['delivery_method'], 'delivery_reference' => $data['delivery_reference'] ?? null,
            ]);
            $this->audit($user, $delivery, 'certificate.delivered', null, $delivery->getAttributes());

            return $this->records->certificate($certificate->refresh());
        });
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function apply(int $certificateId, array $data, User $user): array
    {
        return DB::transaction(function () use ($certificateId, $data, $user): array {
            $certificate = $this->access->lockCertificate($certificateId, $user);
            $this->assertAllowed($certificate->getRawOriginal('status') === 'delivered' && $this->hasOriginalDelivery($certificate), 'certificate', 'Record the original certificate delivery before applying for reissue.');
            $open = $certificate->reissueRequests()->whereIn('status', ['requested', 'under_review', 'approved', 'processing', 'issued'])->exists();
            $this->assertAllowed(! $open, 'reissue_request', 'An unfinished reissue application already exists for this certificate.');
            $requestedAt = Carbon::parse($data['requested_at'] ?? now())->utc();
            $lastDelivery = $certificate->deliveries()->max('delivered_at') ?? $certificate->getRawOriginal('delivered_at');
            $this->assertAllowed($lastDelivery === null || $requestedAt->gte(Carbon::parse($lastDelivery)), 'requested_at', 'The application cannot precede the previous certificate delivery.');
            $request = $certificate->reissueRequests()->create([
                'reason' => $data['reason'], 'requested_at' => $requestedAt, 'requested_by' => $user->id, 'status' => 'requested',
            ]);
            $this->audit($user, $request, 'certificate.reissue_requested', null, $request->getAttributes());

            return $this->records->application($request);
        });
    }

    /** @return array<string, mixed> */
    public function review(int $id, User $user): array
    {
        return DB::transaction(function () use ($id, $user): array {
            $request = $this->lockApplication($id, $user);
            $this->assertAllowed($request->getRawOriginal('status') === 'requested', 'status', 'Only a requested application can be marked under review.');
            $request->update(['status' => 'under_review']);
            $this->audit($user, $request, 'certificate.reissue_reviewed', ['status' => 'requested'], ['status' => 'under_review']);

            return $this->records->application($request->refresh());
        });
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function decide(int $id, array $data, User $user): array
    {
        return DB::transaction(function () use ($id, $data, $user): array {
            $request = $this->lockApplication($id, $user);
            $oldStatus = $request->getRawOriginal('status');
            $this->assertAllowed(in_array($oldStatus, ['requested', 'under_review'], true), 'status', 'This application has already been decided.');
            // Staff review the student record themselves; no payment or balance rule approves this action.
            $request->update(['status' => $data['decision'], 'decided_by' => $user->id, 'decision_at' => now()->utc(), 'decision_note' => $data['decision_note'] ?? null]);
            $this->audit($user, $request, 'certificate.reissue_decided', ['status' => $oldStatus], $request->only(['status', 'decided_by', 'decision_at', 'decision_note']));

            return $this->records->application($request->refresh());
        });
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function reissue(int $id, array $data, User $user): array
    {
        return DB::transaction(function () use ($id, $data, $user): array {
            $request = $this->lockApplication($id, $user);
            $this->assertAllowed($request->getRawOriginal('status') === 'approved', 'status', 'Approve this application before recording certificate reissuance.');
            $reissuedAt = Carbon::parse($data['reissued_at'])->utc();
            $this->assertAllowed($request->decision_at !== null && $reissuedAt->gte($request->decision_at), 'reissued_at', 'Reissuance cannot precede approval.');
            // The same certificate identity is retained; no duplicate certificate is inserted.
            $request->update(['status' => 'issued', 'reissued_at' => $reissuedAt, 'reissued_by' => $user->id]);
            $this->audit($user, $request, 'certificate.reissued', ['status' => 'approved'], $request->only(['status', 'reissued_at', 'reissued_by']));

            return $this->records->application($request->refresh());
        });
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function deliverReissue(int $id, array $data, User $user): array
    {
        return DB::transaction(function () use ($id, $data, $user): array {
            $request = $this->lockApplication($id, $user);
            $this->assertAllowed($request->getRawOriginal('status') === 'issued' && $request->reissued_at !== null, 'status', 'Record certificate reissuance before recording its delivery.');
            $this->assertAllowed(! $request->delivery()->exists(), 'delivery', 'Delivery has already been recorded for this reissue.');
            $this->assertAllowed(Carbon::parse($data['delivered_at'])->gte($request->reissued_at), 'delivered_at', 'Delivery cannot precede certificate reissuance.');
            $certificate = $this->access->certificate((int) $request->original_certificate_id, $user);
            $delivery = $this->createDelivery($certificate, $request, $data, $user);
            $request->update(['status' => 'delivered']);
            $this->audit($user, $delivery, 'certificate.reissue_delivered', null, $delivery->getAttributes());

            return $this->records->certificate($certificate->refresh());
        });
    }

    private function lockApplication(int $id, User $user): CertificateReissueRequest
    {
        $request = CertificateReissueRequest::query()->findOrFail($id);
        $this->access->lockCertificate((int) $request->original_certificate_id, $user);

        return CertificateReissueRequest::query()->where('original_certificate_id', $request->original_certificate_id)->lockForUpdate()->findOrFail($id);
    }

    private function hasOriginalDelivery(Certificate $certificate): bool
    {
        return $certificate->delivered_at !== null || $certificate->deliveries()->whereNull('certificate_reissue_request_id')->exists();
    }

    /** @param array<string, mixed> $data */
    private function createDelivery(Certificate $certificate, ?CertificateReissueRequest $request, array $data, User $user): CertificateDelivery
    {
        return $certificate->deliveries()->create([
            'certificate_reissue_request_id' => $request?->id, 'delivered_at' => Carbon::parse($data['delivered_at'])->utc(),
            'received_by' => $data['received_by'], 'delivered_by' => $user->id, 'delivery_method' => $data['delivery_method'],
            'delivery_reference' => $data['delivery_reference'] ?? null, 'notes' => $data['notes'] ?? null,
        ]);
    }

    /** @phpstan-assert true $condition */
    private function assertAllowed(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /** @param array<string, mixed>|null $old
     * @param  array<string, mixed>  $new
     */
    private function audit(User $user, Model $subject, string $action, ?array $old, array $new): void
    {
        AuditLog::query()->create([
            'actor_user_id' => $user->id, 'action' => $action, 'description' => 'Staff recorded '.str_replace('.', ' ', $action).'.',
            'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'old_values' => $old, 'new_values' => $new,
        ]);
    }
}
