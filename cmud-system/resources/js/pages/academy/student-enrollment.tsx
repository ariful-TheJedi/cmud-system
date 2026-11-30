import AppLayout from '@/layouts/app-layout';
import AdmissionEnrollmentHeader from '@/components/academy/admission-enrollment-header';
import FormSelect from '@/components/academy/form-select';
import SearchableFormSelect from '@/components/academy/searchable-form-select';
import StatusMessage from '@/components/academy/status-message';
import { useApi, ApiRequestError } from '@/hooks/use-api';
import type { BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CreditCard, LoaderCircle, UserRoundPlus } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react';

type FeeVersion = { id: number; branch_id: number | null; amount: string; effective_from: string; effective_to: string | null; status: string; version_number: number };
type CourseOption = { id: number; institute_id: number; name: string; price_versions: FeeVersion[]; branches: Array<{ id: number; name: string }> };
type BatchOption = { id: number; course_id: number; branch_id: number; name: string; admission_opens_on: string | null; admission_closes_on: string | null; starts_on: string; status: string; course: CourseOption };
type PaymentMethodOption = { id: number; institute_id: number; code: string; name: string; requires_transaction_reference: boolean; requires_sender_phone: boolean };
type Props = { branches: { id: number; institute_id: number; name: string }[]; courses: CourseOption[]; batches: BatchOption[]; paymentMethods: PaymentMethodOption[] };
type StudentLookup = { student_code: string; full_name: string; status: string; institute_id: number; eligible_for_enrollment: boolean; admission_branch: { id: number; name: string; institute_id: number } | null };
type CreatedEnrollment = { id: number; enrollment_code: string; status: string };
type CreatedPayment = { payment_number: string; status: string; enrollment_status: string };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Academy', href: '/academy/students' },
    { title: 'Students', href: '/academy/students' },
    { title: 'Admission & Enrollment', href: '/academy/students/admission' },
    { title: 'Enrollment', href: '/academy/students/enrollment' },
];

export default function StudentEnrollment({ branches: _branches, courses, batches, paymentMethods }: Props) {
    return <AppLayout breadcrumbs={breadcrumbs}>
        <Head title="Admission & Enrollment | CMUD Academy" />
        <main className="min-h-screen bg-[#F8F9FA] px-4 py-6 text-[#2C3E50] sm:px-7 lg:px-10">
            <div className="mx-auto max-w-5xl space-y-6">
                <AdmissionEnrollmentHeader activeSection="enrollment" />
                <StudentEnrollmentForm courses={courses} batches={batches} paymentMethods={paymentMethods} />
            </div>
        </main>
    </AppLayout>;
}

