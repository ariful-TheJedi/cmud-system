<?php

namespace Tests\Feature\Academy\Certificate;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateDelivery;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Academy\EnrollmentController\StudentOverviewTestCase;

class CertificateDeliveryTest extends StudentOverviewTestCase
{
    private Certificate $certificate;

    protected function setUp(): void
    {
        parent::setUp();
        $course = $this->createCourse('DELIVERY');
        $enrollment = $this->createEnrollment($course, $this->createBatch($course, 'DELIVERY'), 'DELIVERY');
        $this->certificate = $this->createCertificate($enrollment, $this->createCertificateTemplate($course, 'DELIVERY'), 'DELIVERY', 'issued');
    }

    private function application(): CertificateReissueRequest
    {
        return $this->certificate->reissueRequests()->create([
            'requested_by' => $this->user->id,
            'reason' => 'Lost certificate',
            'requested_at' => '2026-12-01 10:00:00',
            'status' => 'issued',
        ]);
    }

    private function delivery(?CertificateReissueRequest $application = null): CertificateDelivery
    {
        return $this->certificate->deliveries()->create([
            'certificate_reissue_request_id' => $application?->id,
            'delivered_at' => '2026-12-02 10:00:00',
            'received_by' => $this->student->full_name,
            'delivered_by' => $this->user->id,
            'delivery_method' => 'in_person',
            'delivery_reference' => 'ACK-DELIVERY',
            'notes' => 'Collected at the branch.',
        ]);
    }

    public function test_original_and_multiple_reissue_deliveries_preserve_history_and_resolve_all_relations(): void
    {
        $before = $this->certificate->fresh()->getAttributes();
        $original = $this->delivery();
        $firstRequest = $this->application();
        $secondRequest = $this->application();
        $firstReissue = $this->delivery($firstRequest);
        $secondReissue = $this->delivery($secondRequest);

        $this->assertNull($original->reissueRequest);
        $this->assertTrue($original->certificate->is($this->certificate));
        $this->assertTrue($firstReissue->reissueRequest->is($firstRequest));
        $this->assertTrue($firstRequest->delivery->is($firstReissue));
        $this->assertTrue($secondRequest->delivery->is($secondReissue));
        $this->assertTrue($original->deliveredBy->is($this->user));
        $this->assertCount(3, $this->user->certificateDeliveries);
        $this->assertCount(3, $this->certificate->deliveries);
        $this->assertSame('2026-12-02 10:00:00', $original->delivered_at->format('Y-m-d H:i:s'));
        $this->assertSame($before, $this->certificate->fresh()->getAttributes());
        $this->assertDatabaseCount('certificates', 1);
    }

    public function test_a_certificate_cannot_have_duplicate_original_deliveries(): void
    {
        $this->delivery();
        $this->expectException(QueryException::class);
        $this->delivery();
    }

    public function test_a_reissue_application_cannot_have_duplicate_deliveries(): void
    {
        $application = $this->application();
        $this->delivery($application);
        $this->expectException(QueryException::class);
        $this->delivery($application);
    }

    public function test_a_delivery_cannot_link_to_an_application_for_another_certificate(): void
    {
        $other = $this->certificate->replicate();
        $other->certificate_number = 'OTHER-CERTIFICATE';
        $other->certificate_template_id = $this->createCertificateTemplate($this->certificate->enrollment->course, 'OTHER-DELIVERY')->id;
        $other->save();
        $application = $other->reissueRequests()->create([
            'reason' => 'Other certificate lost', 'requested_at' => now(), 'status' => 'issued',
        ]);
        $this->expectException(QueryException::class);
        $this->delivery($application);
    }

    public function test_delivery_history_prevents_deleting_its_certificate(): void
    {
        $this->delivery();
        $this->expectException(QueryException::class);
        $this->certificate->delete();
    }

    public function test_delivery_history_prevents_deleting_its_reissue_application(): void
    {
        $application = $this->application();
        $this->delivery($application);
        $this->expectException(QueryException::class);
        $application->delete();
    }

    public function test_delivery_history_prevents_deleting_the_staff_member(): void
    {
        $this->delivery();
        $this->expectException(QueryException::class);
        $this->user->delete();
    }

    public function test_migration_rolls_back_and_reapplies_without_deleting_existing_certificates_or_applications(): void
    {
        $application = $this->application();
        $migration = require database_path('migrations/2026_12_02_000000_create_certificate_deliveries_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('certificate_deliveries'));
        $this->assertDatabaseHas('certificates', ['id' => $this->certificate->id]);
        $this->assertDatabaseHas('certificate_reissue_requests', ['id' => $application->id]);
        $migration->up();
        $this->assertTrue(Schema::hasTable('certificate_deliveries'));
        $this->delivery($application);
        $this->assertDatabaseCount('certificate_deliveries', 1);
    }
}
