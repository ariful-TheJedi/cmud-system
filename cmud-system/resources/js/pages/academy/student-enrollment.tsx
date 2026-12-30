import AppLayout from '@/layouts/app-layout';
import AdmissionEnrollmentHeader from '@/components/academy/admission-enrollment-header';
import FormSelect from '@/components/academy/form-select';
import SearchableFormSelect from '@/components/academy/searchable-form-select';
import StatusMessage from '@/components/academy/status-message';
import { useApi, ApiRequestError } from '@/hooks/use-api';
import {
    admissionWindowMessage,
    isWithinAdmissionWindow,
} from '@/lib/admission-window';
import type { BreadcrumbItem } from '@/types';
import type { BkashVerificationResult } from '@/types/bkash';
import BkashVerificationStatus from '@/components/academy/bkash-verification-status';
import { Head, Link } from '@inertiajs/react';
import { LoaderCircle, UserRoundPlus } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';

type FeeVersion = {
    id: number;
    branch_id: number | null;
    amount: string;
    effective_from: string;
    effective_to: string | null;
    status: string;
    version_number: number;
};
type CourseOption = {
    id: number;
    code?: string;
    name: string;
    is_available_for_enrollment: boolean;
    certificate_only?: boolean;
    price_versions?: FeeVersion[] | null;
    branches?: Array<{ id: number; name: string }> | null;
};
type BatchOption = {
    id: number;
    course_id: number;
    branch_id: number;
    name: string;
    admission_opens_on: string | null;
    admission_closes_on: string | null;
    starts_on: string;
    status: string;
    course: CourseOption;
};
type PaymentMethodOption = {
    id: number;
    code: string;
    name: string;
    requires_transaction_reference: boolean;
    requires_sender_phone: boolean;
};
type Props = {
    branches: { id: number; name: string }[];
    courses: CourseOption[];
    batches: BatchOption[];
    paymentMethods: PaymentMethodOption[];
};
type StudentLookup = {
    student_code: string;
    full_name: string;
    phone: string;
    is_admu: boolean;
    status: string;
    eligible_for_enrollment: boolean;
    unavailable_course_ids: number[];
    admission_branch: { id: number; name: string } | null;
};
type StudentLookupState = {
    state: 'idle' | 'checking' | 'found' | 'missing' | 'unavailable';
    student?: StudentLookup;
};
type CreatedEnrollment = {
    id: number;
    enrollment_code: string;
    status: string;
};
type CreatedPayment = {
    payment_number: string;
    status: string;
    enrollment_status: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Academy', href: '/academy/students' },
    { title: 'Students', href: '/academy/students' },
    { title: 'Admission & Enrollment', href: '/academy/students/admission' },
    { title: 'Enrollment', href: '/academy/students/enrollment' },
];

export default function StudentEnrollment({
    branches: _branches,
    courses,
    batches,
    paymentMethods,
}: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Admission & Enrollment | CMUD Academy" />
            <main className="min-h-screen bg-[#F8F9FA] px-4 py-6 text-[#2C3E50] sm:px-7 lg:px-10">
                <div className="mx-auto max-w-5xl space-y-6">
                    <AdmissionEnrollmentHeader activeSection="enrollment" />
                    <StudentEnrollmentForm
                        courses={courses}
                        batches={batches}
                        paymentMethods={paymentMethods}
                    />
                </div>
            </main>
        </AppLayout>
    );
}

function today(): string {
    const date = new Date();
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function requiresAdmuBadge(courseCode?: string): boolean {
    return (courseCode ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '').startsWith('ADMU');
}

function priceFor(
    course: CourseOption | undefined,
    branchId: number,
    date: string,
): FeeVersion | null {
    if (!course) return null;
    // Date casts may include a time suffix, so compare only their date portion.
    const valid = (
        Array.isArray(course.price_versions) ? course.price_versions : []
    ).filter((item) => {
        const effectiveFrom = item.effective_from.slice(0, 10);
        const effectiveTo = item.effective_to?.slice(0, 10);

        return (
            item.status === 'approved' &&
            effectiveFrom <= date &&
            (!effectiveTo || effectiveTo >= date)
        );
    });
    const sortNewest = (items: FeeVersion[]) =>
        [...items].sort(
            (a, b) =>
                b.effective_from.localeCompare(a.effective_from) ||
                b.version_number - a.version_number,
        );
    return (
        sortNewest(
            valid.filter(
                (item) =>
                    item.branch_id !== null &&
                    Number(item.branch_id) === branchId,
            ),
        )[0] ??
        sortNewest(valid.filter((item) => item.branch_id === null))[0] ??
        null
    );
}

function money(amount: string | number): string {
    return new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency: 'BDT',
        maximumFractionDigits: 2,
    }).format(Number(amount));
}

