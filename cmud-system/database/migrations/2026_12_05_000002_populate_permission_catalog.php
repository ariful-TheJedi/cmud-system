<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Register the permission catalog without changing existing permissions or user grants. */
    public function up(): void
    {
        // Freeze docs/PermissionList.md here so future documentation edits cannot alter this migration.
        $permissions = [
            'academy.courses.view' => 'View courses',
            'academy.courses.create' => 'Create a course',
            'academy.courses.update' => 'Update a course',
            'academy.courses.delete' => 'Delete a course',
            'academy.course_stages.view' => 'View stages',
            'academy.course_stages.create' => 'Create a stage',
            'academy.course_stages.update' => 'Update a stage',
            'academy.course_stages.delete' => 'Delete a stage',
            'academy.batches.view' => 'View batches',
            'academy.batches.create' => 'Create a batch',
            'academy.batches.update' => 'Update a batch',
            'academy.batches.delete' => 'Delete a batch',
            'academy.subjects.view' => 'View subjects',
            'academy.subjects.create' => 'Create a subject',
            'academy.subjects.update' => 'Update a subject',
            'academy.subjects.delete' => 'Delete a subject',
            'academy.teachers.view' => 'View teachers',
            'academy.teachers.create' => 'Create a teacher',
            'academy.teachers.update' => 'Update a teacher',
            'academy.teachers.delete' => 'Delete a teacher',
            'academy.students.view' => 'View student records',
            'academy.students.admit' => 'Admit a student',
            'academy.students.update' => 'Update a student',
            'academy.enrollments.view' => 'View enrollments and history',
            'academy.enrollment_management.view' => 'Open enrollment management',
            'academy.enrollments.create' => 'Create an enrollment',
            'academy.enrollments.delete' => 'Delete a safe pending enrollment',
            'academy.enrollments.update_assignment' => 'Update enrollment assignment',
            'academy.enrollments.transfer_batch' => 'Transfer enrollment to another batch',
            'academy.enrollments.update_status' => 'Update enrollment status',
            'academy.academic_progress.view' => 'View academic progress and eligibility',
            'academy.academic_progress.update_stage_status' => 'Update stage status',
            'academy.academic_progress.advance_stage' => 'Advance a stage',
            'academy.academic_progress.record_exam_attempt' => 'Record an exam attempt',
            'academy.academic_progress.complete_enrollment' => 'Complete an enrollment',
            'academy.academic_progress.request_exception' => 'Request an academic exception',
            'academy.academic_exceptions.decide' => 'Decide an academic exception',
            'academy.exams.view' => 'View exam candidates and batches',
            'academy.exams.update_status' => 'Update exam status',
            'academy.exam_results.publish' => 'Publish an exam result',
            'academy.certificates.view' => 'View certificates, eligibility, and passed-student roster',
            'academy.certificates.issue' => 'Issue a certificate',
            'academy.certificates.deliver' => 'Record certificate delivery',
            'academy.certificate_reissues.request' => 'Request a certificate reissue',
            'academy.certificate_reissues.view' => 'View a reissue request',
            'academy.certificate_reissues.review' => 'Review a reissue request',
            'academy.certificate_reissues.decide' => 'Decide a reissue request',
            'academy.certificate_reissues.issue' => 'Issue a reissued certificate',
            'academy.certificate_reissues.deliver' => 'Record reissued certificate delivery',
            'academy.student_communications.view' => 'View student communications',
            'academy.student_communications.create' => 'Create a communication',
            'academy.communication_groups.view' => 'View communication groups',
            'academy.communication_groups.join' => 'Join a communication group',
            'academy.communication_groups.leave' => 'Leave a communication group',
            'academy.student_notifications.view' => 'View notifications',
            'academy.student_notifications.create' => 'Create a notification',
            'academy.student_notifications.synchronize' => 'Synchronize notifications',
            'academy.student_notifications.mark_read' => 'Mark a notification as read',
            'finance.student_payments.view' => 'View payment history',
            'finance.student_tuition_payments.create' => 'Record tuition payment',
            'finance.student_other_payments.create' => 'Record other student payment',
            'finance.student_financial_summary.view' => 'View student financial summary',
            'finance.revenue.view' => 'View student revenue reports',
            'finance.expenditure.view' => 'View institute expenditure reports',
            'finance.student_expense_types.view' => 'View types and prices',
            'finance.student_expense_types.create' => 'Create a type',
            'finance.student_expense_types.update' => 'Update a type',
            'finance.student_expense_prices.create' => 'Add a price version',
            'finance.student_expense_prices.update' => 'Update a price version',
            'finance.student_expense_prices.approve' => 'Approve a price version',
            'finance.academic_fees.view' => 'View course fees',
            'finance.academic_fees.update' => 'Update default course fee',
            'finance.institute_billing_control.view' => 'View categories, items, and price history',
            'finance.institute_billing_categories.create' => 'Create a category',
            'finance.institute_billing_items.create' => 'Create an item',
            'finance.institute_billing_prices.create_version' => 'Add a price version',
            'finance.institute_bills.view' => 'View bills',
            'finance.institute_bills.create' => 'Create a bill',
            'finance.institute_bill_payments.create' => 'Record a bill payment',
            'finance.institute_bills.update_status' => 'Update bill status',
            'finance.institute_other_bills.view' => 'View bills',
            'finance.institute_other_bills.create' => 'Create a bill',
            'finance.institute_other_bills.update' => 'Update a bill',
            'finance.institute_other_bills.delete' => 'Delete a bill',
            'finance.financial_accounts.view' => 'List accounts',
            'finance.financial_accounts.create' => 'Create an account',
            'finance.financial_accounts.update' => 'Update an account',
            'finance.financial_accounts.delete' => 'Delete an unused account',
            'institute.settings.view' => 'View institute settings and branches',
            'institute.settings.update' => 'Update institute details, branch settings, or logo',
            'institute.staff.view' => 'View staff directory and profiles',
            'institute.staff.create' => 'Create a staff record',
            'institute.staff.update' => 'Update a staff profile and assignments',
            'institute.staff.download_nid' => 'Download a staff NID document',
            'institute.inventory.view' => 'View inventory overview and movement history',
            'institute.inventory.stocks.create' => 'Create a stock item',
            'institute.inventory.stocks.move' => 'Record a stock movement',
            'institute.inventory.assets.create' => 'Register an asset',
            'institute.inventory.assets.move' => 'Record an asset movement',
        ];

        $timestamp = now();
        $rows = [];

        foreach ($permissions as $name => $label) {
            $rows[] = [
                'name' => $name,
                // The application uses session authentication, including its JSON API endpoints.
                'guard_name' => 'web',
                'label' => $label,
                'description' => null,
                'permission_group_id' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        // The unique (name, guard_name) key makes retries safe and preserves existing IDs and metadata.
        DB::table('permissions')->insertOrIgnore($rows);
    }

    /** Retain authorization data because permissions may already have been assigned to users. */
    public function down(): void
    {
        // Removing catalog rows would cascade-delete user grants; rollbacks deliberately retain them.
    }
};