function today(): string {
    const date = new Date();
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function priceFor(course: CourseOption | undefined, branchId: number, date: string): FeeVersion | null {
    if (!course) return null;
    const valid = course.price_versions.filter((item) => item.status === 'approved' && item.effective_from <= date && (!item.effective_to || item.effective_to >= date));
    const sortNewest = (items: FeeVersion[]) => [...items].sort((a, b) => b.effective_from.localeCompare(a.effective_from) || b.version_number - a.version_number);
    return sortNewest(valid.filter((item) => item.branch_id === branchId))[0] ?? sortNewest(valid.filter((item) => item.branch_id === null))[0] ?? null;
}

function money(amount: string | number): string {
    return new Intl.NumberFormat('en-BD', { style: 'currency', currency: 'BDT', maximumFractionDigits: 2 }).format(Number(amount));
}

function isWithinAdmissionWindow(batch: BatchOption, date: string): boolean {
    return (!batch.admission_opens_on || date >= batch.admission_opens_on)
        && (!batch.admission_closes_on || date <= batch.admission_closes_on);
}

export function StudentEnrollmentForm({ courses, batches, paymentMethods }: Pick<Props, 'courses' | 'batches' | 'paymentMethods'>) {
    const { request } = useApi();
    const [studentCode, setStudentCode] = useState('');
    const [studentLookup, setStudentLookup] = useState<{ state: 'idle' | 'checking' | 'found' | 'missing' | 'unavailable'; student?: StudentLookup }>({ state: 'idle' });
    const [courseId, setCourseId] = useState('');
    const [batchId, setBatchId] = useState('');
    const [enrollmentDate, setEnrollmentDate] = useState(today);
    const [agreedCourseFee, setAgreedCourseFee] = useState('');
    const [adjustmentReason, setAdjustmentReason] = useState('');
    const [paymentDate, setPaymentDate] = useState(today);
    const [paymentMethodId, setPaymentMethodId] = useState('');
    const [amount, setAmount] = useState('');
    const [transactionReference, setTransactionReference] = useState('');
    const [payerPhone, setPayerPhone] = useState('');
    const [bkashSelected, setBkashSelected] = useState(true);
    const [paymentNotice, setPaymentNotice] = useState('');
    const [paymentRemarks, setPaymentRemarks] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [pendingEnrollment, setPendingEnrollment] = useState<{ enrollment: CreatedEnrollment; studentCode: string } | null>(null);
    const [success, setSuccess] = useState<{ enrollment: CreatedEnrollment; payment: CreatedPayment } | null>(null);

    useEffect(() => {
        const code = studentCode.trim();
        if (!code || pendingEnrollment) {
            if (!code && !pendingEnrollment) setStudentLookup({ state: 'idle' });
            return;
        }

        const controller = new AbortController();
        setStudentLookup({ state: 'checking' });
        const timeout = window.setTimeout(() => {
            void request<{ data: StudentLookup }>(`/students/${encodeURIComponent(code)}/enrollment-lookup`, { signal: controller.signal })
                .then((response) => setStudentLookup({ state: 'found', student: response.data.data }))
                .catch((caught) => {
                    if (controller.signal.aborted) return;
                    setStudentLookup({ state: caught instanceof ApiRequestError && caught.status === 404 ? 'missing' : 'unavailable' });
                });
        }, 400);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [studentCode, pendingEnrollment, request]);

    const branchId = String(studentLookup.student?.admission_branch?.id ?? '');
    const branch = studentLookup.student?.admission_branch ?? null;
    const branchCourses = courses.filter((item) => item.institute_id === Number(branch?.institute_id) && item.branches.some((assignedBranch) => assignedBranch.id === Number(branchId)));
    const eligibleBatches = batches.filter((item) => item.branch_id === Number(branchId));
    const courseBatches = eligibleBatches.filter((item) => item.course_id === Number(courseId));
    const selectedBatch = courseBatches.find((item) => String(item.id) === batchId);
    const selectedBatchAllowsDate = selectedBatch ? isWithinAdmissionWindow(selectedBatch, enrollmentDate) : false;
    const price = priceFor(branchCourses.find((item) => item.id === Number(courseId)), Number(branchId), enrollmentDate);
    const agreedFee = Number(agreedCourseFee || 0);
    const tuitionAdjustment = Math.max(0, Number((Number(price?.amount ?? 0) - agreedFee).toFixed(2)));
    const method = paymentMethods.find((item) => String(item.id) === paymentMethodId);
    const isMobileBanking = method?.code.toLowerCase().endsWith('mobile_banking') === true;
    const requiresReference = method?.requires_transaction_reference === true || isMobileBanking;
    const requiresPhone = method?.requires_sender_phone === true || isMobileBanking;

    // Prefill the actual course fee; staff can replace it with the final agreed total.
    useEffect(() => {
        const fee = price ? Number(price.amount).toFixed(2) : '';
        setAgreedCourseFee(fee);
        setAmount(fee);
    }, [price?.id, price?.amount]);

    function paymentPayload(enrollment: CreatedEnrollment, code: string) {
        return {
            student_id: code,
            enrollment_id: enrollment.id,
            amount: Number(amount),
            // The payment field is date-only; midnight keeps today's date before the current time.
            paid_at: paymentDate,
            payment_method_id: Number(paymentMethodId),
            transaction_reference: transactionReference.trim() || null,
            payer_phone: payerPhone.trim() || null,
            // Reuse the enrollment-specific key after a retry to prevent duplicate receipts.
            idempotency_key: `INITIAL-${enrollment.id}`,
            notes: paymentRemarks.trim() || 'Initial tuition payment at enrollment.',
        };
    }

    async function submitPayment(enrollment: CreatedEnrollment, code: string) {
        const receipt = await request<{ message: string; data: CreatedPayment }>('/student-payments/tuition', {
            method: 'POST',
            data: paymentPayload(enrollment, code),
        });
        setSuccess({ enrollment: { ...enrollment, status: receipt.data.data.enrollment_status }, payment: receipt.data.data });
        setPendingEnrollment(null);
    }

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setError('');
        setBusy(true);

        try {
            if (!pendingEnrollment) {
                const created = await request<{ data: { enrollment: CreatedEnrollment } }>(`/students/${encodeURIComponent(studentCode.trim())}/enrollments`, {
                    method: 'POST',
                    data: {
                        course_id: Number(courseId),
                        batch_id: Number(batchId),
                        enrollment_date: enrollmentDate,
                        tuition_waiver_amount: Number(tuitionAdjustment || 0),
                        tuition_waiver_reason: Number(tuitionAdjustment || 0) > 0 ? adjustmentReason.trim() : null,
                    },
                });
                const enrollment = created.data.data.enrollment;
                setPendingEnrollment({ enrollment, studentCode: studentCode.trim() });
                await submitPayment(enrollment, studentCode.trim());
            } else {
                await submitPayment(pendingEnrollment.enrollment, pendingEnrollment.studentCode);
            }
        } catch (caught) {
            setError(caught instanceof ApiRequestError ? caught.message : 'The enrollment or payment could not be completed.');
        } finally {
            setBusy(false);
        }
    }

    return <div className="space-y-6">

                {success ? <div className="flex gap-3"><Link href="/academy/students" className="rounded-xl bg-[#1B365D] px-4 py-3 text-sm font-semibold text-white">Student list</Link><button type="button" onClick={() => { setSuccess(null); setStudentCode(''); setCourseId(''); setBatchId(''); setPaymentMethodId(''); setAmount(''); setTuitionAdjustment('0.00'); setAdjustmentReason(''); setPaymentDate(today()); setTransactionReference(''); setPayerPhone(''); setPaymentRemarks(''); setPaymentNotice(''); }} className="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold">Create another enrollment</button></div> : <form onSubmit={submit} className="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                    <Section title="Enrollment details" description="Choose an existing student, course, and batch for this enrollment.">
                        <div className="space-y-3 sm:col-span-2">
                            <Field label="Student ID"><input required readOnly={Boolean(pendingEnrollment)} value={pendingEnrollment?.studentCode ?? studentCode} onChange={(event) => { setStudentCode(event.target.value); setCourseId(''); setBatchId(''); setPaymentMethodId(''); }} placeholder="Enter the existing student ID" className={inputClass} /></Field>
                            {studentLookup.state === 'checking' && <StatusMessage variant="info">Checking student ID…</StatusMessage>}
                            {studentLookup.state === 'found' && studentLookup.student && <StatusMessage variant={studentLookup.student.eligible_for_enrollment && branch ? 'success' : 'warning'} title={!studentLookup.student.eligible_for_enrollment ? 'Student found, but is not eligible for enrollment.' : !branch ? 'Student found, but no admission branch is set.' : 'Student ID found.'}><span>{studentLookup.student.full_name} · {studentLookup.student.student_code}{branch ? ` · ${branch.name}` : ''}{!branch ? ' · Set the student’s admission branch before enrolling.' : ''}</span></StatusMessage>}
                            {studentLookup.state === 'missing' && <StatusMessage variant="error">Student ID not found. Check the ID and try again.</StatusMessage>}
                            {studentLookup.state === 'unavailable' && <StatusMessage variant="error">Unable to verify this student ID. Please try again.</StatusMessage>}
                        </div>
                        <Field label="Course"><SearchableFormSelect value={courseId} disabled={!branchId || Boolean(pendingEnrollment)} placeholder="Select course" searchPlaceholder="Search courses..." emptyMessage="No courses are available for this institute." onChange={(value) => { setCourseId(value); setBatchId(''); }} options={branchCourses.map((item) => ({ value: String(item.id), label: item.name }))} /></Field>
                        <Field label="Batch"><FormSelect required value={batchId} disabled={!courseId || Boolean(pendingEnrollment)} placeholder="Select batch" onChange={setBatchId} options={courseBatches.map((item) => ({ value: String(item.id), label: item.name }))} /></Field>
                        <Field label="Enrollment date"><input required type="date" value={enrollmentDate} disabled={Boolean(pendingEnrollment)} onChange={(event) => setEnrollmentDate(event.target.value)} className={inputClass} /></Field>
                        {selectedBatch && !selectedBatchAllowsDate && <div className="sm:col-span-2"><StatusMessage variant="warning" title="This batch is outside its admission period.">{selectedBatch.admission_opens_on && enrollmentDate < selectedBatch.admission_opens_on ? `Enrollment opens on ${selectedBatch.admission_opens_on}.` : `Admission closed on ${selectedBatch.admission_closes_on}. Select a batch with an open admission period.`}</StatusMessage></div>}
                        {!selectedBatch && <p className="text-xs text-slate-500 sm:col-span-2">Select a course and batch to view the course fee and enter the agreed total.</p>}
                        {selectedBatch && <div className="rounded-xl bg-cyan-50 p-4 text-sm sm:col-span-2">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <p className="text-slate-600">Actual course fee<br /><strong className="mt-1 inline-block text-lg text-[#1B365D]">{price ? money(price.amount) : 'No approved fee set'}</strong></p>
                                <p className="text-slate-600">Adjustment from actual fee<br /><strong className="mt-1 inline-block text-lg text-[#1B365D]">{money(tuitionAdjustment)}</strong></p>
                                <Field label="Agreed course fee (BDT)"><input required type="number" min="0.01" max={price?.amount} step="0.01" value={agreedCourseFee} disabled={Boolean(pendingEnrollment)} onChange={(event) => { setAgreedCourseFee(event.target.value); setAmount(event.target.value); }} className={inputClass} /></Field>
                                {Number(tuitionAdjustment || 0) > 0 && <Field label="Adjustment reason"><input required value={adjustmentReason} disabled={Boolean(pendingEnrollment)} onChange={(event) => setAdjustmentReason(event.target.value)} placeholder="Reason for the agreed fee" className={inputClass} /></Field>}
                            </div>
                            <p className="mt-3 text-xs text-slate-500">A positive initial payment is required. Partial payments are accepted; any remaining agreed balance stays due.</p>
                        </div>}
                    </Section>
                    <Section title="Initial tuition payment" description="The receipt is a separate finance record attached only to this enrollment.">
                        <div className="sm:col-span-2"><Field label="Payment method"><FormSelect required value={paymentMethodId} disabled={Boolean(pendingEnrollment)} placeholder="Select a payment method" onChange={(value) => { setPaymentMethodId(value); setTransactionReference(''); setPayerPhone(''); setBkashSelected(true); setPaymentNotice(''); }} options={paymentMethods.filter((item) => item.institute_id === branch?.institute_id).map((item) => ({ value: String(item.id), label: item.name }))} /></Field></div>
                        {method && <div className="space-y-4 sm:col-span-2">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label="Payment amount (BDT)"><input required type="number" min="0.01" step="0.01" value={amount} onChange={(event) => setAmount(event.target.value)} placeholder={agreedFee > 0 ? agreedFee.toFixed(2) : 'Amount'} className={inputClass} /></Field>
                                <Field label="Payment date"><input required type="date" max={today()} value={paymentDate} disabled={Boolean(pendingEnrollment)} onChange={(event) => setPaymentDate(event.target.value)} className={inputClass} /></Field>
                            </div>
                        </div>}
                        {method && isMobileBanking && <div className="space-y-3 rounded-xl border border-pink-200 bg-pink-50/70 p-4 sm:col-span-2">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <label className="flex items-center gap-2 text-sm font-medium text-slate-700"><input type="checkbox" checked={bkashSelected} onChange={(event) => setBkashSelected(event.target.checked)} className="rounded border-slate-300 text-pink-600" /> bKash</label>
                                <div className="flex items-center gap-2"><span className="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-semibold text-amber-800">Unverified</span><button type="button" onClick={() => setPaymentNotice('Verification API integration will be added later.')} className="rounded-md border border-pink-200 bg-white px-2 py-1 text-[11px] font-semibold text-pink-700 hover:bg-pink-100">Request verification</button></div>
                            </div>
                            {requiresReference && <Field label="Transaction ID"><input required value={transactionReference} onChange={(event) => setTransactionReference(event.target.value)} className={inputClass} /></Field>}
                            {requiresPhone && <Field label="Payer phone number"><input required type="tel" value={payerPhone} onChange={(event) => setPayerPhone(event.target.value)} className={inputClass} /></Field>}
                        </div>}
                        {method && !isMobileBanking && <div className="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                            {requiresReference && <Field label="Transaction / reference"><input required value={transactionReference} onChange={(event) => setTransactionReference(event.target.value)} className={inputClass} /></Field>}
                            {requiresPhone && <Field label="Payer phone number"><input required type="tel" value={payerPhone} onChange={(event) => setPayerPhone(event.target.value)} className={inputClass} /></Field>}
                        </div>}
                        {method && <div className="sm:col-start-1">
                            <Field label="Remarks (optional)"><textarea rows={2} value={paymentRemarks} onChange={(event) => setPaymentRemarks(event.target.value)} className={`${inputClass} h-auto py-3`} /></Field>
                        </div>}
                        {branch && !paymentMethods.some((item) => item.institute_id === branch.institute_id) && <p className="text-sm text-amber-700">No active payment method is configured for this institute.</p>}
                    </Section>
                    <div className="flex justify-end gap-3"><Link href="/academy/students/admission" className="rounded-xl px-4 py-3 text-sm font-semibold text-slate-600">Cancel</Link><button type="submit" disabled={busy || studentLookup.state !== 'found' || !studentLookup.student?.eligible_for_enrollment || !branch || !selectedBatchAllowsDate || !price || !paymentMethodId || Number(amount) <= 0 || agreedFee <= 0 || agreedFee > Number(price?.amount ?? 0) || (tuitionAdjustment > 0 && !adjustmentReason.trim()) || (isMobileBanking && !bkashSelected)} className="inline-flex h-11 items-center gap-2 rounded-xl bg-[#1B365D] px-5 text-sm font-semibold text-white disabled:opacity-50">{busy ? <LoaderCircle size={16} className="animate-spin" /> : pendingEnrollment ? <CreditCard size={16} /> : <UserRoundPlus size={16} />}{busy ? 'Processing…' : pendingEnrollment ? 'Record initial payment' : 'Create enrollment & record payment'}</button></div>
                </form>}
                {success && <StatusMessage variant="success" title="Enrollment and initial payment recorded."><p>Enrollment <strong>{success.enrollment.enrollment_code}</strong> · Receipt <strong>{success.payment.payment_number}</strong> · Payment status <strong>{success.payment.status}</strong></p></StatusMessage>}
                {pendingEnrollment && !success && <StatusMessage variant="warning" title={`Enrollment ${pendingEnrollment.enrollment.enrollment_code} is waiting for initial payment.`}>The enrollment was saved separately. Correct the payment details and submit again to record its receipt.</StatusMessage>}
                {error && <StatusMessage variant="error">{error}</StatusMessage>}
                {paymentNotice && <StatusMessage variant="info">{paymentNotice}</StatusMessage>}
    </div>;
}

const inputClass = 'h-12 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm shadow-sm outline-none transition focus:border-[#008295] focus:ring-4 focus:ring-[#008295]/10 disabled:bg-slate-50';

function Section({ title, description, children }: { title: string; description: string; children: ReactNode }) {
    return <section><div className="border-b border-slate-100 pb-3"><h2 className="font-semibold text-[#1B365D]">{title}</h2><p className="mt-1 text-xs text-slate-500">{description}</p></div><div className="mt-4 grid gap-4 sm:grid-cols-2">{children}</div></section>;
}

function Field({ label, children }: { label: string; children: ReactNode }) {
    return <label className="block text-xs font-semibold text-slate-600">{label}<div className="mt-1.5">{children}</div></label>;
}

