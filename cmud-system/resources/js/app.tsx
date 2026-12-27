import { createInertiaApp } from '@inertiajs/react';
import NotFound from './pages/errors/404';
import Dashboard from './pages/dashboard/index';
import SecuritySettings from './pages/security/settings/security';
import SecurityProfile from './pages/security/settings/profile';
import AppearanceSettings from './pages/security/settings/appearance';
import Students from './pages/academy/students';
import StudentAdmission from './pages/academy/student-admission';
import StudentEnrollment from './pages/academy/student-enrollment';
import EnrollmentsPage from './pages/academy/enrollments';
import ExamControl from './pages/academy/students/exam-control';
import Certificates from './pages/academy/certificate/index';
import CertificateExperiment from './pages/academy/certificate/experiment';
import CertificateTemplates from './pages/academy/certificate/templates';
import CertificatePreview from './pages/academy/certificate/preview';
import CertificateDocumentPreview from './pages/academy/certificate/document-preview';
import StudentBill from './pages/billings/student-bill';
import InstituteBilling from './pages/billings/institute-billing';
import InstituteOtherBill from './pages/billings/institute-other-bill';
import StudentRevenue from './pages/finance/student-revenue';
import InstituteExpenditure from './pages/finance/institute-expenditure';
import InstituteExpenditureTransactions from './pages/finance/institute-expenditure-transactions';
import InstituteBillingControl from './pages/finance/institute-billing-control.tsx';
import IncomeVsExpense from './pages/finance/income-vs-expense';
import StudentTransactions from './pages/finance/student-transactions';
import CoursesPage from './pages/academy/management/courses';
import BatchesPage from './pages/academy/management/batches';
import SubjectsPage from './pages/academy/management/subjects';
import TeachersPage from './pages/academy/management/teachers';
import InstituteSettings from './pages/settings/institute';
import ClassRoutine from './pages/academy/class-routine';
import ClassRoutineArchive from './pages/academy/class-routine-archive';
import FinanceControl from './pages/settings/finance-control';
import StuffPage from './pages/stuff';
import Login from './pages/auth/login';
import ForgotPassword from './pages/auth/forgot-password';
import ResetPassword from './pages/auth/reset-password';
import Inventory from './pages/inventory/index';
import ClassRoomsPage from './pages/institute/class-rooms';
import UserControl from './pages/settings/user-control/index';

const appName = import.meta.env.VITE_APP_NAME || 'CMUD System';
const pages = {
    stuff: StuffPage,
    'auth/login': Login,
    'auth/forgot-password': ForgotPassword,
    'auth/reset-password': ResetPassword,
    'errors/404': NotFound,
    dashboard: Dashboard,
    'security/settings/security': SecuritySettings,
    'security/settings/profile': SecurityProfile,
    'security/settings/appearance': AppearanceSettings,
    'academy/students': Students,
    'academy/student-admission': StudentAdmission,
    'academy/student-enrollment': StudentEnrollment,
    'academy/enrollments': EnrollmentsPage,
    'academy/students/exam-control': ExamControl,
    'academy/certificates': Certificates,
    'academy/certificate/index': Certificates,
    'academy/certificate-experiment': CertificateExperiment,
    'academy/certificate/experiment': CertificateExperiment,
    'academy/certificate/templates': CertificateTemplates,
    'academy/certificate/preview': CertificatePreview,
    'academy/certificate/document-preview': CertificateDocumentPreview,
    'finance/student-revenue': StudentRevenue,
    'finance/institute-expenditure': InstituteExpenditure,
    'finance/institute-expenditure-transactions':
        InstituteExpenditureTransactions,
    'finance/academic-control': FinanceControl,
    'finance/institute-billing-control': InstituteBillingControl,
    'finance/income-vs-expense': IncomeVsExpense,
    'finance/student-transactions': StudentTransactions,
    'billings/student-bill': StudentBill,
    'billings/institute-billing': InstituteBilling,
    'billings/institute-other-bill': InstituteOtherBill,
    'academy/management/courses': CoursesPage,
    'academy/management/batches': BatchesPage,
    'academy/management/subjects': SubjectsPage,
    'academy/management/teachers': TeachersPage,
    'settings/institute': InstituteSettings,
    'academy/class-routine': ClassRoutine,
    'academy/class-routine-archive': ClassRoutineArchive,
    'settings/finance-control': FinanceControl,
    'inventory/index': Inventory,
    'institute/class-rooms': ClassRoomsPage,
    'settings/user-control/index': UserControl,
};

void createInertiaApp({
    resolve: async (name) => {
        const page = pages[name as keyof typeof pages];

        if (!page) {
            throw new Error(`Inertia page "${name}" is not registered.`);
        }

        return page;
    },
    title: (title) => (title ? `${title} - ${appName}` : appName),
    strictMode: true,
    progress: {
        color: '#4B5563',
    },
});
