import type { Module } from './demo-data';
import catalog from './permission-catalog.json';

import type {
    PermissionCategory,
    PermissionPage,
} from '@/components/user-access/permission-types';
export type {
    PermissionCategory,
    PermissionPage,
} from '@/components/user-access/permission-types';
function category(
    name: string,
    prefix: string,
    actions?: string[],
): PermissionCategory {
    return {
        name,
        keys: catalog
            .filter(
                ({ key }) =>
                    key.split('.').slice(0, -1).join('.') === prefix &&
                    (!actions || actions.includes(key.split('.').at(-1)!)),
            )
            .map(({ key }) => key),
    };
}

// UI mappings for this prototype. Page access reuses catalog keys; it is not a new grant table.
export const permissionPages: Record<Module, PermissionPage[]> = {
    academy: [
        {
            id: 'students',
            name: 'Students',
            path: '/academy/students',
            description:
                'Student records and their related enrollment, progress, and communication screens.',
            accessKeys: ['academy.students.view'],
            categories: [
                category('Student records', 'academy.students', [
                    'view',
                    'update',
                ]),
                category('Enrollments', 'academy.enrollments'),
                category('Academic progress', 'academy.academic_progress'),
                category('Academic exceptions', 'academy.academic_exceptions'),
                category(
                    'Student communications',
                    'academy.student_communications',
                ),
                category(
                    'Communication groups',
                    'academy.communication_groups',
                ),
                category('Notifications', 'academy.student_notifications'),
            ],
        },
        {
            id: 'admission',
            name: 'Admission',
            path: '/academy/students/admission',
            description: 'Admit a new student into the institute.',
            accessKeys: ['academy.students.admit'],
            accessNote:
                'The current catalog combines opening this workflow and admitting a student in one permission. Enabling this page also allows admission.',
            categories: [
                category('Student admission', 'academy.students', ['admit']),
            ],
        },
        {
            id: 'courses',
            name: 'Courses',
            path: '/academy/manage/courses',
            description:
                'Manage course records and the stages within each course.',
            accessKeys: ['academy.courses.view'],
            categories: [
                category('Course records', 'academy.courses'),
                category('Course stages', 'academy.course_stages'),
            ],
        },
        {
            id: 'batches',
            name: 'Batches',
            path: '/academy/manage/batches',
            description: 'Manage teaching batches and their assignments.',
            accessKeys: ['academy.batches.view'],
            categories: [category('Batch records', 'academy.batches')],
        },
        {
            id: 'subjects',
            name: 'Modules & subjects',
            path: '/academy/manage/subjects',
            description: 'Manage the subject catalog.',
            accessKeys: ['academy.subjects.view'],
            categories: [category('Subject records', 'academy.subjects')],
        },
        {
            id: 'teachers',
            name: 'Teachers',
            path: '/academy/manage/teachers',
            description: 'Manage teacher records.',
            accessKeys: ['academy.teachers.view'],
            categories: [category('Teacher records', 'academy.teachers')],
        },
        {
            id: 'exams',
            name: 'Exam Control',
            path: '/academy/students/exam-control',
            description:
                'View exam candidates, update exam status, and publish results.',
            accessKeys: ['academy.exams.view'],
            categories: [
                category('Exam candidates', 'academy.exams'),
                category('Exam results', 'academy.exam_results'),
            ],
        },
        {
            id: 'certificates',
            name: 'Certificates',
            path: '/academy/certificates',
            description:
                'Manage certificates and certificate reissue requests.',
            accessKeys: ['academy.certificates.view'],
            categories: [
                category('Certificates', 'academy.certificates'),
                category(
                    'Certificate reissues',
                    'academy.certificate_reissues',
                ),
            ],
        },
        {
            id: 'routine',
            name: 'Class routine',
            path: '/academy/class-routine',
            description:
                'This page has no permission in the current catalog. Register its permissions before assigning access.',
            accessKeys: [],
            categories: [],
        },
    ],
    finance: [
        {
            id: 'student-payments',
            name: 'Student payment',
            path: '/billings/student-bill',
            description:
                'View student payments and record tuition or other payments.',
            accessKeys: ['finance.student_payments.view'],
            categories: [
                category('Payment history', 'finance.student_payments'),
                category(
                    'Tuition payments',
                    'finance.student_tuition_payments',
                ),
                category(
                    'Other student payments',
                    'finance.student_other_payments',
                ),
                category(
                    'Financial summary',
                    'finance.student_financial_summary',
                ),
            ],
        },
        {
            id: 'academic-finance',
            name: 'Academic Finance Control',
            path: '/finance/academic-control',
            description:
                'Manage student expense types, expense prices, and course fees.',
            accessKeys: [
                'finance.student_expense_types.view',
                'finance.academic_fees.view',
            ],
            categories: [
                category(
                    'Student expense types',
                    'finance.student_expense_types',
                ),
                category(
                    'Student expense prices',
                    'finance.student_expense_prices',
                ),
                category('Academic fees', 'finance.academic_fees'),
            ],
        },
        {
            id: 'institute-bills',
            name: 'Institute bill',
            path: '/billings/institute-billing',
            description:
                'View institute bills, create bills, and record their payments.',
            accessKeys: ['finance.institute_bills.view'],
            categories: [
                category('Institute bills', 'finance.institute_bills'),
                category('Bill payments', 'finance.institute_bill_payments'),
            ],
        },
        {
            id: 'billing-control',
            name: 'Institute Billing Control',
            path: '/finance/institute-billing-control',
            description:
                'Manage billing categories, items, and price versions.',
            accessKeys: ['finance.institute_billing_control.view'],
            categories: [
                category(
                    'Billing catalog',
                    'finance.institute_billing_control',
                ),
                category(
                    'Billing categories',
                    'finance.institute_billing_categories',
                ),
                category('Billing items', 'finance.institute_billing_items'),
                category('Billing prices', 'finance.institute_billing_prices'),
            ],
        },
        {
            id: 'other-income',
            name: 'Institute Other Bill',
            path: '/billings/institute-other-bill',
            description: 'Manage other institute income bills.',
            accessKeys: ['finance.institute_other_bills.view'],
            categories: [
                category('Other income bills', 'finance.institute_other_bills'),
            ],
        },
        {
            id: 'accounts',
            name: 'Financial accounts',
            description:
                'Account permissions exist in the catalog. A dedicated page has not been added yet.',
            accessKeys: ['finance.financial_accounts.view'],
            categories: [
                category('Account records', 'finance.financial_accounts'),
            ],
        },
        {
            id: 'student-transactions',
            name: 'Student transactions',
            path: '/report/student-revenue-report',
            description:
                'View and export confirmed student payment transactions.',
            accessKeys: ['finance.revenue.view'],
            categories: [
                category('Student payment transactions', 'finance.revenue'),
            ],
        },
        {
            id: 'income-vs-expense',
            name: 'Income Vs Expense',
            path: '/report/income-vs-expense',
            description: 'Compare income with institute expenditure by month.',
            accessKeys: ['finance.revenue.view', 'finance.expenditure.view'],
            categories: [
                {
                    name: 'Income and expense comparison',
                    keys: ['finance.revenue.view', 'finance.expenditure.view'],
                },
            ],
        },
        {
            id: 'revenue',
            name: 'Student revenue',
            path: '/report/student-revenue',
            description: 'View the student revenue report.',
            accessKeys: ['finance.revenue.view'],
            categories: [category('Student revenue report', 'finance.revenue')],
        },
        {
            id: 'expenditure',
            name: 'Institute expenditure',
            path: '/report/institute-expenditure',
            description: 'View the institute expenditure report.',
            accessKeys: ['finance.expenditure.view'],
            categories: [
                category('Institute expenditure report', 'finance.expenditure'),
            ],
        },
    ],
    institute: [
        {
            id: 'settings',
            name: 'Institute',
            path: '/settings/institute',
            description:
                'View and update institute details and branch settings.',
            accessKeys: ['institute.settings.view'],
            categories: [category('Institute settings', 'institute.settings')],
        },
        {
            id: 'staff',
            name: 'Staff directory',
            path: '/stuff',
            description:
                'Manage staff records and control access to sensitive NID documents.',
            accessKeys: ['institute.staff.view'],
            categories: [category('Staff records', 'institute.staff')],
        },
        {
            id: 'inventory',
            name: 'Inventory',
            path: '/inventory',
            description:
                'View inventory and manage stock items, assets, and movements.',
            accessKeys: ['institute.inventory.view'],
            categories: [
                category('Inventory overview', 'institute.inventory'),
                category('Stock items', 'institute.inventory.stocks'),
                category('Assets', 'institute.inventory.assets'),
            ],
        },
        {
            id: 'class-rooms',
            name: 'Class rooms',
            path: '/institute/class-rooms',
            description: 'Manage branch rooms, seating, capacity, and machines.',
            accessKeys: ['institute.class_rooms.view'],
            categories: [category('Room records', 'institute.class_rooms')],
        },
    ],
};

export {
    pageKeys,
    canOpenPage,
    setPageAccess,
    setPageActions,
} from '@/components/user-access/permission-types';