export function StudentEnrollmentForm({
    courses,
    batches,
    paymentMethods,
    onCreated,
}: Pick<Props, 'courses' | 'batches' | 'paymentMethods'> & {
    onCreated?: () => void;
}) {
    const { request } = useApi();
    const [studentCode, setStudentCode] = useState('');
    const [studentLookup, setStudentLookup] = useState<StudentLookupState>({ state: 'idle' });
    const [courseId, setCourseId] = useState('');
    const [batchId, setBatchId] = useState('');
    const [enrollmentCode, setEnrollmentCode] = useState('');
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
    const [bkashVerification, setBkashVerification] = useState<BkashVerificationResult | null>(null);
    const [verifyingBkash, setVerifyingBkash] = useState(false);
    const [paymentRemarks, setPaymentRemarks] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [success, setSuccess] = useState<{
        enrollment: CreatedEnrollment;
        payment: CreatedPayment;
    } | null>(null);
    const [certificateCourseId, setCertificateCourseId] = useState('');
    const [certificateStudentIdentifier, setCertificateStudentIdentifier] = useState('');
    const [certificateStudentLookup, setCertificateStudentLookup] = useState<StudentLookupState>({ state: 'idle' });
    const [certificateEnrollmentCode, setCertificateEnrollmentCode] = useState('');
    const [certificateAssignmentBusy, setCertificateAssignmentBusy] = useState(false);
    const [certificateAssignmentNotice, setCertificateAssignmentNotice] = useState('');
    const [certificateAssignmentError, setCertificateAssignmentError] = useState('');

    useEffect(() => {
        const code = studentCode.trim();
        if (!code) {
                setStudentLookup({ state: 'idle' });
            return;
        }

        const controller = new AbortController();
        setStudentLookup({ state: 'checking' });
        const timeout = window.setTimeout(() => {
            void request<{ data: StudentLookup }>(
                `/students/${encodeURIComponent(code)}/enrollment-lookup`,
                { signal: controller.signal },
            )
                .then((response) =>
                    setStudentLookup({
                        state: 'found',
                        student: response.data.data,
                    }),
                )
                .catch((caught) => {
                    if (controller.signal.aborted) return;
                    setStudentLookup({
                        state:
                            caught instanceof ApiRequestError &&
                            caught.status === 404
                                ? 'missing'
                                : 'unavailable',
                    });
                });
        }, 400);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [studentCode, request]);

    useEffect(() => {
        const identifier = certificateStudentIdentifier.trim();
        if (!identifier) {
            setCertificateStudentLookup({ state: 'idle' });
            setCertificateCourseId('');
            setCertificateEnrollmentCode('');
            return;
        }

        const controller = new AbortController();
        setCertificateStudentLookup({ state: 'checking' });
        const timeout = window.setTimeout(() => {
            void request<{ data: StudentLookup }>(
                `/students/${encodeURIComponent(identifier)}/enrollment-lookup`,
                { signal: controller.signal },
            )
                .then((response) => {
                    setCertificateStudentLookup({ state: 'found', student: response.data.data });
                    setCertificateCourseId('');
                    setCertificateEnrollmentCode('');
                })
                .catch((caught) => {
                    if (controller.signal.aborted) return;
                    setCertificateStudentLookup({
                        state: caught instanceof ApiRequestError && caught.status === 404 ? 'missing' : 'unavailable',
                    });
                    setCertificateCourseId('');
                    setCertificateEnrollmentCode('');
                });
        }, 400);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [certificateStudentIdentifier, request]);

    const branchId = String(studentLookup.student?.admission_branch?.id ?? '');
    const branch = studentLookup.student?.admission_branch ?? null;
    // Normalize IDs because Inertia may serialize relation IDs as strings in some environments.
    // A branch-specific available batch also confirms that the course is selectable at this branch.
    const unavailableCourseIds = new Set(
        studentLookup.student?.unavailable_course_ids.map(Number) ?? [],
    );
    const branchCourses = (Array.isArray(courses) ? courses : []).filter((item) => !item.certificate_only).map((item) => {
        const hasBranchAssignment = (
            Array.isArray(item.branches) ? item.branches : []
        ).some(
            (assignedBranch) =>
                Number(assignedBranch.id) === Number(branchId),
        );
        const hasAvailableBranchBatch = batches.some(
            (batch) =>
                Number(batch.course_id) === Number(item.id) &&
                Number(batch.branch_id) === Number(branchId),
        );

        const alreadyEnrolled = unavailableCourseIds.has(Number(item.id));
        const offeredAtBranch = hasBranchAssignment || hasAvailableBranchBatch;
        const needsAdmuBadge = requiresAdmuBadge(item.code);
        const hasAdmuBadge = studentLookup.student?.is_admu === true;

        return {
            ...item,
            selectable:
                item.is_available_for_enrollment &&
                offeredAtBranch &&
                !alreadyEnrolled &&
                (!needsAdmuBadge || hasAdmuBadge),
            unavailableReason: alreadyEnrolled
                ? 'Already enrolled'
                : needsAdmuBadge && !hasAdmuBadge
                  ? 'Student does not have the ADMU badge'
                : !item.is_available_for_enrollment
                  ? 'Not open for enrollment'
                  : !offeredAtBranch
                    ? 'Not offered at this branch'
                    : '',
        };
    });
    const certificateBranchId = String(certificateStudentLookup.student?.admission_branch?.id ?? '');
    const certificateUnavailableCourseIds = new Set(
        certificateStudentLookup.student?.unavailable_course_ids.map(Number) ?? [],
    );
    const certificateCourseChoices = (Array.isArray(courses) ? courses : [])
        .filter((course) => course.certificate_only)
        .map((course) => {
            const branchAssigned = Boolean(certificateBranchId) && (course.branches ?? [])
                .some((assignedBranch) => Number(assignedBranch.id) === Number(certificateBranchId));
            const alreadyEnrolled = certificateUnavailableCourseIds.has(Number(course.id));
            const available = course.is_available_for_enrollment;

            return {
                ...course,
                selectable: branchAssigned && available && !alreadyEnrolled
                    && (!requiresAdmuBadge(course.code) || certificateStudentLookup.student?.is_admu === true)
                    && certificateStudentLookup.student?.eligible_for_enrollment === true,
                unavailableReason: !certificateStudentLookup.student?.eligible_for_enrollment
                    ? 'Student is not eligible for enrollment'
                    : requiresAdmuBadge(course.code) && !certificateStudentLookup.student?.is_admu
                        ? 'Student does not have the ADMU badge'
                    : !branchAssigned
                        ? 'Not assigned to the student’s admission branch'
                        : !available
                            ? 'Not open for enrollment'
                            : alreadyEnrolled
                                ? 'Student already has an active enrollment'
                                : '',
            };
        });
    const availableCertificateCourses = certificateCourseChoices.filter((course) => course.selectable);
    const eligibleBatches = batches.filter(
        (item) => Number(item.branch_id) === Number(branchId),
    );
    const courseBatches = eligibleBatches.filter(
        (item) => Number(item.course_id) === Number(courseId),
    );
    const selectedBatch = courseBatches.find(
        (item) => Number(item.id) === Number(batchId),
    );
    const selectedBatchAllowsDate = selectedBatch
        ? isWithinAdmissionWindow(selectedBatch, enrollmentDate)
        : false;
    const price = priceFor(
        branchCourses.find((item) => Number(item.id) === Number(courseId)),
        Number(branchId),
        enrollmentDate,
    );
    const agreedFee = Number(agreedCourseFee || 0);
    const tuitionAdjustment = Math.max(
        0,
        Number((Number(price?.amount ?? 0) - agreedFee).toFixed(2)),
    );
    const method = paymentMethods.find(
        (item) => String(item.id) === paymentMethodId,
    );
    const isMobileBanking =
        method?.code.toLowerCase().endsWith('mobile_banking') === true;
    const requiresReference =
        method?.requires_transaction_reference === true || isMobileBanking;
    const requiresPhone =
        method?.requires_sender_phone === true || isMobileBanking;

    useEffect(() => {
        setBkashVerification(null);
        setPaymentNotice('');
    }, [transactionReference, amount, payerPhone, paymentMethodId]);

    // Prefill the actual course fee; staff can replace it with the final agreed total.
    useEffect(() => {
        const fee = price ? Number(price.amount).toFixed(2) : '';
        setAgreedCourseFee(fee);
        setAmount(fee);
    }, [price?.id, price?.amount]);

    async function assignCertificateOnlyCourse() {
        const student = certificateStudentLookup.student;
        if (!student || !certificateCourseId || !certificateEnrollmentCode.trim()) return;
        setCertificateAssignmentBusy(true);
        setCertificateAssignmentError('');
        setCertificateAssignmentNotice('');
        try {
            const response = await request<{ data: { enrollment: CreatedEnrollment & { certificate_only: boolean } }; message?: string }>(
                `/students/${encodeURIComponent(student.student_code)}/certificate-only-enrollments`,
                {
                    method: 'POST',
                    data: {
                        course_id: Number(certificateCourseId),
                        enrollment_code: certificateEnrollmentCode.trim(),
                        enrollment_date: today(),
                    },
                },
            );
            setCertificateAssignmentNotice(`${response.data.data.enrollment.enrollment_code} assigned. No batch or payment is required. The student is ready for Exam Control.`);
            setStudentLookup((current) => current.student ? {
                ...current,
                student: {
                    ...current.student,
                    unavailable_course_ids: [...new Set([...current.student.unavailable_course_ids, Number(certificateCourseId)])],
                },
            } : current);
            setCertificateCourseId('');
            setCertificateEnrollmentCode('');
        } catch (reason) {
            setCertificateAssignmentError(
                reason instanceof ApiRequestError
                    ? Object.values(reason.errors ?? {}).flat()[0] ?? reason.message
                    : reason instanceof Error ? reason.message : 'Unable to assign this certificate-only course.',
            );
        } finally {
            setCertificateAssignmentBusy(false);
        }
    }

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setError('');
        setSuccess(null);
        const paymentStudentCode = studentLookup.student?.student_code;
        if (!paymentStudentCode) {
            setError('Complete student phone lookup before submitting enrollment.');
            return;
        }
        if (isMobileBanking && (!bkashVerification?.verified
            || bkashVerification.trx_id.toUpperCase() !== transactionReference.trim().toUpperCase()
            || bkashVerification.expected_amount !== amount
            || bkashVerification.expected_payer_phone !== payerPhone.trim())) {
            setError('Verify the bKash transaction ID, amount, and payer phone before recording the enrollment payment.');
            return;
        }
        setBusy(true);

        try {
            const created = await request<{
                data: {
                    enrollment: CreatedEnrollment;
                    initial_payment: CreatedPayment;
                };
            }>(
                `/students/${encodeURIComponent(paymentStudentCode)}/enrollments`,
                {
                    method: 'POST',
                    data: {
                        enrollment_code: enrollmentCode.trim(),
                        course_id: Number(courseId),
                        batch_id: Number(batchId),
                        enrollment_date: enrollmentDate,
                        tuition_waiver_amount: Number(tuitionAdjustment || 0),
                        tuition_waiver_reason:
                            Number(tuitionAdjustment || 0) > 0
                                ? adjustmentReason.trim()
                                : null,
                        amount: Number(amount),
                        paid_at: paymentDate,
                        payment_method_id: Number(paymentMethodId),
                        transaction_reference: transactionReference.trim() || null,
                        payer_phone: payerPhone.trim() || null,
                        payment_notes: paymentRemarks.trim() || 'Initial tuition payment at enrollment.',
                    },
                },
            );
            setSuccess({
                enrollment: created.data.data.enrollment,
                payment: created.data.data.initial_payment,
            });
            onCreated?.();
            // Clear the submitted details so the form is ready for another enrollment.
            setCourseId('');
            setBatchId('');
            setEnrollmentCode('');
            setEnrollmentDate(today);
            setAgreedCourseFee('');
            setAdjustmentReason('');
            setPaymentDate(today);
            setPaymentMethodId('');
            setAmount('');
            setTransactionReference('');
            setPayerPhone('');
            setPaymentRemarks('');
            setPaymentNotice('');
            // Reset the student lookup too, so the complete form returns to its initial state.
            setStudentCode('');
            setStudentLookup({ state: 'idle' });
        } catch (caught) {
            setError(
                caught instanceof ApiRequestError
                    ? caught.message
                    : 'The enrollment or payment could not be completed.',
            );
        } finally {
            setBusy(false);
        }
    }

    async function verifyBkashTransaction() {
        setPaymentNotice('');
        setBkashVerification(null);
        if (!transactionReference.trim() || Number(amount) <= 0 || !payerPhone.trim()) {
            setPaymentNotice('Enter the bKash transaction ID, payment amount, and payer phone first.');
            return;
        }
        setVerifyingBkash(true);
        try {
            const response = await request<{ data: BkashVerificationResult }>(
                '/bkash/verify-transaction',
                { method: 'POST', data: { trx_id: transactionReference.trim(), amount, payer_phone: payerPhone.trim() } },
            );
            const result = response.data.data;
            setBkashVerification(result);
            setPaymentNotice(result.message);
        } catch (caught) {
            setPaymentNotice(caught instanceof ApiRequestError ? caught.message : 'Unable to verify the bKash transaction.');
        } finally {
            setVerifyingBkash(false);
        }
    }

    return (
        <div className="space-y-6">
            <form onSubmit={submit}>
                <fieldset
                    disabled={busy}
                    className="m-0 min-w-0 space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7"
                >
                    <Section
                        title="Enrollment details"
                        description="Choose an existing student, course, and batch for this enrollment."
                    >
                        <div className="space-y-3 sm:col-span-2">
                            <Field label="Student phone number">
                                <input
                                    required
                                    value={studentCode}
                                    onChange={(event) => {
                                        setStudentCode(event.target.value);
                                        setCourseId('');
                                        setBatchId('');
                                        setPaymentMethodId('');
                                    }}
                                    placeholder="Enter the student's phone number"
                                    className={inputClass}
                                />
                            </Field>
                            {studentLookup.state === 'checking' && (
                                <StatusMessage variant="info">
                                    Looking up phone number…
                                </StatusMessage>
                            )}
                            {studentLookup.state === 'found' &&
                                studentLookup.student && (
                                    <StatusMessage
                                        variant={
                                            studentLookup.student
                                                .eligible_for_enrollment &&
                                            branch
                                                ? 'success'
                                                : 'warning'
                                        }
                                        title={
                                            !studentLookup.student
                                                .eligible_for_enrollment
                                                ? 'Student found, but is not eligible for enrollment.'
                                                : !branch
                                                  ? 'Student found, but no admission branch is set.'
                                                  : 'Phone number found.'
                                        }
                                    >
                                        <span>
                                            {studentLookup.student.full_name} ·{' '}
                                            {studentLookup.student.phone}
                                            {branch ? ` · ${branch.name}` : ''}
                                            {!branch
                                                ? ' · Set the student’s admission branch before enrolling.'
                                                : ''}
                                        </span>
                                    </StatusMessage>
                                )}
                            {studentLookup.state === 'missing' && (
                                <StatusMessage variant="error">
                                    No student found for this phone number. Check the number and try
                                    again.
                                </StatusMessage>
                            )}
                            {studentLookup.state === 'unavailable' && (
                                <StatusMessage variant="error">
                                    Unable to verify this phone number. Please try
                                    again.
                                </StatusMessage>
                            )}
                        </div>
                        <Field label="Course">
                            <SearchableFormSelect
                                value={courseId}
                                disabled={!branchId}
                                placeholder="Select course"
                                searchPlaceholder="Search courses..."
                                emptyMessage="No courses are available for this student's admission branch."
                                onChange={(value) => {
                                    setCourseId(value);
                                    setBatchId('');
                                }}
                                options={branchCourses.map((item) => ({
                                    value: String(item.id),
                                    label: item.selectable
                                        ? item.name
                                        : `${item.name} · ${item.unavailableReason}`,
                                    disabled: !item.selectable,
                                }))}
                            />
                        </Field>
                        {courseId && (
                            <Field label="Enrollment ID">
                                <input
                                    required
                                    maxLength={100}
                                    value={enrollmentCode}
                                    onChange={(event) => setEnrollmentCode(event.target.value)}
                                    placeholder="Enter enrollment ID"
                                    className={inputClass}
                                />
                            </Field>
                        )}
                        <Field label="Batch">
                            <FormSelect
                                required
                                value={batchId}
                                disabled={
                                    !courseId
                                }
                                placeholder="Select batch"
                                onChange={setBatchId}
                                options={courseBatches.map((item) => ({
                                    value: String(item.id),
                                    label: item.name,
                                }))}
                            />
                        </Field>
                        <Field label="Enrollment date">
                            <input
                                required
                                type="date"
                                value={enrollmentDate}
                                onChange={(event) =>
                                    setEnrollmentDate(event.target.value)
                                }
                                className={inputClass}
                            />
                        </Field>
                        {selectedBatch && !selectedBatchAllowsDate && (
                            <div className="sm:col-span-2">
                                <StatusMessage
                                    variant="warning"
                                    title="This batch is outside its admission period."
                                >
                                    {admissionWindowMessage(
                                        selectedBatch,
                                        enrollmentDate,
                                    )}
                                </StatusMessage>
                            </div>
                        )}
                        {!courseId && (
                            <p className="text-xs text-slate-500 sm:col-span-2">
                                Select a course to view its fee for the
                                student’s admission branch.
                            </p>
                        )}
                        {courseId && (
                            <div className="rounded-xl bg-cyan-50 p-4 text-sm sm:col-span-2">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <p className="text-slate-600">
                                        Actual course fee
                                        <br />
                                        <strong className="mt-1 inline-block text-lg text-[#1B365D]">
                                            {price
                                                ? money(price.amount)
                                                : 'No approved fee set'}
                                        </strong>
                                    </p>
                                    <p className="text-slate-600">
                                        Discount from official fee
                                        <br />
                                        <strong className="mt-1 inline-block text-lg text-[#1B365D]">
                                            {money(tuitionAdjustment)}
                                        </strong>
                                    </p>
                                    <Field label="Agreed course fee after discount (BDT)">
                                        <input
                                            required
                                            type="number"
                                            min="0.01"
                                            max={price?.amount}
                                            step="0.01"
                                            value={agreedCourseFee}
                                            onChange={(event) => {
                                                setAgreedCourseFee(
                                                    event.target.value,
                                                );
                                                setAmount(event.target.value);
                                            }}
                                            className={inputClass}
                                        />
                                    </Field>
                                    {Number(tuitionAdjustment || 0) > 0 && (
                                        <Field label="Discount reason (optional)">
                                            <input
                                                value={adjustmentReason}
                                                onChange={(event) =>
                                                    setAdjustmentReason(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Optional explanation"
                                                className={inputClass}
                                            />
                                        </Field>
                                    )}
                                </div>
                                {price && (
                                    <p className="mt-3 rounded-lg border border-cyan-200 bg-white px-3 py-2 text-sm text-slate-700">
                                        Agreed course balance:{' '}
                                        <strong className="text-[#1B365D]">
                                            {money(agreedFee)}
                                        </strong>
                                        . Set the initial amount to collect in
                                        the payment section below.
                                    </p>
                                )}
                                <p className="mt-3 text-xs text-slate-500">
                                    A positive initial payment is required.
                                    Partial payments are accepted; any remaining
                                    agreed balance stays due.
                                </p>
                            </div>
                        )}
                    </Section>
                    <Section
                        title="Initial tuition payment"
                        description="The receipt is a separate finance record attached only to this enrollment."
                    >
                        <div className="sm:col-span-2">
                            <Field label="Payment method">
                                <FormSelect
                                    required
                                    value={paymentMethodId}
                                    placeholder="Select a payment method"
                                    onChange={(value) => {
                                        setPaymentMethodId(value);
                                        setTransactionReference('');
                                        setPayerPhone('');
                                        setBkashSelected(true);
                                        setPaymentNotice('');
                                    }}
                                    options={paymentMethods.map((item) => ({
                                        value: String(item.id),
                                        label: item.name,
                                    }))}
                                />
                            </Field>
                        </div>
                        {method && (
                            <div className="space-y-4 sm:col-span-2">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field label="Payment amount (BDT)">
                                        <input
                                            required
                                            type="number"
                                            min="0.01"
                                            max={agreedFee}
                                            step="0.01"
                                            value={amount}
                                            onChange={(event) =>
                                                setAmount(event.target.value)
                                            }
                                            placeholder={
                                                agreedFee > 0
                                                    ? agreedFee.toFixed(2)
                                                    : 'Amount'
                                            }
                                            className={inputClass}
                                        />
                                        <p className="mt-1 text-xs text-slate-500">
                                            Maximum initial payment:{' '}
                                            {money(agreedFee)} after discount.
                                        </p>
                                        {Number(amount) > agreedFee && (
                                            <p
                                                role="alert"
                                                className="mt-1 text-xs text-rose-600"
                                            >
                                                Payment cannot exceed the agreed
                                                course fee after discount.
                                            </p>
                                        )}
                                    </Field>
                                    <Field label="Payment date">
                                        <input
                                            required
                                            type="date"
                                            max={today()}
                                            value={paymentDate}
                                            onChange={(event) =>
                                                setPaymentDate(
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                        />
                                    </Field>
                                </div>
                            </div>
                        )}
                        {method && isMobileBanking && (
                            <div className="space-y-3 rounded-xl border border-pink-200 bg-pink-50/70 p-4 sm:col-span-2">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <label className="flex items-center gap-2 text-sm font-medium text-slate-700">
                                        <input
                                            type="checkbox"
                                            checked={bkashSelected}
                                            onChange={(event) =>
                                                setBkashSelected(
                                                    event.target.checked,
                                                )
                                            }
                                            className="rounded border-slate-300 text-pink-600"
                                        />{' '}
                                        bKash
                                    </label>
                                    <div className="flex items-center gap-2">
                                        <BkashVerificationStatus result={bkashVerification} checking={verifyingBkash} />
                                        <button
                                            type="button"
                                            onClick={() => void verifyBkashTransaction()}
                                            disabled={verifyingBkash || !transactionReference.trim() || Number(amount) <= 0}
                                            className="rounded-md border border-pink-200 bg-white px-2 py-1 text-[11px] font-semibold text-pink-700 hover:bg-pink-100 disabled:opacity-50"
                                        >
                                            {verifyingBkash ? 'Verifying…' : 'Verify transaction'}
                                        </button>
                                    </div>
                                </div>
                                {requiresReference && (
                                    <Field label="Transaction ID">
                                        <input
                                            required
                                            value={transactionReference}
                                            onChange={(event) =>
                                                setTransactionReference(
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                        />
                                    </Field>
                                )}
                                {requiresPhone && (
                                    <Field label="Payer phone number">
                                        <input
                                            required
                                            type="tel"
                                            value={payerPhone}
                                            onChange={(event) =>
                                                setPayerPhone(
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                        />
                                    </Field>
                                )}
                            </div>
                        )}
                        {method && !isMobileBanking && (
                            <div className="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                                {requiresReference && (
                                    <Field label="Transaction / reference">
                                        <input
                                            required
                                            value={transactionReference}
                                            onChange={(event) =>
                                                setTransactionReference(
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                        />
                                    </Field>
                                )}
                                {requiresPhone && (
                                    <Field label="Payer phone number">
                                        <input
                                            required
                                            type="tel"
                                            value={payerPhone}
                                            onChange={(event) =>
                                                setPayerPhone(
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                        />
                                    </Field>
                                )}
                            </div>
                        )}
                        {method && (
                            <div className="sm:col-start-1">
                                <Field label="Remarks (optional)">
                                    <textarea
                                        rows={2}
                                        value={paymentRemarks}
                                        onChange={(event) =>
                                            setPaymentRemarks(
                                                event.target.value,
                                            )
                                        }
                                        className={`${inputClass} h-auto py-3`}
                                    />
                                </Field>
                            </div>
                        )}
                        {branch && paymentMethods.length === 0 && (
                            <p className="text-sm text-amber-700">
                                No active payment method is configured.
                            </p>
                        )}
                    </Section>
                    <div className="flex justify-end gap-3">
                        <Link
                            href="/academy/students/admission"
                            className="rounded-xl px-4 py-3 text-sm font-semibold text-slate-600"
                        >
                            Cancel
                        </Link>
                        <button
                            type="submit"
                            disabled={
                                busy ||
                                studentLookup.state !== 'found' ||
                                !studentLookup.student
                                    ?.eligible_for_enrollment ||
                                !branch ||
                                !selectedBatchAllowsDate ||
                                !price ||
                                !paymentMethodId ||
                                Number(amount) <= 0 ||
                                Number(amount) > agreedFee ||
                                agreedFee <= 0 ||
                                agreedFee > Number(price?.amount ?? 0) ||
                                (isMobileBanking && (!bkashSelected || !bkashVerification?.verified))
                            }
                            className="inline-flex h-11 items-center gap-2 rounded-xl bg-[#1B365D] px-5 text-sm font-semibold text-white disabled:opacity-50"
                        >
                            {busy ? (
                                <LoaderCircle
                                    size={16}
                                    className="animate-spin"
                                />
                            ) : (
                                <UserRoundPlus size={16} />
                            )}
                            {busy
                                ? 'Processing…'
                                : 'Create enrollment & record payment'}
                        </button>
                    </div>
                </fieldset>
            </form>
            <section className="space-y-4 rounded-2xl border border-cyan-200 bg-white p-5 shadow-sm">
                <div><h2 className="text-base font-semibold text-[#17375C]">Assign certificate-only course</h2><p className="mt-1 text-sm text-slate-600">Enter the student ID or phone number here. The system checks the student and their admission branch before enabling course assignment. No batch or payment is required.</p></div>
                <label className="block text-xs font-semibold text-slate-600">Student ID or phone number<input className={inputClass} value={certificateStudentIdentifier} onChange={(event) => setCertificateStudentIdentifier(event.target.value)} autoComplete="off" placeholder="Enter student ID or phone number" /></label>
                {certificateStudentLookup.state === 'checking' && <StatusMessage variant="info">Checking student…</StatusMessage>}
                {certificateStudentLookup.state === 'missing' && <StatusMessage variant="error">No student matches that ID or phone number.</StatusMessage>}
                {certificateStudentLookup.state === 'unavailable' && <StatusMessage variant="error">Unable to check this student right now. Try again.</StatusMessage>}
                {certificateStudentLookup.state === 'found' && certificateStudentLookup.student && <StatusMessage variant={certificateStudentLookup.student.eligible_for_enrollment && certificateStudentLookup.student.admission_branch ? 'success' : 'warning'} title={`${certificateStudentLookup.student.full_name} · ${certificateStudentLookup.student.student_code}`}>
                    {certificateStudentLookup.student.admission_branch
                        ? `Admission branch: ${certificateStudentLookup.student.admission_branch.name} · ADMU badge: ${certificateStudentLookup.student.is_admu ? 'Yes' : 'No'}`
                        : 'This student has no admission branch. Set the branch before assigning a certificate-only course.'}
                    {!certificateStudentLookup.student.eligible_for_enrollment && ' This student is not eligible for enrollment.'}
                </StatusMessage>}
                {certificateStudentLookup.state === 'found' && certificateStudentLookup.student?.admission_branch && certificateCourseChoices.length === 0 && <p className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">No active certificate-only courses were found for this institute. Check that the course is marked Certificate only, active, and open for enrollment.</p>}
                {certificateStudentLookup.state === 'found' && certificateStudentLookup.student?.admission_branch && certificateCourseChoices.length > 0 && <div className="grid gap-4 sm:grid-cols-2">
                    <label className="text-xs font-semibold text-slate-600">Certificate-only course<select className={inputClass} value={certificateCourseId} onChange={(event) => setCertificateCourseId(event.target.value)}><option value="">Select course</option>{certificateCourseChoices.map((course) => <option key={course.id} value={course.id} disabled={!course.selectable}>{course.name}{course.selectable ? '' : ` · ${course.unavailableReason}`}</option>)}</select></label>
                    <label className="text-xs font-semibold text-slate-600">Enrollment ID<input className={inputClass} required value={certificateEnrollmentCode} onChange={(event) => setCertificateEnrollmentCode(event.target.value)} maxLength={100} placeholder="Enter enrollment ID" /></label>
                </div>}
                {certificateAssignmentNotice && <StatusMessage variant="success">{certificateAssignmentNotice}</StatusMessage>}
                {certificateAssignmentError && <StatusMessage variant="error">{certificateAssignmentError}</StatusMessage>}
                {certificateStudentLookup.state === 'found' && availableCertificateCourses.length > 0 && <div className="flex justify-end"><button type="button" onClick={() => void assignCertificateOnlyCourse()} disabled={certificateAssignmentBusy || !certificateStudentLookup.student?.eligible_for_enrollment || !certificateStudentLookup.student.admission_branch || !certificateCourseId || !certificateEnrollmentCode.trim()} className="inline-flex h-10 items-center gap-2 rounded-xl bg-[#087586] px-4 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">{certificateAssignmentBusy && <LoaderCircle size={15} className="animate-spin" />}{certificateAssignmentBusy ? 'Assigning…' : 'Assign certificate course'}</button></div>}
            </section>
            {success && (
                <StatusMessage
                    variant="success"
                    title="Enrollment and initial payment recorded."
                >
                    <p>
                        Enrollment{' '}
                        <strong>{success.enrollment.enrollment_code}</strong> ·
                        Receipt{' '}
                        <strong>{success.payment.payment_number}</strong> ·
                        Payment status <strong>{success.payment.status}</strong>
                    </p>
                </StatusMessage>
            )}
            {error && <StatusMessage variant="error">{error}</StatusMessage>}
            {paymentNotice && (
                <StatusMessage variant={bkashVerification ? (bkashVerification.verified ? 'success' : 'error') : 'info'}>{paymentNotice}</StatusMessage>
            )}
        </div>
    );
}

const inputClass =
    'h-12 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm shadow-sm outline-none transition focus:border-[#008295] focus:ring-4 focus:ring-[#008295]/10 disabled:bg-slate-50';

function Section({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <section>
            <div className="border-b border-slate-100 pb-3">
                <h2 className="font-semibold text-[#1B365D]">{title}</h2>
                <p className="mt-1 text-xs text-slate-500">{description}</p>
            </div>
            <div className="mt-4 grid gap-4 sm:grid-cols-2">{children}</div>
        </section>
    );
}

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <label className="block text-xs font-semibold text-slate-600">
            {label}
            <div className="mt-1.5">{children}</div>
        </label>
    );
}
