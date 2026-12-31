<?php

// Page-opening requirements and action grouping shared by the API and production UI.
return [
    'dashboard' => [
        'name' => 'Dashboard',
        'pages' => [
            [
                'id' => 'overview',
                'name' => 'Dashboard',
                'path' => '/dashboard',
                'description' => 'View institute-wide dashboard metrics and activity.',
                'access_keys' => ['dashboard.view'],
                'categories' => [
                    ['name' => 'Dashboard access', 'keys' => ['dashboard.view']],
                    ['name' => 'Admission analytics', 'keys' => ['dashboard.admission_analytics.view']],
                    ['name' => 'Revenue analytics', 'keys' => ['dashboard.revenue_analytics.view']],
                ],
            ],
        ],
    ],
    'academy' => [
        'name' => 'Academy',
        'pages' => [
            [
                'id' => 'students',
                'name' => 'Students',
                'path' => '/academy/students',
                'description' => 'Student records and their related enrollment, progress, and communication screens.',
                'access_keys' => [
                    'academy.students.view',
                ],
                'categories' => [
                    [
                        'name' => 'Student records',
                        'keys' => [
                            'academy.students.view',
                            'academy.students.update',
                        ],
                    ],
                    [
                        'name' => 'Enrollments',
                        'keys' => [
                            'academy.enrollments.view',
                            'academy.enrollments.create',
                            'academy.enrollments.update_assignment',
                            'academy.enrollments.transfer_batch',
                            'academy.enrollments.update_status',
                        ],
                    ],
                    [
                        'name' => 'Academic progress',
                        'keys' => [
                            'academy.academic_progress.view',
                            'academy.academic_progress.update_stage_status',
                            'academy.academic_progress.advance_stage',
                            'academy.academic_progress.record_exam_attempt',
                            'academy.academic_progress.complete_enrollment',
                            'academy.academic_progress.request_exception',
                        ],
                    ],
                    [
                        'name' => 'Academic exceptions',
                        'keys' => [
                            'academy.academic_exceptions.decide',
                        ],
                    ],
                    [
                        'name' => 'Student communications',
                        'keys' => [
                            'academy.student_communications.view',
                            'academy.student_communications.create',
                        ],
                    ],
                    [
                        'name' => 'Communication groups',
                        'keys' => [
                            'academy.communication_groups.view',
                            'academy.communication_groups.join',
                            'academy.communication_groups.leave',
                        ],
                    ],
                    [
                        'name' => 'Notifications',
                        'keys' => [
                            'academy.student_notifications.view',
                            'academy.student_notifications.create',
                            'academy.student_notifications.synchronize',
                            'academy.student_notifications.mark_read',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'enrollments',
                'name' => 'Enrollments',
                'path' => '/academy/manage/enrollments',
                'description' => 'Create, review, update, and safely delete student enrollments.',
                'access_keys' => [
                    'academy.enrollment_management.view',
                ],
                'categories' => [
                    [
                        'name' => 'Enrollment records',
                        'keys' => [
                            'academy.enrollment_management.view',
                            'academy.enrollments.delete',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'admission',
                'name' => 'Admission',
                'path' => '/academy/students/admission',
                'description' => 'Admit a new student into the institute.',
                'access_keys' => [
                    'academy.students.admit',
                ],
                'access_note' => 'The current catalog combines opening this workflow and admitting a student in one permission. Enabling this page also allows admission.',
                'categories' => [
                    [
                        'name' => 'Student admission',
                        'keys' => [
                            'academy.students.admit',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'courses',
                'name' => 'Courses',
                'path' => '/academy/manage/courses',
                'description' => 'Manage course records and the stages within each course.',
                'access_keys' => [
                    'academy.courses.view',
                ],
                'categories' => [
                    [
                        'name' => 'Course records',
                        'keys' => [
                            'academy.courses.view',
                            'academy.courses.create',
                            'academy.courses.update',
                            'academy.courses.delete',
                        ],
                    ],
                    [
                        'name' => 'Course stages',
                        'keys' => [
                            'academy.course_stages.view',
                            'academy.course_stages.create',
                            'academy.course_stages.update',
                            'academy.course_stages.delete',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'batches',
                'name' => 'Batches',
                'path' => '/academy/manage/batches',
                'description' => 'Manage teaching batches and their assignments.',
                'access_keys' => [
                    'academy.batches.view',
                ],
                'categories' => [
                    [
                        'name' => 'Batch records',
                        'keys' => [
                            'academy.batches.view',
                            'academy.batches.create',
                            'academy.batches.update',
                            'academy.batches.delete',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'subjects',
                'name' => 'Modules & subjects',
                'path' => '/academy/manage/subjects',
                'description' => 'Manage the subject catalog.',
                'access_keys' => [
                    'academy.subjects.view',
                ],
                'categories' => [
                    [
                        'name' => 'Subject records',
                        'keys' => [
                            'academy.subjects.view',
                            'academy.subjects.create',
                            'academy.subjects.update',
                            'academy.subjects.delete',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'teachers',
                'name' => 'Teachers',
                'path' => '/academy/manage/teachers',
                'description' => 'Manage teacher records.',
                'access_keys' => [
                    'academy.teachers.view',
                ],
                'categories' => [
                    [
                        'name' => 'Teacher records',
                        'keys' => [
                            'academy.teachers.view',
                            'academy.teachers.create',
                            'academy.teachers.update',
                            'academy.teachers.delete',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'exams',
                'name' => 'Exam Control',
                'path' => '/academy/students/exam-control',
                'description' => 'View exam candidates, update exam status, and publish results.',
                'access_keys' => [
                    'academy.exams.view',
                ],
                'categories' => [
                    [
                        'name' => 'Exam candidates',
                        'keys' => [
                            'academy.exams.view',
                            'academy.exams.update_status',
                        ],
                    ],
                    [
                        'name' => 'Exam results',
                        'keys' => [
                            'academy.exam_results.publish',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'certificates',
                'name' => 'Certificates',
                'path' => '/academy/certificates',
                'description' => 'Manage certificates and certificate reissue requests.',
                'access_keys' => [
                    'academy.certificates.view',
                ],
                'categories' => [
                    [
                        'name' => 'Certificates',
                        'keys' => [
                            'academy.certificates.view',
                            'academy.certificates.issue',
                            'academy.certificates.print',
                            'academy.certificates.deliver',
                            'academy.certificate_templates.upload',
                            'academy.certificate_templates.update',
                            'academy.certificate_templates.replace',
                            'academy.certificate_templates.delete',
                            'academy.certificate_templates.manage_default',
                            'academy.certificate_templates.change_status',
                        ],
                    ],
                    [
                        'name' => 'Certificate reissues',
                        'keys' => [
                            'academy.certificate_reissues.request',
                            'academy.certificate_reissues.view',
                            'academy.certificate_reissues.review',
                            'academy.certificate_reissues.decide',
                            'academy.certificate_reissues.issue',
                            'academy.certificate_reissues.deliver',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'routine',
                'name' => 'Class routine',
                'path' => '/academy/class-routine',
                'description' => 'This page has no permission in the current catalog. Register its permissions before assigning access.',
                'access_keys' => [

                ],
                'categories' => [

                ],
            ],
        ],
    ],
    'finance' => [
        'name' => 'Finance',
        'pages' => [
            [
                'id' => 'student-payments',
                'name' => 'Student payment',
                'path' => '/billings/student-bill',
                'description' => 'View student payments and record tuition or other payments.',
                'access_keys' => [
                    'finance.student_payments.view',
                ],
                'categories' => [
                    [
                        'name' => 'Payment history',
                        'keys' => [
                            'finance.student_payments.view',
                        ],
                    ],
                    [
                        'name' => 'Tuition payments',
                        'keys' => [
                            'finance.student_tuition_payments.create',
                        ],
                    ],
                    [
                        'name' => 'Other student payments',
                        'keys' => [
                            'finance.student_other_payments.create',
                        ],
                    ],
                    [
                        'name' => 'Financial summary',
                        'keys' => [
                            'finance.student_financial_summary.view',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'academic-finance',
                'name' => 'Academic Finance Control',
                'path' => '/finance/academic-control',
                'description' => 'Manage student expense types, expense prices, and course fees.',
                'access_keys' => [
                    'finance.student_expense_types.view',
                    'finance.academic_fees.view',
                ],
                'categories' => [
                    [
                        'name' => 'Student expense types',
                        'keys' => [
                            'finance.student_expense_types.view',
                            'finance.student_expense_types.create',
                            'finance.student_expense_types.update',
                        ],
                    ],
                    [
                        'name' => 'Student expense prices',
                        'keys' => [
                            'finance.student_expense_prices.create',
                            'finance.student_expense_prices.update',
                            'finance.student_expense_prices.approve',
                        ],
                    ],
                    [
                        'name' => 'Academic fees',
                        'keys' => [
                            'finance.academic_fees.view',
                            'finance.academic_fees.update',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'institute-bills',
                'name' => 'Institute bill',
                'path' => '/billings/institute-billing',
                'description' => 'View institute bills, create bills, and record their payments.',
                'access_keys' => [
                    'finance.institute_bills.view',
                ],
                'categories' => [
                    [
                        'name' => 'Institute bills',
                        'keys' => [
                            'finance.institute_bills.view',
                            'finance.institute_bills.create',
                            'finance.institute_bills.update_status',
                        ],
                    ],
                    [
                        'name' => 'Bill payments',
                        'keys' => [
                            'finance.institute_bill_payments.create',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'billing-control',
                'name' => 'Institute Billing Control',
                'path' => '/finance/institute-billing-control',
                'description' => 'Manage billing categories, items, and price versions.',
                'access_keys' => [
                    'finance.institute_billing_control.view',
                ],
                'categories' => [
                    [
                        'name' => 'Billing catalog',
                        'keys' => [
                            'finance.institute_billing_control.view',
                        ],
                    ],
                    [
                        'name' => 'Billing categories',
                        'keys' => [
                            'finance.institute_billing_categories.create',
                        ],
                    ],
                    [
                        'name' => 'Billing items',
                        'keys' => [
                            'finance.institute_billing_items.create',
                        ],
                    ],
                    [
                        'name' => 'Billing prices',
                        'keys' => [
                            'finance.institute_billing_prices.create_version',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'other-income',
                'name' => 'Institute Other Bill',
                'path' => '/billings/institute-other-bill',
                'description' => 'Manage other institute income bills.',
                'access_keys' => [
                    'finance.institute_other_bills.view',
                ],
                'categories' => [
                    [
                        'name' => 'Other income bills',
                        'keys' => [
                            'finance.institute_other_bills.view',
                            'finance.institute_other_bills.create',
                            'finance.institute_other_bills.update',
                            'finance.institute_other_bills.delete',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'accounts',
                'name' => 'Financial accounts',
                'description' => 'Account permissions exist in the catalog. A dedicated page has not been added yet.',
                'access_keys' => [
                    'finance.financial_accounts.view',
                ],
                'categories' => [
                    [
                        'name' => 'Account records',
                        'keys' => [
                            'finance.financial_accounts.view',
                            'finance.financial_accounts.create',
                            'finance.financial_accounts.update',
                            'finance.financial_accounts.delete',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'student-transactions',
                'name' => 'Student transactions',
                'path' => '/report/student-revenue-report',
                'description' => 'View and export confirmed student payment transactions.',
                'access_keys' => [
                    'finance.revenue.view',
                ],
                'categories' => [
                    [
                        'name' => 'Student payment transactions',
                        'keys' => ['finance.revenue.view'],
                    ],
                ],
            ],
            [
                'id' => 'income-vs-expense',
                'name' => 'Income Vs Expense',
                'path' => '/report/income-vs-expense',
                'description' => 'Compare income with institute expenditure by month.',
                'access_keys' => [
                    'finance.revenue.view',
                    'finance.expenditure.view',
                ],
                'categories' => [
                    [
                        'name' => 'Income and expense comparison',
                        'keys' => ['finance.revenue.view', 'finance.expenditure.view'],
                    ],
                ],
            ],
            [
                'id' => 'revenue',
                'name' => 'Student revenue',
                'path' => '/report/student-revenue',
                'description' => 'View the student revenue report.',
                'access_keys' => [
                    'finance.revenue.view',
                ],
                'categories' => [
                    [
                        'name' => 'Student revenue report',
                        'keys' => ['finance.revenue.view'],
                    ],
                ],
            ],
            [
                'id' => 'expenditure',
                'name' => 'Institute expenditure',
                'path' => '/report/institute-expenditure',
                'description' => 'View the institute expenditure report.',
                'access_keys' => [
                    'finance.expenditure.view',
                ],
                'categories' => [
                    [
                        'name' => 'Institute expenditure report',
                        'keys' => ['finance.expenditure.view'],
                    ],
                ],
            ],
        ],
    ],
    'institute' => [
        'name' => 'Institute',
        'pages' => [
            [
                'id' => 'settings',
                'name' => 'Institute',
                'path' => '/settings/institute',
                'description' => 'View and update institute details and branch settings.',
                'access_keys' => [
                    'institute.settings.view',
                ],
                'categories' => [
                    [
                        'name' => 'Institute settings',
                        'keys' => [
                            'institute.settings.view',
                            'institute.settings.update',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'staff',
                'name' => 'Staff directory',
                'path' => '/stuff',
                'description' => 'Manage staff records and control access to sensitive NID documents.',
                'access_keys' => [
                    'institute.staff.view',
                ],
                'categories' => [
                    [
                        'name' => 'Staff records',
                        'keys' => [
                            'institute.staff.view',
                            'institute.staff.create',
                            'institute.staff.update',
                            'institute.staff.download_nid',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'inventory',
                'name' => 'Inventory',
                'path' => '/inventory',
                'description' => 'View inventory and manage stock items, assets, and movements.',
                'access_keys' => [
                    'institute.inventory.view',
                ],
                'categories' => [
                    [
                        'name' => 'Inventory overview',
                        'keys' => [
                            'institute.inventory.view',
                        ],
                    ],
                    [
                        'name' => 'Stock items',
                        'keys' => [
                            'institute.inventory.stocks.create',
                            'institute.inventory.stocks.move',
                        ],
                    ],
                    [
                        'name' => 'Assets',
                        'keys' => [
                            'institute.inventory.assets.create',
                            'institute.inventory.assets.move',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'class-rooms',
                'name' => 'Class rooms',
                'path' => '/institute/class-rooms',
                'description' => 'Manage branch rooms, seating, capacity, and machines.',
                'access_keys' => ['institute.class_rooms.view'],
                'categories' => [
                    [
                        'name' => 'Room records',
                        'keys' => [
                            'institute.class_rooms.view',
                            'institute.class_rooms.create',
                            'institute.class_rooms.update',
                            'institute.class_rooms.delete',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
