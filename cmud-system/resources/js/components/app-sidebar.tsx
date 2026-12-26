import { usePage } from '@inertiajs/react';
import {
    LayoutGrid,
    ClipboardCheck,
    FileCheck2,
    Award,
    Wallet,
    CreditCard,
    ReceiptText,
    UserRoundPlus,
    Settings,
    BookOpen,
    GraduationCap,
    University,
    Layers3,
    BriefcaseBusiness,
    Building2,
    Users,
    Boxes,
    SlidersHorizontal,
    Tags,
    ClipboardList,
} from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { Auth, NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

export function AppSidebar() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const canManageAccess =
        auth.user.is_super_admin === true && auth.user.is_active === true;
    const allowedPages = new Set(auth.page_access ?? []);
    const visible = (items: NavItem[]) =>
        items.filter(
            (item) =>
                typeof item.href === 'string' && allowedPages.has(item.href),
        );
    const academyItems = visible([
        { title: 'Students', href: '/academy/students', icon: ClipboardCheck },
        {
            title: 'Admission',
            href: '/academy/students/admission',
            icon: UserRoundPlus,
        },
        {
            title: 'Enrollments',
            href: '/academy/manage/enrollments',
            icon: ClipboardList,
        },
        {
            title: 'Courses',
            href: '/academy/manage/courses',
            icon: GraduationCap,
        },
        { title: 'Batches', href: '/academy/manage/batches', icon: Layers3 },
        {
            title: 'Modules & subjects',
            href: '/academy/manage/subjects',
            icon: BookOpen,
        },
        {
            title: 'Teachers',
            href: '/academy/manage/teachers',
            icon: BriefcaseBusiness,
        },
        {
            title: 'Exam Control',
            href: '/academy/students/exam-control',
            icon: FileCheck2,
        },
        { title: 'Certificates', href: '/academy/certificates', icon: Award },
        {
            title: 'Class routine',
            href: '/academy/class-routine',
            icon: ClipboardCheck,
        },
    ]);
    const staffItems = visible([
        { title: 'Staff', href: '/stuff', icon: BriefcaseBusiness },
    ]);
    const incomeItems = visible([
        {
            title: 'Student payment',
            href: '/billings/student-bill',
            icon: CreditCard,
        },
        {
            title: 'Institute Other Bill',
            href: '/billings/institute-other-bill',
            icon: ReceiptText,
        },
        {
            title: 'Academic Finance Control',
            href: '/finance/academic-control',
            icon: SlidersHorizontal,
        },
    ]);
    const expenditureItems = visible([
        {
            title: 'Institute bill',
            href: '/billings/institute-billing',
            icon: ReceiptText,
        },
        {
            title: 'Institute Billing Control',
            href: '/finance/institute-billing-control',
            icon: Tags,
        },
    ]);
    const financeItems = visible([
        {
            title: 'Income Vs Expense',
            href: '/report/income-vs-expense',
            icon: Wallet,
        },
        {
            title: 'Student revenue',
            href: '/report/student-revenue',
            icon: CreditCard,
        },
        {
            title: 'Institute expenditure',
            href: '/report/institute-expenditure',
            icon: ReceiptText,
        },
    ]);
    const inventoryItems = visible([
        { title: 'Inventory', href: '/inventory', icon: Boxes },
    ]);
    const settingsItems = [
        { title: 'Profile', href: '/settings/profile', icon: Users },
        ...visible([
            {
                title: 'Institute',
                href: '/settings/institute',
                icon: Building2,
            },
            { title: 'Class rooms', href: '/institute/class-rooms', icon: Building2 },
        ]),
        ...(canManageAccess
            ? [
                  {
                      title: 'User Control',
                      href: '/settings/user-control',
                      icon: Users,
                  },
              ]
            : []),
    ];
    return (
        <>
            <SidebarTrigger className="fixed top-[calc(var(--app-header-height,0px)+1rem)] left-2 z-20 size-8 rounded-lg border border-slate-200 bg-white shadow-sm md:hidden print:hidden" />
            <Sidebar
                collapsible="icon"
                variant="inset"
                className="top-[var(--app-header-height,0px)] h-[calc(100svh-var(--app-header-height,0px))] 2xl:left-[calc((100vw-96rem)/2)] print:hidden"
            >
                <SidebarHeader className="flex-row items-center justify-between border-b border-slate-200 px-3 py-3 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0 dark:border-slate-800">
                    <span className="text-xs font-semibold tracking-wide text-slate-500 uppercase group-data-[collapsible=icon]:hidden">
                        Navigation
                    </span>
                    <SidebarTrigger className="shrink-0 text-slate-500" />
                </SidebarHeader>
                <SidebarContent className="py-3">
                    <NavMain items={mainNavItems} />
                    {academyItems.length > 0 && (
                        <NavMain
                            title="Academy"
                            icon={University}
                            items={academyItems}
                        />
                    )}
                    {staffItems.length > 0 && <NavMain items={staffItems} />}
                    {incomeItems.length > 0 && (
                        <NavMain
                            title="Income"
                            icon={Wallet}
                            items={incomeItems}
                        />
                    )}
                    {expenditureItems.length > 0 && (
                        <NavMain
                            title="Expenditure"
                            icon={Wallet}
                            items={expenditureItems}
                        />
                    )}
                    {financeItems.length > 0 && (
                        <NavMain
                            title="Report"
                            icon={Wallet}
                            items={financeItems}
                        />
                    )}
                    {inventoryItems.length > 0 && (
                        <NavMain items={inventoryItems} />
                    )}
                    <NavMain
                        title="Settings"
                        variant="settings"
                        icon={Settings}
                        className="mt-auto"
                        items={settingsItems}
                    />
                </SidebarContent>
            </Sidebar>
        </>
    );
}
