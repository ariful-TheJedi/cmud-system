<?php

namespace Tests\Feature\Academy;

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(new User([
            'is_active' => true,
            'is_super_admin' => true,
        ]));
    }

    private function batch(): Batch
    {
        $institute = Institute::query()->create([
            'code' => 'BATCH-TEST', 'name' => 'Batch Test Institute', 'phone' => '01700001001',
            'email' => 'batch-test@example.test', 'address' => 'Test address',
        ]);
        $branch = Branch::query()->create([
            'institute_id' => $institute->id, 'code' => 'DHAKA', 'name' => 'Dhaka Branch',
            'phone' => '01700001002', 'address' => 'Dhaka test address',
        ]);
        $course = Course::query()->create([
            'institute_id' => $institute->id, 'code' => 'ULTRASOUND', 'name' => 'Medical Ultrasound',
            'duration_months' => 6, 'completion_period_months' => 9, 'course_mode' => 'offline',
        ]);
        $course->branches()->attach($branch);

        return Batch::query()->create([
            'course_id' => $course->id, 'branch_id' => $branch->id, 'code' => 'COHORT-01', 'name' => 'Evening Cohort',
            'starts_on' => '2026-01-01', 'expected_ends_on' => '2026-07-01', 'capacity' => 30, 'status' => 'active',
        ]);
    }

    public function test_existing_batch_can_be_saved_with_its_unchanged_code_and_blank_optional_dates(): void
    {
        $batch = $this->batch();
        $this->putJson('/api/v1/academy-catalog/batches/'.$batch->id, [
            ...$batch->toArray(), 'name' => 'Updated Evening Cohort',
            'admission_opens_on' => '', 'admission_closes_on' => '', 'actual_ends_on' => '',
            'starts_on' => '2026-01-01', 'expected_ends_on' => '2026-07-01',
        ])->assertOk()->assertJsonPath('data.name', 'Updated Evening Cohort');
    }

    public function test_new_batch_cannot_be_created_at_an_inactive_branch(): void
    {
        $batch = $this->batch();
        $inactiveBranch = Branch::query()->create([
            'institute_id' => $batch->branch->institute_id,
            'code' => 'INACTIVE', 'name' => 'Inactive Branch',
            'phone' => '01700001003', 'address' => 'Inactive branch address',
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/academy-catalog/batches', [
            'course_id' => $batch->course_id,
            'branch_id' => $inactiveBranch->id,
            'code' => 'INACTIVE-BRANCH-BATCH',
            'name' => 'Unavailable Batch',
            'starts_on' => '2026-01-01',
            'expected_ends_on' => '2026-07-01',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('branch_id');
    }

    public function test_batch_search_filters_the_entire_list_by_batch_course_and_branch(): void
    {
        $batch = $this->batch();
        for ($number = 2; $number <= 20; $number++) {
            Batch::query()->create([
                ...$batch->getAttributes(), 'id' => null, 'code' => 'COHORT-'.$number, 'name' => 'Other Cohort '.$number,
                'starts_on' => '2027-01-01', 'expected_ends_on' => '2027-07-01',
            ]);
        }
        // A matching code on a different course/branch must not match this row.
        $otherCourse = $batch->course->replicate();
        $otherCourse->fill(['code' => 'FIRST-AID', 'name' => 'First Aid'])->save();
        $otherBranch = $batch->branch->replicate();
        $otherBranch->fill(['code' => 'SYLHET', 'name' => 'Sylhet Branch'])->save();
        Batch::query()->create([
            ...$batch->getAttributes(), 'course_id' => $otherCourse->id, 'branch_id' => $otherBranch->id,
            'code' => 'OTHER', 'name' => 'Unrelated Batch',
        ]);
        foreach (['Evening', 'COHORT-01'] as $search) {
            $this->getJson('/api/v1/academy-catalog/batches?per_page=15&search='.urlencode($search))
                ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $batch->id);
        }
        foreach (['Ultrasound', 'DHAKA'] as $search) {
            $this->getJson('/api/v1/academy-catalog/batches?search='.urlencode($search))
                ->assertOk()->assertJsonPath('total', 20);
        }
        $this->getJson('/api/v1/academy-catalog/batches?search=missing-batch')
            ->assertOk()->assertJsonPath('total', 0)->assertJsonCount(0, 'data');
    }

    public function test_legacy_duplicate_codes_do_not_block_unrelated_edits_but_new_duplicates_are_rejected(): void
    {
        $batch = $this->batch();
        // Preserve the existing legacy data shape without requiring a cleanup.
        $legacy = Batch::query()->create($batch->getAttributes());
        $this->putJson('/api/v1/academy-catalog/batches/'.$legacy->id, [
            'code' => $legacy->code, 'course_id' => $legacy->course_id, 'name' => 'Renamed legacy batch',
        ])->assertOk()->assertJsonPath('data.name', 'Renamed legacy batch');

        $legacy->update(['code' => 'UNIQUE-LEGACY']);
        $this->putJson('/api/v1/academy-catalog/batches/'.$legacy->id, ['code' => $batch->code])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/academy-catalog/batches', [
            ...$batch->toArray(), 'starts_on' => '2026-01-01', 'expected_ends_on' => '2026-07-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('code');
    }
}
