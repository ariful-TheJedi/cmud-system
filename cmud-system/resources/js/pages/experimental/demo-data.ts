import catalog from './permission-catalog.json';

export type Account = {
    id: number;
    name: string;
    email: string;
    designation: string;
    active: boolean;
    scope: 'assigned' | 'all';
    branches: string[];
    permissions: string[];
};

export type Module = 'dashboard' | 'academy' | 'finance' | 'institute';
export const branches = ['Dhaka', 'Chattogram', 'Sylhet', 'Rajshahi'];
const viewPermissions = catalog
    .filter(({ key }) => key.endsWith('.view'))
    .map(({ key }) => key);

// Fictional accounts keep the prototype independent of user-management APIs.
export const initialAccounts: Account[] = [
    {
        id: 1,
        name: 'Nusrat Rahman',
        email: 'nusrat@example.test',
        designation: 'Academic coordinator',
        active: true,
        scope: 'assigned',
        branches: ['Dhaka', 'Sylhet'],
        permissions: [
            ...viewPermissions.filter((key) => key.startsWith('academy.')),
            'academy.students.admit',
            'academy.enrollments.create',
        ],
    },
    {
        id: 2,
        name: 'Farhan Ahmed',
        email: 'farhan@example.test',
        designation: 'Accounts officer',
        active: true,
        scope: 'assigned',
        branches: ['Dhaka'],
        permissions: [
            'finance.student_payments.view',
            'finance.student_tuition_payments.create',
            'finance.student_financial_summary.view',
        ],
    },
    {
        id: 3,
        name: 'Samira Akter',
        email: 'samira@example.test',
        designation: 'Operations manager',
        active: true,
        scope: 'all',
        branches: [],
        permissions: viewPermissions,
    },
    {
        id: 4,
        name: 'Rafiul Hasan',
        email: 'rafiul@example.test',
        designation: 'Branch assistant',
        active: false,
        scope: 'assigned',
        branches: ['Chattogram'],
        permissions: ['academy.students.view', 'academy.courses.view'],
    },
];

export const resourceName = (key: string) =>
    key.split('.').slice(1, -1).join('.');
export const humanize = (value: string) =>
    value
        .replaceAll('_', ' ')
        .replaceAll('.', ' ')
        .replace(/^\w/, (letter) => letter.toUpperCase());
export const initials = (name: string) =>
    name
        .split(' ')
        .filter(Boolean)
        .map((part) => part[0])
        .slice(0, 2)
        .join('');
export const sameAccess = (a: Account, b: Account) =>
    a.designation === b.designation &&
    a.scope === b.scope &&
    JSON.stringify([...a.branches].sort()) ===
        JSON.stringify([...b.branches].sort()) &&
    JSON.stringify([...a.permissions].sort()) ===
        JSON.stringify([...b.permissions].sort());
export const needsSetup = (user: Account) =>
    user.active &&
    (user.permissions.length === 0 ||
        (user.scope === 'assigned' && user.branches.length === 0));
