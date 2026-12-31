import AppLayout from '@/layouts/app-layout';
import AdmissionEnrollmentHeader from '@/components/academy/admission-enrollment-header';
import FormSelect from '@/components/academy/form-select';
import SearchableFormSelect from '@/components/academy/searchable-form-select';
import StatusMessage from '@/components/academy/status-message';
import type { Auth, BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { LoaderCircle, Plus, Trash2, UserPlus } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

type BranchOption = { id: number; name: string };
type MedicalCollegeOption = { id: number; name: string };

type Props = {
    branches: BranchOption[];
    medicalColleges: MedicalCollegeOption[];
};

type StudentIdentity = { student_code?: string; full_name?: string };

type AdmissionForm = {
    admission_branch_id: string;
    admission_date: string;
    full_name: string;
    father_name: string;
    mother_name: string;
    date_of_birth: string;
    gender: string;
    phone_numbers: string[];
    email: string;
    present_address: string;
    permanent_address: string;
    medical_college_id: string;
    medical_college_name: string;
    qualification: string;
    graduation_year: string;
    bmdc_number: string;
    is_admu: boolean;
    notes: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Academy', href: '/academy/students' },
    { title: 'Students', href: '/academy/students' },
    { title: 'Admission & Enrollment', href: '/academy/students/admission' },
];

function initialForm(): AdmissionForm {
    return {
        admission_branch_id: '', admission_date: localToday(),
        full_name: '', father_name: '', mother_name: '', date_of_birth: '', gender: '',
        phone_numbers: [''], email: '', present_address: '', permanent_address: '',
        medical_college_id: '', medical_college_name: '', qualification: '', graduation_year: '', bmdc_number: '', is_admu: false, notes: '',
    };
}

function localToday(): string {
    const today = new Date();
    return `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
}

export default function StudentAdmission({ branches, medicalColleges }: Props) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const canAdmitStudent = auth.user.is_active === true && (
        auth.user.is_super_admin === true || auth.permission_keys?.includes('academy.students.admit') === true
    );
    const [form, setForm] = useState(initialForm);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');
    const [createdStudentPhone, setCreatedStudentPhone] = useState('');
    const [createdStudentCode, setCreatedStudentCode] = useState('');
    const [successMessage, setSuccessMessage] = useState('');
    const [addingMedicalCollege, setAddingMedicalCollege] = useState(false);
    const [phoneCheck, setPhoneCheck] = useState<'idle' | 'checking' | 'available' | 'duplicate' | 'error'>('idle');
    const phoneCheckSequence = useRef(0);
    const primaryPhone = form.phone_numbers[0] ?? '';

    useEffect(() => {
        const sequence = ++phoneCheckSequence.current;
        if (!/^01[3-9][0-9]{8}$/.test(primaryPhone)) {
            setPhoneCheck('idle');
            return;
        }

        setPhoneCheck('checking');
        const timer = window.setTimeout(async () => {
            try {
                const response = await fetch(`/api/v1/students/admissions/check-phone?phone=${encodeURIComponent(primaryPhone)}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                if (!response.ok) throw new Error('Phone check failed');
                const result = await response.json() as { available: boolean };
                if (phoneCheckSequence.current === sequence) setPhoneCheck(result.available ? 'available' : 'duplicate');
            } catch {
                if (phoneCheckSequence.current === sequence) setPhoneCheck('error');
            }
        }, 400);

        return () => window.clearTimeout(timer);
    }, [primaryPhone]);

    function update<K extends keyof AdmissionForm>(field: K, value: AdmissionForm[K]) {
        setForm((current) => ({ ...current, [field]: value }));
        setErrors((current) => ({ ...current, [field]: '' }));
        setRequestError('');
        setCreatedStudentPhone('');
        setCreatedStudentCode('');
        setSuccessMessage('');
    }

    function updatePhoneNumber(index: number, value: string) {
        // Keep phone inputs numeric while still relying on server validation as the authority.
        const digitsOnly = value.replace(/\D/g, '').slice(0, 11);
        setForm((current) => ({
            ...current,
            phone_numbers: current.phone_numbers.map((phone, phoneIndex) => phoneIndex === index ? digitsOnly : phone),
        }));
        setErrors((current) => ({ ...current, phone_numbers: '', [`phone_numbers.${index}`]: '' }));
        setRequestError('');
        setCreatedStudentPhone('');
        setCreatedStudentCode('');
        setSuccessMessage('');
    }

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setErrors({});
        setRequestError('');
        setCreatedStudentPhone('');
        setCreatedStudentCode('');
        setSuccessMessage('');

        setSubmitting(true);

        const payload = {
            admission_branch_id: Number(form.admission_branch_id),
            admission_date: form.admission_date || null,
            full_name: form.full_name.trim(),
            phone_numbers: form.phone_numbers.map((phone) => phone.trim()).filter(Boolean),
            medical_college_id: !addingMedicalCollege && form.medical_college_id ? Number(form.medical_college_id) : null,
            medical_college_name: addingMedicalCollege ? form.medical_college_name.trim() || null : null,
            graduation_year: form.graduation_year ? Number(form.graduation_year) : null,
            date_of_birth: form.date_of_birth || null,
            father_name: form.father_name || null,
            mother_name: form.mother_name || null,
            gender: form.gender || null,
            email: form.email || null,
            present_address: form.present_address || null,
            permanent_address: form.permanent_address || null,
            qualification: form.qualification || null,
            bmdc_number: form.bmdc_number || null,
            is_admu: form.is_admu,
            notes: form.notes || null,
        };

        try {
            const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
            const response = await fetch('/academy/students/admissions', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });
            const result = await response.json().catch(() => null) as {
                status?: 'success' | 'failure';
                data?: {
                    student?: StudentIdentity;
                };
                message?: string;
                errors?: Record<string, string[]>;
            } | null;

            if (!response.ok) {
                if (response.status === 422 && result?.errors) {
                    setErrors(Object.fromEntries(Object.entries(result.errors).map(([key, messages]) => [key, messages[0] ?? 'Invalid value.'])));
                    setRequestError(result?.message ?? 'Please correct the highlighted fields and try again.');
                } else if (response.status === 401 || response.status === 403) {
                    setRequestError(result?.message ?? 'You are not authorized to submit an admission.');
                } else {
                    setRequestError(result?.message ?? 'The admission could not be submitted. Please try again.');
                }
                return;
            }

            if (!result?.data?.student) {
                setRequestError('The server response did not include the created student. Please check the student list before retrying.');
                return;
            }

            setCreatedStudentPhone(form.phone_numbers[0]?.trim() ?? '');
            setCreatedStudentCode(result.data.student.student_code ?? '');
            setSuccessMessage(result.message ?? 'Student admitted successfully.');
            setForm(initialForm());
            setAddingMedicalCollege(false);
        } catch {
            setRequestError('Could not reach the admission service. Check your connection and try again.');
        } finally {
            setSubmitting(false);
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Admission & Enrollment | CMUD Academy" />
            <main className="min-h-screen bg-[#F8F9FA] px-4 py-6 text-[#2C3E50] sm:px-7 lg:px-10">
                <div className="mx-auto max-w-5xl space-y-6">
                    <AdmissionEnrollmentHeader activeSection="admission" />

                    <form onSubmit={submit} noValidate className="space-y-6">
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                            <SectionHeading title="Admission details" description="Choose the student's admission branch and admission date." />
                            <div className="mt-6 grid gap-5 sm:grid-cols-2">
                                <SelectField label="Admission branch" name="admission_branch_id" value={form.admission_branch_id} required error={errors.admission_branch_id} onChange={(value) => update('admission_branch_id', value)} placeholder="Select branch" options={branches.map((branch) => ({ value: String(branch.id), label: branch.name }))} />
                                <InputField label="Admission date" name="admission_date" type="date" value={form.admission_date} error={errors.admission_date} onChange={(value) => update('admission_date', value)} />
                            </div>
                        </section>

                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                            <SectionHeading title="Student information" description="Enter the student's contact and personal information." />
                            <div className="mt-6 grid gap-5 sm:grid-cols-2">
                                <InputField label="Full name" name="full_name" value={form.full_name} required error={errors.full_name} onChange={(value) => update('full_name', value)} />
                                <div className="sm:col-span-2">
                                    <p className="mb-1.5 text-xs font-semibold text-slate-600">Phone number<span className="ml-1 text-rose-500">*</span></p>
                                    <div className="space-y-3">
                                        {form.phone_numbers.map((phone, index) => <div key={index} className="flex items-start gap-2">
                                            <div className="flex-1"><input id={`phone-number-${index}`} type="tel" inputMode="numeric" pattern="01[3-9][0-9]{8}" maxLength={11} value={phone} required={index === 0} onChange={(event) => updatePhoneNumber(index, event.target.value)} aria-label={`Phone number ${index + 1}`} aria-invalid={Boolean(errors[`phone_numbers.${index}`] || (index === 0 && errors.phone_numbers) || (index === 0 && phoneCheck === 'duplicate'))} placeholder="01XXXXXXXXX (no +88)" className={`h-11 w-full rounded-xl border bg-white px-3 text-sm outline-none transition focus:border-[#008295] focus:ring-3 focus:ring-[#008295]/10 ${errors[`phone_numbers.${index}`] || (index === 0 && errors.phone_numbers) || (index === 0 && phoneCheck === 'duplicate') ? 'border-rose-300' : 'border-slate-200'}`} />
                                                {(errors[`phone_numbers.${index}`] || (index === 0 && errors.phone_numbers)) && <p className="mt-1 text-xs text-rose-600">{errors[`phone_numbers.${index}`] || errors.phone_numbers}</p>}
                                                {index === 0 && phoneCheck === 'checking' && <p className="mt-1 text-xs text-slate-500">Checking phone number…</p>}
                                                {index === 0 && phoneCheck === 'available' && <p className="mt-1 text-xs text-emerald-600">Phone number is available.</p>}
                                                {index === 0 && phoneCheck === 'duplicate' && <p className="mt-1 text-xs text-rose-600">This phone number is already assigned to another student.</p>}
                                                {index === 0 && phoneCheck === 'error' && <p className="mt-1 text-xs text-amber-700">Could not check the phone number right now. It will still be checked when you submit.</p>}
                                            </div>
                                            <button type="button" onClick={() => setForm((current) => ({ ...current, phone_numbers: current.phone_numbers.filter((_, phoneIndex) => phoneIndex !== index) }))} disabled={form.phone_numbers.length === 1} aria-label={`Remove phone number ${index + 1}`} className="grid h-11 w-10 place-items-center rounded-xl border border-slate-200 text-slate-400 hover:bg-slate-50 disabled:opacity-40"><Trash2 size={15} /></button>
                                        </div>)}
                                    </div>
                                    <p className="mt-2 text-xs text-slate-500">Enter up to two 11-digit local mobile numbers beginning with 01. Do not include the +88 country code. Each phone number must be unused by other students. The first number determines the student ID: stu followed by that number.</p>
                                    {form.phone_numbers.length < 2 && <button type="button" onClick={() => setForm((current) => ({ ...current, phone_numbers: [...current.phone_numbers, ''] }))} className="mt-3 inline-flex items-center gap-1.5 text-xs font-semibold text-[#008295] hover:underline"><Plus size={14} /> Add another phone</button>}
                                    {errors.phone_numbers && !form.phone_numbers.length && <p className="mt-1 text-xs text-rose-600">{errors.phone_numbers}</p>}
                                </div>
                                <InputField label="Father's name" name="father_name" value={form.father_name} error={errors.father_name} onChange={(value) => update('father_name', value)} />
                                <InputField label="Mother's name" name="mother_name" value={form.mother_name} error={errors.mother_name} onChange={(value) => update('mother_name', value)} />
                                <InputField label="Date of birth" name="date_of_birth" type="date" value={form.date_of_birth} error={errors.date_of_birth} onChange={(value) => update('date_of_birth', value)} />
                                <SelectField label="Gender" name="gender" value={form.gender} error={errors.gender} onChange={(value) => update('gender', value)} placeholder="Select gender" options={[{ value: 'female', label: 'Female' }, { value: 'male', label: 'Male' }, { value: 'other', label: 'Other' }]} />
                                <InputField label="Email" name="email" type="email" value={form.email} error={errors.email} onChange={(value) => update('email', value)} />
                                <TextField label="Present address" name="present_address" value={form.present_address} error={errors.present_address} onChange={(value) => update('present_address', value)} />
                                <TextField label="Permanent address" name="permanent_address" value={form.permanent_address} error={errors.permanent_address} onChange={(value) => update('permanent_address', value)} />
                            </div>
                        </section>

                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                            <SectionHeading title="Qualification" description="Record professional education and registration details." />
                            <div className="mt-6 grid gap-5 sm:grid-cols-2">
                                <InputField label="Qualification" name="qualification" value={form.qualification} error={errors.qualification} onChange={(value) => update('qualification', value)} />
                                <InputField label="Graduation year" name="graduation_year" type="number" min="1900" max="2100" value={form.graduation_year} error={errors.graduation_year} onChange={(value) => update('graduation_year', value)} />
                                <InputField label="BMDC number" name="bmdc_number" value={form.bmdc_number} error={errors.bmdc_number} onChange={(value) => update('bmdc_number', value)} />
                                <label className="flex min-h-11 items-center gap-3 rounded-xl border border-slate-200 px-3 text-sm text-slate-700">
                                    <input type="checkbox" checked={form.is_admu} onChange={(event) => update('is_admu', event.target.checked)} className="h-4 w-4 rounded border-slate-300 accent-[#008295]" />
                                    <span>ADMU</span>
                                </label>
                                <div>
                                    <FieldLabel label="Medical college" htmlFor={addingMedicalCollege ? 'medical_college_name' : 'medical_college_id'} />
                                    {addingMedicalCollege ? (
                                        <div className="space-y-2">
                                            <input
                                                id="medical_college_name"
                                                required
                                                value={form.medical_college_name}
                                                maxLength={255}
                                                onChange={(event) => update('medical_college_name', event.target.value)}
                                                aria-invalid={Boolean(errors.medical_college_name)}
                                                placeholder="Enter medical college name"
                                                className={`h-11 w-full rounded-xl border bg-white px-3 text-sm outline-none transition focus:border-[#008295] focus:ring-3 focus:ring-[#008295]/10 ${errors.medical_college_name ? 'border-rose-300' : 'border-slate-200'}`}
                                            />
                                            {errors.medical_college_name && <p className="text-xs text-rose-600">{errors.medical_college_name}</p>}
                                            <button type="button" onClick={() => { setAddingMedicalCollege(false); update('medical_college_name', ''); }} className="text-xs font-semibold text-[#008295] hover:underline">Choose from listed colleges</button>
                                        </div>
                                    ) : (
                                        <div className="space-y-2">
                                            <SearchableFormSelect
                                                value={form.medical_college_id}
                                                onChange={(value) => update('medical_college_id', value)}
                                                options={medicalColleges.map((college) => ({ value: String(college.id), label: college.name }))}
                                                placeholder="Search or select a college (optional)"
                                                searchPlaceholder="Search medical colleges..."
                                                emptyMessage="No listed college matches your search."
                                                invalid={Boolean(errors.medical_college_id)}
                                                onAddCustom={(name) => {
                                                    update('medical_college_id', '');
                                                    update('medical_college_name', name);
                                                    setAddingMedicalCollege(true);
                                                }}
                                            />
                                            {errors.medical_college_id && <p className="text-xs text-rose-600">{errors.medical_college_id}</p>}
                                            <button type="button" onClick={() => { setAddingMedicalCollege(true); update('medical_college_id', ''); }} className="w-full rounded-lg border border-dashed border-[#008295]/40 bg-[#E5F3F4]/50 px-3 py-2.5 text-left text-xs font-semibold text-[#006B78] hover:bg-[#E5F3F4]">College not listed? Click here to add it</button>
                                        </div>
                                    )}
                                </div>
                                <TextField label="Notes" name="notes" value={form.notes} error={errors.notes} onChange={(value) => update('notes', value)} />
                            </div>
                        </section>

                        <div className="flex flex-wrap items-center justify-end gap-3 pb-6">
                            <Link href="/academy/students" className="rounded-xl px-4 py-3 text-sm font-semibold text-slate-600 hover:bg-slate-100">Cancel</Link>
                            {canAdmitStudent && <button type="submit" disabled={submitting} className="inline-flex h-11 items-center gap-2 rounded-xl bg-[#1B365D] px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#254878] disabled:cursor-not-allowed disabled:opacity-60">
                                {submitting ? <LoaderCircle size={16} className="animate-spin" /> : <UserPlus size={16} />}
                                {submitting ? 'Submitting…' : 'Submit'}
                            </button>}
                        </div>
                    </form>
                    {createdStudentPhone && <StatusMessage variant="success" title={successMessage || 'Student admitted successfully.'}><div className="flex flex-wrap items-center justify-between gap-3"><span>Phone: <strong className="font-mono">{createdStudentPhone}</strong></span><Link href="/academy/students" className="font-semibold underline">View student list</Link></div></StatusMessage>}
                    {requestError && <StatusMessage variant="error">{requestError}</StatusMessage>}
                </div>
            </main>
        </AppLayout>
    );
}

