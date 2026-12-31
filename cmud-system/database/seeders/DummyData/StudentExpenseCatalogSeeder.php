<?php

namespace Database\Seeders\DummyData;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Small standalone development catalog for Academic Finance Control; no student transactions. */
class StudentExpenseCatalogSeeder extends Seeder
{
    private const SEEDED_AT = '2026-12-03 06:00:00';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Student expense sample data may only be seeded in local or testing environments.');
        }

        // Reuse the development approver instead of creating users or selecting an arbitrary account.
        $approverId = DB::table('users')->where('email', 'core.operator@example.invalid')->where('is_active', true)->value('id');
        if ($approverId === null) {
            throw new RuntimeException('Missing active core.operator@example.invalid. Run the development Access seeder first.');
        }

        $counts = DB::transaction(function () use ($approverId): array {
            $counts = ['types' => 0, 'prices' => 0, 'skipped_types' => 0, 'skipped_prices' => 0];
            foreach ($this->items() as $item) {
                // Treat codes as catalog-wide identifiers, including legacy institute-owned rows.
                $existing = DB::table('student_expense_types')
                    ->whereRaw('LOWER(code) = ?', [strtolower($item['code'])])->exists();
                if ($existing) {
                    // Skip the complete item so reruns never overwrite user edits or approved history.
                    $counts['skipped_types']++;
                    $counts['skipped_prices'] += count($item['prices']);

                    continue;
                }

                $typeId = DB::table('student_expense_types')->insertGetId([
                    'institute_id' => null, 'code' => $item['code'], 'name' => $item['name'],
                    'description' => $item['description'], 'is_active' => $item['is_active'],
                    'created_at' => self::SEEDED_AT, 'updated_at' => self::SEEDED_AT,
                ]);
                $counts['types']++;

                foreach ($item['prices'] as $index => $price) {
                    $approved = $price['status'] === 'approved';
                    DB::table('student_expense_price_versions')->insert([
                        'student_expense_type_id' => $typeId,
                        'branch_id' => null, 'course_id' => null, 'course_stage_id' => null,
                        'version_number' => $index + 1, 'amount' => $price['amount'],
                        'effective_from' => $price['from'], 'effective_to' => $price['to'],
                        'status' => $price['status'], 'approved_by' => $approved ? $approverId : null,
                        'approved_at' => $approved ? min($price['from'].' 03:00:00', self::SEEDED_AT) : null,
                        'notes' => $price['note'].' [CMUD-SHARED-EXPENSE:SD-FIN-009]',
                        'created_at' => self::SEEDED_AT, 'updated_at' => self::SEEDED_AT,
                    ]);
                    $counts['prices']++;
                }
            }

            return $counts;
        });

        $this->command?->info("Student expenses: inserted {$counts['types']} types and {$counts['prices']} prices; skipped {$counts['skipped_types']} existing types and {$counts['skipped_prices']} predefined prices. Updated 0 records.");
    }

    /** Fixed fictional BDT examples: dates, codes, and amounts stay stable across reruns. */
    private function items(): array
    {
        return [
            ['code' => 'DEV-EXP-EXAM', 'name' => 'Examination fee', 'description' => 'Fictional examination registration and assessment charge.', 'is_active' => true, 'prices' => [
                ['amount' => '800.00', 'from' => '2026-11-01', 'to' => null, 'status' => 'approved', 'note' => 'Development examination fee.'],
            ]],
            ['code' => 'DEV-EXP-CERT', 'name' => 'Certificate fee', 'description' => 'Fictional certificate preparation and issuance charge.', 'is_active' => true, 'prices' => [
                ['amount' => '500.00', 'from' => '2026-11-01', 'to' => '2026-11-30', 'status' => 'approved', 'note' => 'Historical certificate price.'],
                ['amount' => '600.00', 'from' => '2026-12-01', 'to' => '2026-12-31', 'status' => 'approved', 'note' => 'December certificate processing price.'],
                ['amount' => '650.00', 'from' => '2027-01-01', 'to' => null, 'status' => 'approved', 'note' => 'Scheduled January certificate price.'],
            ]],
            ['code' => 'DEV-EXP-LAB', 'name' => 'Lab materials', 'description' => 'Fictional practical learning materials charge awaiting price approval.', 'is_active' => true, 'prices' => [
                ['amount' => '1200.00', 'from' => '2026-12-03', 'to' => null, 'status' => 'draft', 'note' => 'Draft materials price for approval practice.'],
            ]],
            ['code' => 'DEV-EXP-ID', 'name' => 'Replacement ID card', 'description' => 'Fictional charge for replacing a lost or damaged student ID card.', 'is_active' => true, 'prices' => [
                ['amount' => '200.00', 'from' => '2026-11-01', 'to' => null, 'status' => 'approved', 'note' => 'Development replacement ID card price.'],
            ]],
            ['code' => 'DEV-EXP-TRANSCRIPT', 'name' => 'Transcript fee', 'description' => 'Fictional academic transcript preparation charge.', 'is_active' => true, 'prices' => [
                ['amount' => '400.00', 'from' => '2026-12-01', 'to' => null, 'status' => 'approved', 'note' => 'Development transcript processing price.'],
            ]],
            ['code' => 'DEV-EXP-FILE', 'name' => 'Printed file pack', 'description' => 'Inactive fictional printed document pack, retained for history review.', 'is_active' => false, 'prices' => [
                ['amount' => '150.00', 'from' => '2026-11-01', 'to' => null, 'status' => 'approved', 'note' => 'Retired document pack price; type is inactive.'],
            ]],
        ];
    }
}
