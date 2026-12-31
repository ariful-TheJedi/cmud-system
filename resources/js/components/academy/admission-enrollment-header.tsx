import FormSelect from '@/components/academy/form-select';
import { router } from '@inertiajs/react';
import { GraduationCap, UserRoundPlus } from 'lucide-react';

export type AdmissionEnrollmentSection = 'admission' | 'enrollment';

type AdmissionEnrollmentHeaderProps = {
    activeSection: AdmissionEnrollmentSection;
};

const sections: { id: AdmissionEnrollmentSection; label: string; href: string }[] = [
    { id: 'admission', label: 'Admission', href: '/academy/students/admission' },
    { id: 'enrollment', label: 'Enrollment', href: '/academy/students/enrollment' },
];

/** Shared heading and polished section selector for admission and enrollment. */
export default function AdmissionEnrollmentHeader({ activeSection }: AdmissionEnrollmentHeaderProps) {
    return <>
        <header className="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p className="text-xs font-bold tracking-[0.12em] text-[#008295] uppercase">Students &amp; Academy</p>
                <h1 className="mt-1 text-3xl font-semibold tracking-tight text-[#1B365D]">Admission &amp; Enrollment</h1>
                <p className="mt-2 text-sm text-slate-500">Manage student admission, course enrollment, and initial tuition payment.</p>
            </div>
        </header>

        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4">
            <div className="flex items-center gap-3">
                <span className="grid h-10 w-10 place-items-center rounded-xl bg-[#E5F3F4] text-[#008295]">
                    {activeSection === 'admission' ? <UserRoundPlus size={19} aria-hidden="true" /> : <GraduationCap size={20} aria-hidden="true" />}
                </span>
                <div>
                    <p className="text-xs font-medium text-slate-500">Current section</p>
                    <p className="text-sm font-semibold text-[#1B365D]">{activeSection === 'admission' ? 'Student admission' : 'Course enrollment'}</p>
                </div>
            </div>
            <div className="w-full sm:w-64">
                <FormSelect
                    value={activeSection}
                    onChange={(value) => {
                        const section = sections.find((item) => item.id === value);
                        if (section && section.id !== activeSection) router.visit(section.href);
                    }}
                    placeholder="Choose section"
                    options={sections.map(({ id, label }) => ({ value: id, label }))}
                />
            </div>
        </div>
    </>;
}