function SectionHeading({ title, description }: { title: string; description: string }) {
    return <div><h2 className="text-base font-semibold text-[#1B365D]">{title}</h2><p className="mt-1 text-xs text-slate-500">{description}</p></div>;
}

function FieldLabel({ label, required, htmlFor }: { label: string; required?: boolean; htmlFor: string }) {
    return <label htmlFor={htmlFor} className="mb-1.5 block text-xs font-semibold text-slate-600">{label}{required && <span className="ml-1 text-rose-500">*</span>}</label>;
}

function InputField({ label, name, value, type = 'text', required, error, onChange, min, max, step }: { label: string; name: string; value: string; type?: string; required?: boolean; error?: string; onChange: (value: string) => void; min?: string; max?: string; step?: string }) {
    return <div><FieldLabel label={label} required={required} htmlFor={name} /><input id={name} name={name} type={type} value={value} required={required} min={min} max={max} step={step} onChange={(event) => onChange(event.target.value)} aria-invalid={Boolean(error)} className={`h-11 w-full rounded-xl border bg-white px-3 text-sm outline-none transition focus:border-[#008295] focus:ring-3 focus:ring-[#008295]/10 ${error ? 'border-rose-300' : 'border-slate-200'}`} />{error && <p className="mt-1 text-xs text-rose-600">{error}</p>}</div>;
}

function TextField({ label, name, value, required, error, onChange }: { label: string; name: string; value: string; required?: boolean; error?: string; onChange: (value: string) => void }) {
    return <div><FieldLabel label={label} required={required} htmlFor={name} /><textarea id={name} name={name} value={value} required={required} rows={3} onChange={(event) => onChange(event.target.value)} aria-invalid={Boolean(error)} className={`w-full resize-y rounded-xl border bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#008295] focus:ring-3 focus:ring-[#008295]/10 ${error ? 'border-rose-300' : 'border-slate-200'}`} />{error && <p className="mt-1 text-xs text-rose-600">{error}</p>}</div>;
}

function SelectField({ label, name, value, required, error, disabled, onChange, options, placeholder }: { label: string; name: string; value: string; required?: boolean; error?: string; disabled?: boolean; onChange: (value: string) => void; options: { value: string; label: string }[]; placeholder: string }) {
    return <div><FieldLabel label={label} required={required} htmlFor={name} /><div className="mt-1.5"><FormSelect value={value} required={required} disabled={disabled} invalid={Boolean(error)} onChange={onChange} options={options} placeholder={placeholder} /></div>{error && <p className="mt-1 text-xs text-rose-600">{error}</p>}</div>;
}

