import FormSelect from '@/components/academy/form-select';
import AppLayout from '@/layouts/app-layout';
import { apiRequest, catalogPageRequest } from '@/lib/catalog-api';
import type { Auth, BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { BookOpen, BriefcaseBusiness, CalendarDays, Check, ChevronLeft, ChevronRight, Eye, GraduationCap, Layers3, LoaderCircle, MapPin, Pencil, Plus, Search, Settings2, Trash2, Users, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';

type BranchOption = { id: number; name: string; is_active?: boolean };
type CourseOption = { id: number; code: string; name: string };
type PickerOption = { id: number; name: string; code?: string; course?: Pick<CourseOption, 'name' | 'code'> };
type SubjectOption = { id: number; code: string; name: string; courses?: CourseOption[]; course_stages?: Array<{ id: number; code: string; name: string; course?: CourseOption }> };
type CourseStageRecord = { id: number; code: string; name: string; sequence_number: number; duration_months: number; certificate_enabled: boolean; requires_exam: boolean; subjects: SubjectOption[] };
type CoursePriceVersion = { id: number; amount: string; branch_id: number | null; version_number: number; effective_from: string; effective_to: string | null; status: string };
type CourseRecord = CourseOption & { description: string | null; duration_months: number; completion_period_months: number; course_mode: string; certificate_only: boolean; status: 'draft' | 'active' | 'inactive' | 'discontinued'; is_active: boolean; price_versions?: CoursePriceVersion[]; subjects: SubjectOption[]; stages?: CourseStageRecord[]; batches: BatchRecord[]; branches?: BranchOption[] };
type BatchRecord = { id: number; course_id: number; branch_id: number; code: string; name: string; admission_opens_on?: string | null; admission_closes_on?: string | null; starts_on: string; expected_ends_on?: string | null; actual_ends_on?: string | null; status: string; capacity: number | null; enrolled_students_count?: number; course?: CourseOption; branch?: BranchOption };
type SubjectRecord = SubjectOption & { description: string | null; is_active: boolean; teachers?: Array<{ id: number; full_name: string }> };
type SubjectAssignment = { subject_id: number; teaching_role: string; is_active: boolean; notes: string };
type TeacherRecord = { id: number; stuff_id: number | null; teacher_code: string; full_name: string; phone: string; email: string | null; qualification: string | null; specialization: string | null; designation: string | null; organization: string | null; bmdc_number: string | null; address: string | null; photo_path: string | null; photo_url: string | null; is_active: boolean; notes: string | null; subjects: Array<SubjectOption & { pivot: { teaching_role: string | null; is_active: boolean; notes: string | null } }>; branches: BranchOption[] };
type PageData<T> = { data: T[]; current_page: number; last_page: number; from: number | null; to: number | null; total: number };
type Section = 'courses' | 'batches' | 'subjects' | 'teachers';
type FormState = Record<string, unknown>;

export type ManagementPageProps = { branches: BranchOption[] };

const sections: Array<{ key: Section; label: string; icon: typeof GraduationCap }> = [
    { key: 'courses', label: 'Courses', icon: GraduationCap },
    { key: 'batches', label: 'Batches', icon: CalendarDays },
    { key: 'subjects', label: 'Modules & subjects', icon: BookOpen },
    { key: 'teachers', label: 'Teachers', icon: BriefcaseBusiness },
];

const sectionLabels: Record<Section, string> = {
    courses: 'course',
    batches: 'batch',
    subjects: 'subject or module',
    teachers: 'teacher',
};

/** Keep numbered pagination compact on large Academy catalog lists. */
function paginationItems(currentPage: number, lastPage: number): Array<number | '…'> {
    const visiblePageCount = 5;

    if (lastPage <= visiblePageCount + 1) {
        return Array.from({ length: lastPage }, (_, index) => index + 1);
    }

    const start = Math.min(Math.max(1, currentPage - Math.floor(visiblePageCount / 2)), lastPage - visiblePageCount + 1);
    const end = start + visiblePageCount - 1;
    const items: Array<number | '…'> = [];

    if (start > 1) {
        items.push(1);
        if (start > 2) items.push('…');
    }
    for (let pageNumber = start; pageNumber <= end; pageNumber += 1) items.push(pageNumber);
    if (end < lastPage) {
        if (end < lastPage - 1) items.push('…');
        items.push(lastPage);
    }

    return items;
}

/** Provides API-shaped defaults for the create dialog matching each resource. */
function todayDate(): string {
    const date = new Date();
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function createForm(section: Section): FormState {
    switch (section) {
        case 'courses':
            return { code: '', name: '', description: '', duration_months: 1, completion_period_months: 2, course_duration: 1, course_duration_unit: 'months', course_validity: 2, course_validity_unit: 'months', certificate_only: false, structure_type: 'semesters', stages: [{ name: 'Semester 1', duration: 1, duration_unit: 'months', requires_exam: false, certificate_enabled: false, subject_ids: [] }], subject_ids: [], course_mode: 'offline', is_active: true, price_effective_from: todayDate() };
        case 'batches':
            return { course_id: '', branch_id: '', code: '', name: '', admission_opens_on: '', admission_closes_on: '', starts_on: '', expected_ends_on: '', capacity: '', status: 'active', notes: '' };
        case 'subjects':
            return { code: '', name: '', description: '', is_active: true };
        case 'teachers':
            return { teacher_code: '', full_name: '', phone: '', email: '', qualification: '', specialization: '', designation: '', organization: '', bmdc_number: '', address: '', photo: null, photo_url: null, is_active: true, notes: '', subject_assignments: [], branch_ids: [] };
    }
}

export default function CatalogPage({ section, branches }: ManagementPageProps & { section: Section }) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const can = (permission: string) => auth.user.is_active === true && (
        auth.user.is_super_admin === true || auth.permission_keys?.includes(permission) === true
    );
    const sectionPermissions: Partial<Record<Section, { create: string; update: string; delete: string }>> = {
        courses: { create: 'academy.courses.create', update: 'academy.courses.update', delete: 'academy.courses.delete' },
        batches: { create: 'academy.batches.create', update: 'academy.batches.update', delete: 'academy.batches.delete' },
        subjects: { create: 'academy.subjects.create', update: 'academy.subjects.update', delete: 'academy.subjects.delete' },
        teachers: { create: 'academy.teachers.create', update: 'academy.teachers.update', delete: 'academy.teachers.delete' },
    };
    const canCreate = sectionPermissions[section] ? can(sectionPermissions[section]!.create) : true;
    const canUpdate = sectionPermissions[section] ? can(sectionPermissions[section]!.update) : true;
    const canDelete = sectionPermissions[section] ? can(sectionPermissions[section]!.delete) : true;
    const canCreateStage = can('academy.course_stages.create');
    const canUpdateStage = can('academy.course_stages.update');
    const canCreateBatch = can('academy.batches.create');
    const canDeleteBatch = can('academy.batches.delete');
    const title = sections.find((item) => item.key === section)!.label;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Academic management', href: '/academy/manage/courses' },
        { title, href: `/academy/manage/${section}` },
    ];
    const [records, setRecords] = useState<PageData<CourseRecord | BatchRecord | SubjectRecord | TeacherRecord>>({ data: [], current_page: 1, last_page: 1, from: null, to: null, total: 0 });
    const [courseOptions, setCourseOptions] = useState<CourseRecord[]>([]);
    const [subjectOptions, setSubjectOptions] = useState<SubjectRecord[]>([]);
    const [page, setPage] = useState(1);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [query, setQuery] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [editor, setEditor] = useState<{ section: Section; id: number | null; form: FormState } | null>(null);
    const [viewRecord, setViewRecord] = useState<{ section: Section; record: CourseRecord | BatchRecord | SubjectRecord | TeacherRecord } | null>(null);
    const [pendingCourseDelete, setPendingCourseDelete] = useState<{ id: number; label: string } | null>(null);
    const [pendingSubjectDelete, setPendingSubjectDelete] = useState<{ id: number; label: string } | null>(null);
    const [pendingBatchDelete, setPendingBatchDelete] = useState<{ id: number; courseId: number; label: string } | null>(null);
    const editorStages = Array.isArray(editor?.form.stages)
        ? editor.form.stages as Array<{ id?: number }>
        : [];
    const editorCanSubmit = editor
        ? editor.section === 'courses'
            ? can(editor.id === null ? 'academy.courses.create' : 'academy.courses.update')
                && (editor.id === null
                    ? editor.form.structure_type === 'single' || editorStages.length === 0 || can('academy.course_stages.create')
                    : !editorStages.some((stage) => stage.id !== undefined) || can('academy.course_stages.update'))
            : sectionPermissions[editor.section]
                ? can(sectionPermissions[editor.section]![editor.id === null ? 'create' : 'update'])
                : true
        : false;

    // Fetch only the resource for the current page.
    const reload = useCallback(async (target: Section, page: number) => {
        const search = (target === 'subjects' || target === 'batches') && searchTerm.trim() ? `&search=${encodeURIComponent(searchTerm.trim())}` : '';
        const result = await catalogPageRequest<PageData<CourseRecord | BatchRecord | SubjectRecord | TeacherRecord>>(`/api/v1/academy-catalog/${target}?page=${page}&per_page=15${search}`);
        setRecords(result);
    }, [searchTerm]);

    // Debounce catalog searches so each keystroke does not send a separate request.
    useEffect(() => {
        const timeout = window.setTimeout(() => {
            setSearchTerm(query);
            setPage(1);
        }, 300);

        return () => window.clearTimeout(timeout);
    }, [query]);

    useEffect(() => {
        const controller = new AbortController();
        async function loadPage() {
            setLoading(true);
            setError('');
            try {
                const search = (section === 'subjects' || section === 'batches') && searchTerm.trim() ? `&search=${encodeURIComponent(searchTerm.trim())}` : '';
                const result = await catalogPageRequest<PageData<CourseRecord | BatchRecord | SubjectRecord | TeacherRecord>>(`/api/v1/academy-catalog/${section}?page=${page}&per_page=15${search}`, { signal: controller.signal });
                if (!controller.signal.aborted) setRecords(result);
            } catch (requestError) {
                if (requestError instanceof DOMException && requestError.name === 'AbortError') return;
                setError(requestError instanceof Error ? requestError.message : 'Could not load Academy records.');
            } finally {
                if (!controller.signal.aborted) setLoading(false);
            }
        }
        void loadPage();
        return () => controller.abort();
    }, [section, page, searchTerm]);

    const currentRows = useMemo(() => {
        if (section === 'subjects' || section === 'batches' || !query.trim()) return records.data;

        const normalizedQuery = query.trim().toLowerCase();
        return records.data.filter((record) => JSON.stringify(record).toLowerCase().includes(normalizedQuery));
    }, [records.data, query, section]);


    async function loadCourseOptions() {
        const firstPage = await catalogPageRequest<PageData<CourseRecord>>('/api/v1/academy-catalog/courses?page=1&per_page=100');
        const remainingPages = await Promise.all(
            Array.from({ length: Math.max(0, firstPage.last_page - 1) }, (_, index) =>
                catalogPageRequest<PageData<CourseRecord>>(`/api/v1/academy-catalog/courses?page=${index + 2}&per_page=100`),
            ),
        );
        setCourseOptions([...firstPage.data, ...remainingPages.flatMap((page) => page.data)]);
    }

    async function loadSubjectOptions() {
        const page = await catalogPageRequest<PageData<SubjectRecord>>('/api/v1/academy-catalog/subjects?per_page=500');
        setSubjectOptions(page.data);
    }

    async function openCreate() {
        setError('');
        if (section === 'teachers') {
            try {
                await loadSubjectOptions();
            } catch (requestError) {
                setError(requestError instanceof Error ? requestError.message : 'Could not load modules for teacher assignments.');
                return;
            }
        } else if (section === 'courses') {
            try {
                await Promise.all([loadCourseOptions(), loadSubjectOptions()]);
            } catch (requestError) {
                setError(requestError instanceof Error ? requestError.message : 'Could not load course setup options.');
                return;
            }
        } else if (section === 'batches') {
            try {
                await loadCourseOptions();
            } catch (requestError) {
                setError(requestError instanceof Error ? requestError.message : 'Could not load courses for this record.');
                return;
            }
        }
        const form = createForm(section);
        if (section === 'batches') {
            // Preserve the branch selected from Academy settings while the user chooses a course.
            form.branch_id = new URLSearchParams(window.location.search).get('branch_id') ?? '';
        }
        setEditor({ section, id: null, form });
    }

    // Translate API relationship objects into the ID collections expected by edit controls.
    async function openEdit(id: number) {
        setError('');
        try {
            const { data } = await apiRequest<{ data: CourseRecord | BatchRecord | SubjectRecord | TeacherRecord }>(`/api/v1/academy-catalog/${section}/${id}`);
            let form: FormState;
            if (section === 'courses') {
                const course = data as CourseRecord;
                await loadSubjectOptions();
                const stages = course.stages ?? [];
                const singleStage = stages.length === 1 && stages[0].code === 'COURSE-SINGLE-SEMESTER' ? stages[0] : null;
                form = {
                    ...course,
                    course_duration: course.duration_months,
                    course_duration_unit: 'months',
                    course_validity: course.completion_period_months,
                    course_validity_unit: 'months',
                    structure_type: stages.length === 0 || (stages.length === 1 && stages[0].code === 'COURSE-SINGLE-SEMESTER') ? 'single' : 'semesters',
                    single_requires_exam: singleStage?.requires_exam ?? false,
                    // Pre-fill the editable field with the approved default fee active today.
                    default_price: currentCoursePriceVersion(course)?.amount ?? '',
                    price_effective_from: currentCoursePriceVersion(course)?.effective_from.slice(0, 10) ?? todayDate(),
                    stages: singleStage ? [] : stages.map((stage) => ({
                        id: stage.id,
                        name: stage.name,
                        duration: stage.duration_months,
                        duration_unit: 'months',
                        requires_exam: stage.requires_exam,
                        certificate_enabled: stage.certificate_enabled,
                        subject_ids: stage.subjects.map((subject) => subject.id),
                    })),
                    subject_ids: (singleStage?.subjects ?? course.subjects).map((subject) => subject.id),
                    branch_ids: (course.branches ?? []).map((branch) => branch.id),
                };
            } else if (section === 'batches') {
                const batch = data as BatchRecord;
                await loadCourseOptions();
                form = { ...batch, admission_opens_on: dateOnly(batch.admission_opens_on), admission_closes_on: dateOnly(batch.admission_closes_on), starts_on: dateOnly(batch.starts_on), expected_ends_on: dateOnly(batch.expected_ends_on), actual_ends_on: dateOnly(batch.actual_ends_on), capacity: batch.capacity ?? '' };
            } else if (section === 'subjects') {
                const subject = data as SubjectRecord;
                form = { ...subject };
            } else {
                await loadSubjectOptions();
                const teacher = data as TeacherRecord;
                form = {
                    ...teacher,
                    subject_assignments: teacher.subjects.map((subject) => ({ subject_id: subject.id, teaching_role: subject.pivot.teaching_role ?? '', is_active: subject.pivot.is_active, notes: subject.pivot.notes ?? '' })),
                    branch_ids: teacher.branches.map((branch) => branch.id),
                };
            }
            setEditor({ section, id, form });
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Could not load this record.');
        }
    }

    async function openView(id: number) {
        setError('');
        try {
            const { data } = await apiRequest<{ data: CourseRecord | BatchRecord | SubjectRecord | TeacherRecord }>(`/api/v1/academy-catalog/${section}/${id}`);
            setViewRecord({ section, record: data });
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Could not load this record.');
        }
    }

    /** Start a branch-specific batch from the course editor to extend course availability. */
    async function addCourseBatch(courseId: number): Promise<void> {
        try {
            await loadCourseOptions();
            const form = createForm('batches');
            form.course_id = courseId;
            setError('');
            setEditor({ section: 'batches', id: null, form });
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Could not load courses for a new batch.');
        }
    }

    async function deleteRecord(id: number, label: string, confirm = true) {
        if (confirm && !window.confirm(`Delete ${label}? This action cannot be undone.`)) return;
        setError('');
        setNotice('');
        try {
            const result = await apiRequest<{ message?: string }>(`/api/v1/academy-catalog/${section}/${id}`, { method: 'DELETE' });
            setNotice(result.message ?? `${sectionLabels[section]} deleted.`);
            await reload(section, page);
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Could not delete this record.');
        }
    }

    /** Delete a batch from its course editor, then refresh the parent course details. */
    async function deleteCourseBatch(): Promise<void> {
        if (!pendingBatchDelete) return;

        const target = pendingBatchDelete;
        setPendingBatchDelete(null);
        setError('');
        setNotice('');

        try {
            await apiRequest<{ message?: string }>(`/api/v1/academy-catalog/batches/${target.id}`, { method: 'DELETE' });
            setNotice(`${target.label} deleted.`);
            await reload('courses', page);
            await openEdit(target.courseId);
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Could not delete this batch.');
        }
    }

    function changeField(name: string, value: unknown) {
        setEditor((current) => {
            if (!current) return current;
            if (current.section === 'courses' && name === 'certificate_only' && Boolean(value)) {
                return { ...current, form: {
                    ...current.form,
                    certificate_only: true,
                    structure_type: 'semesters',
                    course_duration: 0,
                    course_validity: 0,
                    duration_months: 0,
                    completion_period_months: 0,
                    default_price: '',
                    subject_ids: [],
                    stages: [{ name: 'Certificate examination', duration: 0, duration_unit: 'months', requires_exam: true, certificate_enabled: true, subject_ids: [] }],
                } };
            }
            if (current.section === 'courses' && name === 'certificate_only' && !Boolean(value)) {
                return { ...current, form: {
                    ...current.form,
                    certificate_only: false,
                    course_duration: 1,
                    course_validity: 2,
                    duration_months: 1,
                    completion_period_months: 2,
                    stages: [{ name: 'Semester 1', duration: 1, duration_unit: 'months', requires_exam: false, certificate_enabled: false, subject_ids: [] }],
                } };
            }
            if (current.section === 'courses' && name === 'is_active') {
                const isActive = Boolean(value);
                return { ...current, form: { ...current.form, is_active: isActive, status: isActive ? 'active' : 'inactive' } };
            }

            return { ...current, form: { ...current.form, [name]: value } };
        });
    }

    // Convert numeric form values before sending JSON to the API validators.
    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!editor) return;
        setSaving(true);
        setError('');
        setNotice('');
        try {
            if (editor.section === 'courses' && editor.id === null) {
                await createCourseFromDialog(editor.form);
                setEditor(null);
                setNotice('Draft course and selected structure created. Add an Academic or Main certificate template before activating the course.');
                await reload('courses', page);
                return;
            }

            const payload = { ...editor.form };
            for (const numberField of ['course_id', 'branch_id', 'duration_months', 'completion_period_months', 'capacity']) {
                if (payload[numberField] === '') payload[numberField] = null;
                else if (payload[numberField] !== undefined && payload[numberField] !== null) payload[numberField] = Number(payload[numberField]);
            }
            // Institute ownership is supplied by the backend's single configured profile.
            delete payload.institute_id;
            const path = `/api/v1/academy-catalog/${editor.section}${editor.id ? `/${editor.id}` : ''}`;
            let result: { message?: string };
            const coursePrice = editor.section === 'courses' ? String(payload.default_price ?? '').trim() : '';
            const coursePriceEffectiveFrom = editor.section === 'courses'
                ? String(payload.price_effective_from ?? '').trim() || todayDate()
                : todayDate();
            if (editor.section === 'courses') {
                delete payload.default_price;
                delete payload.price_effective_from;
            }
            if (editor.section === 'teachers') {
                const formData = new FormData();
                const teacherPayload = { ...payload };
                delete teacherPayload.photo;
                delete teacherPayload.photo_path;
                delete teacherPayload.photo_url;
                formData.append('data', JSON.stringify(teacherPayload));
                if (payload.photo instanceof File) formData.append('photo', await optimizeTeacherPhoto(payload.photo));
                if (editor.id !== null) formData.append('_method', 'PUT');

                result = await apiRequest<{ message?: string }>(path, {
                    method: 'POST',
                    body: formData,
                });
            } else {
                result = await apiRequest<{ message?: string }>(path, {
                    method: editor.id ? 'PUT' : 'POST',
                    body: JSON.stringify(payload),
                });
            }
            if (editor.section === 'courses' && editor.id !== null && coursePrice !== '') {
                await apiRequest(`/api/v1/academic-fees/courses/${editor.id}/fee`, {
                    method: 'PUT',
                    body: JSON.stringify({ amount: coursePrice, effective_from: coursePriceEffectiveFrom }),
                });
            }
            if (editor.section === 'courses' && editor.id !== null && !payload.certificate_only && Array.isArray(payload.stages)) {
                // Stage links are synchronized on the stage endpoint, keeping modules independent.
                const stageAssignments = payload.stages as Array<{ id?: number; subject_ids?: number[]; requires_exam?: boolean; certificate_enabled?: boolean }>;
                await Promise.all(stageAssignments.filter((stage) => stage.id !== undefined).map((stage) =>
                    apiRequest(`/api/v1/academy-catalog/courses/${editor.id}/stages/${stage.id}`, {
                        method: 'PUT',
                        body: JSON.stringify({
                            subject_ids: stage.subject_ids ?? [],
                            requires_exam: stage.requires_exam ?? false,
                            certificate_enabled: stage.certificate_enabled ?? false,
                        }),
                    }),
                ));
            }
            setEditor(null);
            setNotice(result.message ?? `${sectionLabels[editor.section]} ${editor.id ? 'updated' : 'created'} successfully.`);
            await reload(editor.section, page);
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Could not save this record.');
        } finally {
            setSaving(false);
        }
    }

    /** Create a course and attach existing reusable modules through course or stage pivots. */
    async function createCourseFromDialog(form: FormState): Promise<void> {
        const asMonths = (value: unknown, unit: unknown) => {
            const amount = Number(value);
            return Math.max(1, Math.ceil(unit === 'days' ? amount / 30 : amount));
        };
        const certificateOnly = Boolean(form.certificate_only);
        const durationMonths = certificateOnly ? 0 : asMonths(form.course_duration, form.course_duration_unit);
        const validityMonths = certificateOnly ? 0 : asMonths(form.course_validity, form.course_validity_unit);
        const courseResult = await apiRequest<{ data: CourseRecord }>('/api/v1/academy-catalog/courses', {
            method: 'POST',
            body: JSON.stringify({
                code: form.code,
                name: form.name,
                description: form.description || null,
                certificate_only: certificateOnly,
                duration_months: durationMonths,
                completion_period_months: validityMonths,
                course_mode: form.course_mode ?? 'offline',
                // Courses begin in setup until staff attach an Academic or Main certificate template.
                status: 'draft',
                structure_type: certificateOnly ? 'semesters' : form.structure_type ?? 'semesters',
                single_requires_exam: form.structure_type === 'single' && Boolean(form.single_requires_exam),
                is_available_for_enrollment: false,
                subject_ids: !certificateOnly && form.structure_type === 'single' && Array.isArray(form.subject_ids) ? form.subject_ids : [],
                branch_ids: Array.isArray(form.branch_ids) ? form.branch_ids : [],
            }),
        });
        const course = courseResult.data;
        const defaultPrice = String(form.default_price ?? '').trim();
        if (!certificateOnly && defaultPrice !== '') {
            await apiRequest(`/api/v1/academic-fees/courses/${course.id}/fee`, {
                method: 'PUT',
                body: JSON.stringify({ amount: defaultPrice, effective_from: String(form.price_effective_from ?? '').trim() || todayDate() }),
            });
        }

        const stages = !certificateOnly && form.structure_type === 'semesters' && Array.isArray(form.stages)
            ? form.stages as Array<{ name: string; duration: number; duration_unit: string; requires_exam?: boolean; certificate_enabled?: boolean; subject_ids: number[] }>
            : [];
        for (const [index, stage] of stages.entries()) {
            await apiRequest(`/api/v1/academy-catalog/courses/${course.id}/stages`, {
                method: 'POST',
                body: JSON.stringify({
                    code: `${String(form.code).slice(0, 235)}-SEM-${String(index + 1).padStart(2, '0')}`,
                    name: stage.name,
                    sequence_number: index + 1,
                    duration_months: asMonths(stage.duration, stage.duration_unit),
                    is_mandatory: true,
                    requires_exam: stage.requires_exam ?? false,
                    certificate_enabled: stage.certificate_enabled ?? false,
                    is_active: true,
                    subject_ids: stage.subject_ids,
                }),
            });
        }
    }

    function changePage(nextPage: number) {
        setPage(nextPage);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${title} | CMUD`} />
            <main className="min-h-screen bg-[#F7F9FC] px-4 py-6 text-slate-800 sm:px-7 lg:px-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    <header className="relative flex flex-col justify-between gap-4 rounded-3xl bg-gradient-to-r from-[#102D52] to-[#176C7A] p-6 text-white shadow-lg sm:flex-row sm:items-end sm:p-8">
                        <div>
                            <div className="mb-3 flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-cyan-100 uppercase"><Settings2 size={15} /> Academy workspace</div>
                            <div className="flex flex-wrap items-center gap-3">
                                <h1 className="text-3xl font-semibold tracking-tight">{title}</h1>
                                {section !== 'subjects' && <span className="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1.5 text-sm font-medium" aria-live="polite"><span className="text-cyan-100">Total {title.toLowerCase()}</span><span className="font-semibold text-white">{loading ? '?' : records.total.toLocaleString()}</span></span>}
                            </div>
                            <p className="mt-2 max-w-xl text-sm text-cyan-50/85">Manage {title.toLowerCase()} and their academic records.</p>
                        </div>
                        {canCreate && <button type="button" onClick={openCreate} className={`inline-flex h-11 items-center justify-center gap-2 self-start rounded-xl bg-white px-4 text-sm font-semibold text-[#153B5B] shadow-sm transition hover:bg-cyan-50 sm:self-center ${section === 'courses' ? 'sm:absolute sm:top-1/2 sm:right-8 sm:-translate-y-1/2' : ''}`}><Plus size={17} /> Add {section === 'courses' ? 'course' : sectionLabels[section]}</button>}
                    </header>

                    {error && <div role="alert" className="flex items-start justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><span>{error}</span><button type="button" onClick={() => setError('')} aria-label="Dismiss error"><X size={16} /></button></div>}
                    {notice && <div role="status" className="flex items-start justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"><span>{notice}</span><button type="button" onClick={() => setNotice('')} aria-label="Dismiss message"><X size={16} /></button></div>}

                    <section className="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                        <div className="flex flex-col justify-between gap-4 border-b border-slate-100 p-5 sm:flex-row sm:items-center sm:px-6">
                            <div><h2 className="text-lg font-semibold text-[#17375C]">{sections.find((item) => item.key === section)?.label}</h2><p className="mt-1 text-xs text-slate-500">Create, update, and maintain Academy records.</p></div>
                            <label className="relative block sm:w-72"><Search className="absolute top-1/2 left-3 -translate-y-1/2 text-slate-400" size={16} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder={`Search ${sectionLabels[section]} records...`} className="h-10 w-full rounded-xl border border-slate-200 bg-white pr-3 pl-9 text-sm outline-none focus:border-[#16828D] focus:ring-3 focus:ring-[#16828D]/10" /></label>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[760px] text-left">
                                <thead className="bg-slate-50 text-[10px] font-bold tracking-[0.12em] text-slate-400 uppercase"><tr>{tableHeaders(section).map((title) => <th key={title} className="px-5 py-3">{title}</th>)}<th className="px-5 py-3 text-right">Actions</th></tr></thead>
                                <tbody className="divide-y divide-slate-100">
                                    {loading ? <tr><td colSpan={6} className="px-5 py-14 text-center text-sm text-slate-500"><span className="inline-flex items-center gap-2"><LoaderCircle size={16} className="animate-spin" /> Loading records...</span></td></tr>
                                        : currentRows.length ? currentRows.map((record) => <ManagementRow key={`${section}-${record.id}`} section={section} record={record} canUpdate={canUpdate} canDelete={canDelete} onView={() => void openView(record.id)} onEdit={() => void openEdit(record.id)} onDelete={() => section === 'courses' ? setPendingCourseDelete({ id: record.id, label: recordLabel(section, record) }) : void deleteRecord(record.id, recordLabel(section, record))} />)
                                            : <tr><td colSpan={6} className="px-5 py-16 text-center"><span className="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-slate-400"><Layers3 size={20} /></span><p className="mt-3 text-sm font-semibold text-[#17375C]">No {sectionLabels[section]} records found</p><p className="mt-1 text-xs text-slate-500">Add a record to get started, or adjust your search.</p></td></tr>}
                                </tbody>
                            </table>
                        </div>

                        <footer className="flex flex-col justify-between gap-3 border-t border-slate-100 px-5 py-4 text-xs text-slate-500 sm:flex-row sm:items-center sm:px-6">
                            <span>Showing <strong className="text-slate-700">{records.from ?? 0}–{records.to ?? 0}</strong> of <strong className="text-slate-700">{records.total}</strong> {sectionLabels[section]} records</span>
                            <div className="flex items-center gap-1" aria-label="Academy record pages">
                                <button type="button" disabled={loading || records.current_page <= 1} onClick={() => changePage(Math.max(1, records.current_page - 1))} aria-label="Previous page" className="grid h-8 w-8 place-items-center rounded-lg border border-slate-200 text-slate-500 disabled:text-slate-300"><ChevronLeft size={16} /></button>
                                {paginationItems(records.current_page, records.last_page).map((item, index) => item === '…'
                                    ? <span key={`ellipsis-${index}`} className="px-1 text-slate-400" aria-hidden="true">…</span>
                                    : <button key={item} type="button" disabled={loading} aria-current={item === records.current_page ? 'page' : undefined} onClick={() => changePage(item)} className={`grid h-8 min-w-8 place-items-center rounded-lg px-2 ${item === records.current_page ? 'bg-[#1B365D] font-semibold text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50'}`}>{item}</button>)}
                                <button type="button" disabled={loading || records.current_page >= records.last_page} onClick={() => changePage(Math.min(records.last_page, records.current_page + 1))} aria-label="Next page" className="grid h-8 w-8 place-items-center rounded-lg border border-slate-200 text-slate-500 disabled:text-slate-300"><ChevronRight size={16} /></button>
                            </div>
                        </footer>
                    </section>
                </div>
            </main>

            {editor && <EditorModal section={editor.section} id={editor.id} form={editor.form} branches={branches} courses={courseOptions} subjects={subjectOptions} saving={saving} error={error} canSubmit={editorCanSubmit} canCreateStage={canCreateStage} canCreateBatch={canCreateBatch} canDeleteBatch={canDeleteBatch} onChange={changeField} onClose={() => setEditor(null)} onDelete={editor.id === null || !canDelete ? undefined : editor.section === 'courses' ? () => setPendingCourseDelete({ id: editor.id!, label: String(editor.form.name ?? 'this course') }) : editor.section === 'subjects' ? () => setPendingSubjectDelete({ id: editor.id!, label: String(editor.form.name ?? 'this module') }) : undefined} onDeleteBatch={(batch) => editor.id !== null && setPendingBatchDelete({ id: batch.id, courseId: editor.id, label: batch.name })} onAddCourseBatch={(courseId) => void addCourseBatch(courseId)} onSubmit={submit} />}
            {pendingCourseDelete && can('academy.courses.delete') && <ConfirmationModal title="Delete course?" message={`Delete “${pendingCourseDelete.label}”? This cannot be undone.`} confirmLabel="Delete course" onCancel={() => setPendingCourseDelete(null)} onConfirm={() => { const target = pendingCourseDelete; setPendingCourseDelete(null); setEditor(null); void deleteRecord(target.id, target.label, false); }} />}
            {pendingSubjectDelete && <ConfirmationModal title="Delete module?" message={`Delete “${pendingSubjectDelete.label}”? Modules assigned to courses, stages, or teachers cannot be deleted.`} confirmLabel="Delete module" onCancel={() => setPendingSubjectDelete(null)} onConfirm={() => { const target = pendingSubjectDelete; setPendingSubjectDelete(null); setEditor(null); void deleteRecord(target.id, target.label, false); }} />}
            {pendingBatchDelete && canDeleteBatch && <ConfirmationModal title="Delete batch?" message={`Delete “${pendingBatchDelete.label}”? This cannot be undone. Batches with enrollments or academic records cannot be deleted.`} confirmLabel="Delete batch" onCancel={() => setPendingBatchDelete(null)} onConfirm={() => void deleteCourseBatch()} />}
            {viewRecord && <RecordDetailsModal section={viewRecord.section} record={viewRecord.record} onClose={() => setViewRecord(null)} />}
        </AppLayout>
    );
}

/** Resize large teacher portraits below the PHP upload limit before sending multipart data. */
async function optimizeTeacherPhoto(file: File): Promise<File> {
    const maximumBytes = 1_700_000;
    if (file.size <= maximumBytes) return file;

    const image = await createImageBitmap(file);
    try {
        const maximumDimension = 1600;
        let scale = Math.min(1, maximumDimension / Math.max(image.width, image.height));

        while (scale >= 0.25) {
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(image.width * scale));
            canvas.height = Math.max(1, Math.round(image.height * scale));
            const context = canvas.getContext('2d');
            if (!context) throw new Error('Your browser could not prepare this teacher photo.');
            context.drawImage(image, 0, 0, canvas.width, canvas.height);

            for (const quality of [0.86, 0.76, 0.66, 0.56]) {
                const blob = await new Promise<Blob>((resolve, reject) => {
                    canvas.toBlob((result) => result ? resolve(result) : reject(new Error('Your browser could not prepare this teacher photo.')), 'image/jpeg', quality);
                });
                if (blob.size <= maximumBytes) {
                    return new File([blob], 'teacher-photo.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                }
            }

            scale *= 0.8;
        }

        throw new Error('This photo is too large to prepare for upload. Choose a smaller image.');
    } finally {
        image.close();
    }
}

function tableHeaders(section: Section): string[] {
    switch (section) {
        case 'courses': return ['Course', 'Course price', 'Duration', 'Modules', 'Branches', 'Status'];
        case 'batches': return ['Batch', 'Course', 'Branch', 'Starts', 'Students / capacity', 'Status'];
        case 'subjects': return ['Module / subject', 'Code', 'Status'];
        case 'teachers': return ['Teacher', 'Status', 'Phone', 'Modules / subjects', 'Branches'];
    }
}

/** Display the approved default course fee that applies today, if it is configured. */
function currentCoursePrice(course: CourseRecord): string {
    const price = currentCoursePriceVersion(course);
    return price ? Number(price.amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'Not set';
}

/** Select the current approved default fee, with the newest version taking precedence. */
function currentCoursePriceVersion(course: CourseRecord): CoursePriceVersion | undefined {
    const today = new Date().toISOString().slice(0, 10);
    return (Array.isArray(course.price_versions) ? course.price_versions : [])
        .filter((version) => version.branch_id === null
            && version.status === 'approved'
            && version.effective_from.slice(0, 10) <= today
            && (!version.effective_to || version.effective_to.slice(0, 10) >= today))
        .sort((left, right) => right.effective_from.localeCompare(left.effective_from) || right.version_number - left.version_number)[0];
}

function recordLabel(section: Section, record: CourseRecord | BatchRecord | SubjectRecord | TeacherRecord): string {
    if (section === 'courses') return (record as CourseRecord).name;
    if (section === 'batches') return (record as BatchRecord).name;
    if (section === 'subjects') return (record as SubjectRecord).name;
    return (record as TeacherRecord).full_name;
}

/** API date casts may include a time component; date inputs require YYYY-MM-DD. */
function dateOnly(value: string | null | undefined): string {
    return value ? value.slice(0, 10) : '';
}

/** Summarize the pivot assignments without implying that a module owns a course. */
function subjectAssignmentLabels(subject: SubjectOption): string[] {
    const courseLabels = (subject.courses ?? []).map((course) => course.name);
    const stageLabels = (subject.course_stages ?? []).map((stage) =>
        `${stage.course?.name ?? 'Course'} · ${stage.name}`,
    );

    return [...new Set([...courseLabels, ...stageLabels])];
}

function ManagementRow({ section, record, canUpdate, canDelete, onView, onEdit, onDelete }: { section: Section; record: CourseRecord | BatchRecord | SubjectRecord | TeacherRecord; canUpdate: boolean; canDelete: boolean; onView: () => void; onEdit: () => void; onDelete: () => void }) {
    const cells: ReactNode[] = [];
    if (section === 'courses') {
        const course = record as CourseRecord;
        const branchNames = (course.branches ?? []).map((branch) => branch.name);
        cells.push(<CellTitle key="title" title={course.name} subtitle={course.certificate_only ? `${course.code} · Certificate only` : course.code} />, <span key="price" className="text-sm font-medium text-slate-700">{course.certificate_only ? 'No price' : currentCoursePrice(course)}</span>, <span key="duration" className="text-sm text-slate-600">{course.certificate_only ? 'No duration' : `${course.duration_months} mo · max ${course.completion_period_months} mo`}</span>, <span key="modules" className="inline-flex items-center gap-1.5 text-sm text-slate-600"><BookOpen size={14} /> {course.subjects?.length ?? 0}</span>, <span key="branches" className="max-w-56 text-sm text-slate-600" title={branchNames.join(', ')}>{branchNames.join(', ') || (course.certificate_only ? 'No branches assigned' : 'No batches yet')}</span>, <StatusBadge key="status" active={course.is_active} />);
    } else if (section === 'batches') {
        const batch = record as BatchRecord;
        const capacity = batch.capacity === null ? 'Unlimited' : batch.capacity;
        cells.push(<CellTitle key="title" title={batch.name} subtitle={batch.code} />, <span key="course" className="text-sm text-slate-600">{batch.course?.name ?? '—'}</span>, <span key="branch" className="inline-flex items-center gap-1.5 rounded-full bg-cyan-50 px-2.5 py-1 text-xs font-semibold text-cyan-900"><MapPin size={13} aria-hidden="true" />{batch.branch?.name ?? 'Branch unavailable'}</span>, <span key="starts" className="text-sm text-slate-600">{batch.starts_on}</span>, <span key="enrollment-count" className="text-sm font-medium text-slate-700">{batch.enrolled_students_count ?? 0}<span className="text-slate-400"> / {capacity}</span></span>, <StatusBadge key="status" label={batch.status} active={batch.status === 'active' || batch.status === 'open'} />);
    } else if (section === 'subjects') {
        const subject = record as SubjectRecord;
        cells.push(<CellTitle key="title" title={subject.name} subtitle={subject.description ?? 'Independent module'} />, <span key="code" className="font-mono text-xs text-slate-600">{subject.code}</span>, <StatusBadge key="status" active={subject.is_active} />);
    } else {
        const teacher = record as TeacherRecord;
        cells.push(<CellTitle key="title" title={teacher.full_name} subtitle={teacher.teacher_code} />, <StatusBadge key="status" active={teacher.is_active} />, <span key="phone" className="text-sm text-slate-600">{teacher.phone}</span>, <span key="subjects" className="text-sm text-slate-600">{teacher.subjects?.length ?? 0} modules / subjects</span>, <span key="branches" className="text-sm text-slate-600">{teacher.branches?.length ?? 0} branches</span>);
    }

    const iconOnlyView = true;
    return <tr className="transition hover:bg-slate-50/70">{cells.map((cell, index) => <td key={index} className="px-5 py-4">{cell}</td>)}<td className="px-5 py-4"><div className="flex justify-end gap-1"><button type="button" onClick={onView} aria-label="View record" title="View" className={`grid h-8 w-8 place-items-center rounded-lg text-[#087586] hover:bg-cyan-50 ${iconOnlyView ? '' : 'inline-flex gap-1 px-2 text-xs font-semibold'}`}><Eye size={14} />{!iconOnlyView && 'View'}</button>{canUpdate && <button type="button" onClick={onEdit} aria-label="Edit record" title="Edit" className="grid h-8 w-8 place-items-center rounded-lg text-slate-500 hover:bg-cyan-50 hover:text-[#087586]"><Pencil size={15} /></button>}{canDelete && section !== 'courses' && section !== 'subjects' && <button type="button" onClick={onDelete} aria-label="Delete record" title="Delete" className="grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-rose-50 hover:text-rose-600"><Trash2 size={15} /></button>}</div></td></tr>;
}

/** Read-only detail dialog showing the selected record and its linked records. */
function RecordDetailsModal({ section, record, onClose }: { section: Section; record: CourseRecord | BatchRecord | SubjectRecord | TeacherRecord; onClose: () => void }) {
    const details: Array<[string, ReactNode]> = [];
    if (section === 'courses') {
        const course = record as CourseRecord;
        const price = currentCoursePriceVersion(course);
        details.push(['Course code', course.code], ['Name', course.name], ['Course type', course.certificate_only ? 'Certificate only' : 'Standard course'], ['Course price', price ? `BDT ${Number(price.amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : 'Not set'], ['Price effective from', price?.effective_from.slice(0, 10) ?? '—'], ['Price scope', price ? 'Default for all branches without a branch-specific fee' : '—'], ['Mode', course.course_mode], ['Duration', course.certificate_only ? 'Not applicable' : `${course.duration_months} months`], ['Completion period', course.certificate_only ? 'Not applicable' : `${course.completion_period_months} months`], ['Status', course.is_active ? 'Active' : 'Inactive'], ['Description', course.description || '—']);
    } else if (section === 'batches') {
        const batch = record as BatchRecord;
        details.push(['Batch code', batch.code], ['Name', batch.name], ['Course', batch.course ? `${batch.course.name} (${batch.course.code})` : '—'], ['Branch', batch.branch?.name ?? '—'], ['Status', batch.status], ['Enrolled students', String(batch.enrolled_students_count ?? 0)], ['Capacity', batch.capacity?.toString() ?? 'Unlimited'], ['Admission opens', dateOnly(batch.admission_opens_on) || '—'], ['Admission closes', dateOnly(batch.admission_closes_on) || '—'], ['Starts', dateOnly(batch.starts_on)], ['Expected end', dateOnly(batch.expected_ends_on) || 'Open-ended'], ['Actual end', dateOnly(batch.actual_ends_on) || '—']);
    } else if (section === 'subjects') {
        const subject = record as SubjectRecord;
        details.push(['Module code', subject.code], ['Name', subject.name], ['Status', subject.is_active ? 'Active' : 'Inactive'], ['Description', subject.description || '—'], ['Assigned teachers', subject.teachers?.map((teacher) => teacher.full_name).join(', ') || 'None']);
    } else {
        const teacher = record as TeacherRecord;
        details.push(['Teacher code', teacher.teacher_code], ['Name', teacher.full_name], ['Phone', teacher.phone], ['Email', teacher.email || '—'], ['Qualification', teacher.qualification || '—'], ['Specialization', teacher.specialization || '—'], ['Designation', teacher.designation || '—'], ['Organization', teacher.organization || '—'], ['BMDC number', teacher.bmdc_number || '—'], ['Status', teacher.is_active ? 'Active' : 'Inactive'], ['Branches', teacher.branches?.map((branch) => branch.name).join(', ') || 'None'], ['Notes', teacher.notes || '—']);
    }

    return <div className="fixed inset-0 z-[60] flex items-center justify-center overflow-y-auto bg-[#10233B]/55 p-4 backdrop-blur-[1px]" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) onClose(); }}>
        <section role="dialog" aria-modal="true" aria-labelledby="academy-record-title" className="my-auto max-h-[calc(100vh-2rem)] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white shadow-2xl">
            <header className="sticky top-0 z-10 flex items-center justify-between border-b border-slate-100 bg-white px-6 py-5"><div><p className="text-[10px] font-bold tracking-[0.15em] text-[#087586] uppercase">Academy record</p><h2 id="academy-record-title" className="mt-1 text-lg font-semibold text-[#17375C]">{recordLabel(section, record)}</h2></div><button type="button" onClick={onClose} aria-label="Close record details" className="rounded-lg p-2 text-slate-400 hover:bg-slate-100"><X size={18} /></button></header>
            {section === 'teachers' && (() => {
                const teacher = record as TeacherRecord;
                return <section aria-label="Teacher profile photo" className="flex items-center gap-4 border-b border-slate-100 bg-slate-50/70 px-6 py-5">
                    {teacher.photo_url
                        ? <img src={teacher.photo_url} alt={`${teacher.full_name} profile`} className="size-24 rounded-full border border-slate-200 bg-white object-cover shadow-sm" />
                        : <span className="grid size-24 place-items-center rounded-full border border-slate-200 bg-white text-3xl font-semibold text-[#087586]">{teacher.full_name.slice(0, 1).toUpperCase()}</span>}
                    <div><p className="font-semibold text-[#17375C]">{teacher.full_name}</p><p className="mt-1 text-sm text-slate-500">{teacher.photo_url ? 'Profile photo' : 'No profile photo uploaded'}</p></div>
                </section>;
            })()}
            <dl className="grid gap-4 p-6 sm:grid-cols-2">{details.map(([label, value]) => <div key={label} className="min-w-0 rounded-xl border border-slate-100 bg-slate-50/70 p-3"><dt className="text-[10px] font-semibold tracking-wide text-slate-400 uppercase">{label}</dt><dd className="mt-1.5 break-words text-sm text-slate-700">{value}</dd></div>)}</dl>
            {section === 'subjects' && <SubjectCourseAssignments subject={record as SubjectRecord} />}
            {section === 'courses' && <CourseRelationships course={record as CourseRecord} />}
            {section === 'teachers' && <TeacherSubjectAssignments teacher={record as TeacherRecord} />}
            <footer className="flex justify-end border-t border-slate-100 px-6 py-4"><button type="button" onClick={onClose} className="rounded-lg bg-[#17375C] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#254878]">Close</button></footer>
        </section>
    </div>;
}

/** Shows the reusable module's direct course links and semester/stage links in its view dialog. */
function SubjectCourseAssignments({ subject }: { subject: SubjectRecord }) {
    const courses = subject.courses ?? [];
    const stages = subject.course_stages ?? [];
    const hasAssignments = courses.length > 0 || stages.length > 0;

    return <section aria-labelledby="subject-course-assignments-title" className="mx-6 mb-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
        <header className="flex items-center justify-between border-b border-slate-100 bg-slate-50/70 px-4 py-3">
            <div className="flex items-center gap-2"><BookOpen size={16} className="text-[#087586]" /><h3 id="subject-course-assignments-title" className="text-sm font-semibold text-[#17375C]">Assigned courses and stages</h3></div>
            <span className="rounded-full bg-cyan-50 px-2.5 py-1 text-xs font-semibold text-[#087586]">{new Set([...courses.map((course) => course.id), ...stages.map((stage) => stage.course?.id).filter((id): id is number => id !== undefined)]).size}</span>
        </header>
        {hasAssignments ? <div className="grid gap-4 p-4 sm:grid-cols-2">
            {courses.length > 0 && <div><h4 className="mb-2 text-xs font-semibold text-slate-500">Direct course assignments</h4><ul className="space-y-2">{courses.map((course) => <li key={course.id} className="rounded-lg border border-slate-100 bg-slate-50 px-3 py-2"><p className="text-sm font-medium text-slate-700">{course.name}</p><p className="mt-0.5 font-mono text-[11px] text-slate-500">{course.code}</p></li>)}</ul></div>}
            {stages.length > 0 && <div><h4 className="mb-2 text-xs font-semibold text-slate-500">Stage / semester assignments</h4><ul className="space-y-2">{stages.map((stage) => <li key={stage.id} className="rounded-lg border border-slate-100 bg-slate-50 px-3 py-2"><p className="text-sm font-medium text-slate-700">{stage.course?.name ?? 'Course'} · {stage.name}</p><p className="mt-0.5 font-mono text-[11px] text-slate-500">{stage.course?.code ?? 'Course code unavailable'} · {stage.code}</p></li>)}</ul></div>}
        </div> : <p className="px-4 py-5 text-sm text-slate-500">This module is not currently assigned to a course or stage.</p>}
    </section>;
}

/** Presents a course's linked modules and batches as separate, scannable lists. */
function CourseRelationships({ course }: { course: CourseRecord }) {
    const stages = [...(course.stages ?? [])].sort((left, right) => left.sequence_number - right.sequence_number);
    const modules = [...new Map([...(course.subjects ?? []), ...stages.flatMap((stage) => stage.subjects ?? [])].map((module) => [module.id, module])).values()];
    const batches = (course.batches ?? []).filter((batch) => ['active', 'open', 'upcoming', 'ongoing'].includes(batch.status.toLowerCase()));
        const branches = course.branches ?? [];

    return <div className="space-y-5 px-6 pb-6">
        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <header className="border-b border-slate-100 bg-slate-50/70 px-4 py-3"><h3 className="text-sm font-semibold text-[#17375C]">Branches offering this course</h3></header>
            {branches.length ? <ul className="flex flex-wrap gap-2 p-4">{branches.map((branch) => <li key={branch.id} className="rounded-full bg-cyan-50 px-3 py-1.5 text-sm font-medium text-cyan-900">{branch.name}</li>)}</ul> : <p className="px-4 py-5 text-sm text-slate-500">No branches are assigned to this course yet.</p>}
        </section>
        <section aria-labelledby="course-modules-title" className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <header className="flex items-center justify-between border-b border-slate-100 bg-slate-50/70 px-4 py-3">
                <div className="flex items-center gap-2"><BookOpen size={16} className="text-[#087586]" /><h3 id="course-modules-title" className="text-sm font-semibold text-[#17375C]">Modules / subjects</h3></div>
                <span className="rounded-full bg-cyan-50 px-2.5 py-1 text-xs font-semibold text-[#087586]">{modules.length}</span>
            </header>
            {stages.length ? <div className="space-y-3 p-4">{stages.map((stage) => <section key={stage.id} className="rounded-xl border border-slate-200 bg-white">
                <header className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/60 px-3 py-2.5"><div><h4 className="text-sm font-semibold text-[#17375C]">{stage.name}</h4><p className="mt-0.5 text-xs text-slate-500">{stage.duration_months} months · {stage.subjects.length} modules</p></div><div className="flex flex-wrap gap-2"><span className={`rounded-full px-2.5 py-1 text-[11px] font-semibold ${stage.requires_exam ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-500'}`}>{stage.requires_exam ? 'Exam required' : 'No exam required'}</span><span className={`rounded-full px-2.5 py-1 text-[11px] font-semibold ${stage.certificate_enabled ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'}`}>{stage.certificate_enabled ? 'Certificate available' : 'No certificate'}</span></div></header>
                {stage.subjects.length ? <ul className="divide-y divide-slate-100">{stage.subjects.map((module) => <li key={module.id} className="flex items-center justify-between gap-3 px-3 py-2.5"><span className="min-w-0 truncate text-sm font-medium text-slate-700">{module.name}</span><span className="shrink-0 rounded-md bg-slate-100 px-2 py-1 font-mono text-[11px] text-slate-500">{module.code}</span></li>)}</ul> : <p className="px-3 py-3 text-sm text-slate-500">No modules assigned to this semester.</p>}
            </section>)}</div> : modules.length ? <ul className="divide-y divide-slate-100">{modules.map((module) => <li key={module.id} className="flex items-center justify-between gap-3 px-4 py-3"><span className="min-w-0 truncate text-sm font-medium text-slate-700">{module.name}</span><span className="shrink-0 rounded-md bg-slate-100 px-2 py-1 font-mono text-[11px] text-slate-500">{module.code}</span></li>)}</ul> : <p className="px-4 py-5 text-sm text-slate-500">No modules or subjects are linked to this course yet.</p>}
        </section>
        <section aria-labelledby="course-batches-title" className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <header className="flex items-center justify-between border-b border-slate-100 bg-slate-50/70 px-4 py-3">
                <div className="flex items-center gap-2"><CalendarDays size={16} className="text-[#087586]" /><h3 id="course-batches-title" className="text-sm font-semibold text-[#17375C]">Batches</h3></div>
                <span className="rounded-full bg-cyan-50 px-2.5 py-1 text-xs font-semibold text-[#087586]">{batches.length}</span>
            </header>
            {batches.length ? <ul className="divide-y divide-slate-100">{batches.map((batch) => <li key={batch.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                <div className="min-w-0"><p className="truncate text-sm font-medium text-slate-700">{batch.name}</p><p className="mt-1 text-xs text-slate-500">{batch.code}{batch.branch?.name ? ` · ${batch.branch.name}` : ''}{batch.starts_on ? ` · Starts ${dateOnly(batch.starts_on)}` : ''}</p></div>
                <div className="flex items-center gap-2"><span className="text-xs text-slate-500">{batch.enrolled_students_count ?? 0} students / {batch.capacity != null ? `${batch.capacity} seats` : 'No capacity limit'}</span><StatusBadge label={batch.status} active={batch.status === 'active' || batch.status === 'open'} /></div>
            </li>)}</ul> : <p className="px-4 py-5 text-sm text-slate-500">No batches have been created for this course yet.</p>}
        </section>
    </div>;
}

/** Lists every course batch in the edit dialog and exposes its confirmed delete action. */
function CourseBatchManager({ courseId, batches, canCreateBatch, canDeleteBatch, onDelete, onAddBatch }: { courseId: number; batches: BatchRecord[]; canCreateBatch: boolean; canDeleteBatch: boolean; onDelete: (batch: BatchRecord) => void; onAddBatch: (courseId: number) => void }) {
    return <section aria-labelledby="course-batch-management-title" className="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <header className="flex items-center justify-between border-b border-slate-100 bg-slate-50/70 px-4 py-3">
            <div><h3 id="course-batch-management-title" className="text-sm font-semibold text-[#17375C]">Course batches</h3><p className="mt-1 text-xs text-slate-500">Branches are assigned separately above; batches define each branch’s schedule and capacity.</p></div>
            <div className="flex items-center gap-2"><span className="rounded-full bg-cyan-50 px-2.5 py-1 text-xs font-semibold text-[#087586]">{batches.length}</span>{canCreateBatch && <button type="button" onClick={() => onAddBatch(courseId)} className="rounded-lg bg-[#17375C] px-3 py-2 text-xs font-semibold text-white">Add batch / branch</button>}</div>
        </header>
        {batches.length ? <ul className="divide-y divide-slate-100">{batches.map((batch) => <li key={batch.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div className="min-w-0"><p className="truncate text-sm font-medium text-slate-700">{batch.name}</p><p className="mt-1 text-xs text-slate-500">{batch.code} · {batch.status} · {batch.enrolled_students_count ?? 0} enrolled · {batch.capacity == null ? 'No capacity limit' : `Capacity ${batch.capacity}`}</p></div>
            {canDeleteBatch && <button type="button" onClick={() => onDelete(batch)} aria-label={`Delete batch ${batch.name}`} title="Delete batch" className="grid h-9 w-9 place-items-center rounded-lg text-rose-600 hover:bg-rose-50"><Trash2 size={16} /></button>}
        </li>)}</ul> : <p className="px-4 py-5 text-sm text-slate-500">No batches are assigned to this course.</p>}
    </section>;
}

/** Shows the independent modules assigned to a teacher and their course placements. */
function TeacherSubjectAssignments({ teacher }: { teacher: TeacherRecord }) {
    const assignedSubjects = teacher.subjects ?? [];

    return <section aria-labelledby="teacher-subject-assignments-title" className="px-6 pb-6">
        <div className="mb-3 flex items-center justify-between gap-3"><div><h3 id="teacher-subject-assignments-title" className="text-sm font-semibold text-[#17375C]">Assigned modules / subjects</h3><p className="mt-1 text-xs text-slate-500">These are the subjects assigned directly to this teacher.</p></div><span className="rounded-full bg-cyan-50 px-2.5 py-1 text-xs font-semibold text-[#087586]">{assignedSubjects.length} assigned</span></div>
        {assignedSubjects.length ? <ul className="grid gap-3 sm:grid-cols-2">{assignedSubjects.map((subject) => <li key={subject.id} className="rounded-xl border border-slate-200 bg-white p-4"><div className="flex items-start justify-between gap-3"><div className="min-w-0"><p className="truncate text-sm font-semibold text-slate-700">{subject.name}</p><p className="mt-1 font-mono text-[11px] text-slate-500">{subject.code}</p><p className="mt-2 text-xs text-slate-500">Assigned in: {subjectAssignmentLabels(subject).join(', ') || 'No course or stage yet'}</p></div><StatusBadge label={subject.pivot.is_active ? 'Active' : 'Inactive'} active={subject.pivot.is_active} /></div>{subject.pivot.teaching_role && <p className="mt-3 text-xs text-slate-600">Teaching role: {subject.pivot.teaching_role}</p>}</li>)}</ul> : <p className="rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">No modules or subjects are assigned to this teacher.</p>}
    </section>;
}

function EditorModal({ section, id, form, branches, courses, subjects, saving, error, canSubmit, canCreateStage, canCreateBatch, canDeleteBatch, onChange, onClose, onDelete, onDeleteBatch, onAddCourseBatch, onSubmit }: { section: Section; id: number | null; form: FormState; branches: BranchOption[]; courses: CourseRecord[]; subjects: SubjectRecord[]; saving: boolean; error: string; canSubmit: boolean; canCreateStage: boolean; canCreateBatch: boolean; canDeleteBatch: boolean; onChange: (name: string, value: unknown) => void; onClose: () => void; onDelete?: () => void; onDeleteBatch: (batch: BatchRecord) => void; onAddCourseBatch: (courseId: number) => void; onSubmit: (event: FormEvent<HTMLFormElement>) => void }) {
    const title = `${id ? 'Edit' : 'Add'} ${sectionLabels[section]}`;
    const [photoPreview, setPhotoPreview] = useState<string | null>(null);
    useEffect(() => {
        if (!(form.photo instanceof File)) {
            setPhotoPreview(null);
            return;
        }

        const previewUrl = URL.createObjectURL(form.photo);
        setPhotoPreview(previewUrl);
        return () => URL.revokeObjectURL(previewUrl);
    }, [form.photo]);
    const input = (name: string, label: string, type = 'text', required = false, extra: Record<string, string> = {}) => <FormInput key={name} name={name} label={label} type={type} required={required} value={form[name] == null ? '' : String(form[name])} extra={extra} onChange={(value) => onChange(name, type === 'number' ? (value === '' ? '' : Number(value)) : value)} />;
    const select = (name: string, label: string, options: Array<{ id: number | string; name: string }>, required = false, afterChange?: (value: string) => void, disabled = false) => <label key={name} className="block text-xs font-medium text-slate-600">{label}{required && <span className="ml-1 text-rose-500">*</span>}{section === 'batches' ? <div className="mt-1.5"><FormSelect required={required} disabled={disabled} value={String(form[name] ?? '')} placeholder={`Select ${label.toLowerCase()}`} options={options.map((option) => ({ value: String(option.id), label: option.name }))} onChange={(value) => { onChange(name, value ? Number(value) : ''); afterChange?.(value); }} /></div> : <select required={required} disabled={disabled} value={String(form[name] ?? '')} onChange={(event) => { const value = event.target.value; onChange(name, value ? Number(value) : ''); afterChange?.(value); }} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-[#16828D] disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400"><option value="">Select {label.toLowerCase()}</option>{options.map((option) => <option key={option.id} value={option.id}>{option.name}</option>)}</select>}</label>;

    const selectedBatchCourse = section === 'batches' ? courses.find((course) => course.id === Number(form.course_id)) : undefined;
    // Keep an existing batch's branch visible even when its course offering was removed.
    const batchBranches = section === 'batches' && id !== null
        ? (form.branch ? [form.branch as BranchOption] : branches.filter((branch) => branch.id === Number(form.branch_id)))
        : selectedBatchCourse
        ? branches.filter((branch) => branch.is_active && (selectedBatchCourse.branches ?? []).some((assignedBranch) => assignedBranch.id === branch.id && assignedBranch.is_active !== false))
        : [];

    function toggleId(field: string, idValue: number, checked: boolean) {
        const current = Array.isArray(form[field]) ? form[field] as number[] : [];
        onChange(field, checked ? [...current, idValue] : current.filter((value) => value !== idValue));
    }

    function toggleTeacherSubject(subjectId: number, checked: boolean) {
        const current = Array.isArray(form.subject_assignments) ? form.subject_assignments as SubjectAssignment[] : [];
        const next = checked
            ? [...current, { subject_id: subjectId, teaching_role: '', is_active: true, notes: '' }]
            : current.filter((assignment) => assignment.subject_id !== subjectId);
        onChange('subject_assignments', next);
    }

    function updateTeacherSubject(subjectId: number, field: keyof SubjectAssignment, value: string | boolean) {
        const current = Array.isArray(form.subject_assignments) ? form.subject_assignments as SubjectAssignment[] : [];
        onChange('subject_assignments', current.map((assignment) => assignment.subject_id === subjectId ? { ...assignment, [field]: value } : assignment));
    }

    return <div className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-[#10233B]/55 p-4 backdrop-blur-[1px]" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) onClose(); }}>
        <section role="dialog" aria-modal="true" aria-labelledby="academy-editor-title" className="my-auto max-h-[calc(100vh-2rem)] w-full max-w-3xl overflow-y-auto rounded-2xl bg-[#F8FAFC] shadow-2xl">
            <header className="sticky top-0 z-10 flex items-center justify-between border-b border-slate-100 bg-white px-6 py-5"><div><p className="text-[10px] font-bold tracking-[0.15em] text-[#087586] uppercase">Academy catalog</p><h2 id="academy-editor-title" className="mt-1 text-lg font-semibold text-[#17375C]">{title}</h2></div><button type="button" onClick={onClose} aria-label="Close form" className="rounded-lg p-2 text-slate-400 hover:bg-slate-100"><X size={18} /></button></header>
            <form onSubmit={onSubmit} className="space-y-5 p-6">
                {error && <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{error}</p>}
                {section === 'courses' && <>
                    <CourseSetupForm form={form} branches={branches} subjects={subjects} select={select} input={input} onChange={onChange} toggleId={toggleId} canAddStage={id === null && canCreateStage} isCreating={id === null} />
                    {id !== null && <CourseBatchManager courseId={id} batches={Array.isArray(form.batches) ? form.batches as BatchRecord[] : []} canCreateBatch={canCreateBatch} canDeleteBatch={canDeleteBatch} onDelete={onDeleteBatch} onAddBatch={onAddCourseBatch} />}
                </>}
                {section === 'batches' && <div className="grid gap-4 sm:grid-cols-2">
                    <div className="rounded-xl border border-cyan-100 bg-cyan-50/60 p-4 sm:col-span-2">{select('course_id', 'Assign batch to course', courses.filter((course) => !course.certificate_only), true, (value) => { const nextCourse = courses.find((course) => course.id === Number(value)); const currentBranchId = Number(form.branch_id); if (id === null && (!nextCourse || !(nextCourse.branches ?? []).some((branch) => branch.id === currentBranchId))) onChange('branch_id', ''); })}<p className="mt-2 text-xs text-slate-600">This batch links the course to one branch. That branch then shows the course as available for enrollment.</p></div>{select('branch_id', 'Branch', batchBranches, true, undefined, id !== null || !selectedBatchCourse)}{input('code', 'Batch code', 'text', true)}{input('name', 'Batch name', 'text', true)}{input('admission_opens_on', 'Admission opens', 'date')}{input('admission_closes_on', 'Admission closes', 'date')}{input('starts_on', 'Starts on', 'date', true)}<div>{input('expected_ends_on', 'Expected end date (optional)', 'date')}<p className="mt-1 text-[11px] text-slate-500">Leave blank for an open-ended batch.</p></div>{input('actual_ends_on', 'Actual end date', 'date')}{input('capacity', 'Student capacity (blank means unlimited)', 'number', false, { min: '1' })}
                    <label className="block text-xs font-medium text-slate-600">Batch status<div className="mt-1.5"><FormSelect required value={String(form.status ?? 'active')} placeholder="Select batch status" options={['active', 'open', 'upcoming', 'ongoing', 'inactive', 'completed', 'cancelled'].map((status) => ({ value: status, label: status.charAt(0).toUpperCase() + status.slice(1) }))} onChange={(value) => onChange('status', value)} /></div></label>
                    <div className="sm:col-span-2">{input('notes', 'Notes')}</div>
                </div>}
                {section === 'subjects' && <div className="grid gap-4 sm:grid-cols-2">
                    <p className="rounded-lg bg-cyan-50 px-3 py-2 text-xs text-cyan-900 sm:col-span-2">Modules are independent records. Assign them to courses or semesters from course setup.</p>{input('code', 'Module code', 'text', true)}{input('name', 'Module / subject name', 'text', true)}<div className="sm:col-span-2">{input('description', 'Description')}</div>
                    <SelectTextField label="Subject status" value={form.is_active === false ? 'inactive' : 'active'} options={['active', 'inactive']} onChange={(value) => onChange('is_active', value === 'active')} />
                </div>}
                {section === 'teachers' && <div className="grid gap-4 sm:grid-cols-2">
                    <div className="flex items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 sm:col-span-2">
                        {photoPreview || typeof form.photo_url === 'string' ? <img src={photoPreview ?? String(form.photo_url)} alt="Teacher profile preview" className="size-20 rounded-full border border-slate-200 object-cover" /> : <span className="grid size-20 shrink-0 place-items-center rounded-full bg-cyan-50 text-2xl font-semibold text-[#087586]">{String(form.full_name || 'T').slice(0, 1).toUpperCase()}</span>}
                        <label className="block flex-1 text-xs font-medium text-slate-600">Profile photo (optional)
                            <input type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => onChange('photo', event.target.files?.[0] ?? null)} className="mt-2 block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-cyan-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-[#087586] hover:file:bg-cyan-100" />
                            <span className="mt-1 block text-[11px] text-slate-500">JPG, PNG, or WebP. Larger photos are resized automatically before upload. Selecting a new image replaces the current photo.</span>
                        </label>
                    </div>
                    {input('teacher_code', 'Teacher code', 'text', true)}{input('full_name', 'Full name', 'text', true)}{input('phone', 'Phone', 'tel', true)}{input('email', 'Email', 'email')}{input('qualification', 'Qualification')}{input('specialization', 'Specialization')}{input('designation', 'Designation')}{input('organization', 'Organization')}{input('bmdc_number', 'BMDC number')}<div className="sm:col-span-2">{input('address', 'Address')}</div><div className="sm:col-span-2">{input('notes', 'Notes')}</div>
                    <div className="sm:col-span-2"><CheckList title="Branch assignments" options={branches} selected={Array.isArray(form.branch_ids) ? form.branch_ids as number[] : []} onToggle={(branchId, checked) => toggleId('branch_ids', branchId, checked)} emptyText="No branches are available." /></div>
                    <div className="sm:col-span-2"><SearchableMultiSelect title="Assigned modules / subjects" options={subjects} selected={Array.isArray(form.subject_assignments) ? (form.subject_assignments as SubjectAssignment[]).map((assignment) => assignment.subject_id) : []} onToggle={toggleTeacherSubject} emptyText="Create modules / subjects first to assign them to a teacher." /></div>
                    {Array.isArray(form.subject_assignments) && (form.subject_assignments as SubjectAssignment[]).map((assignment) => {
                        const module = subjects.find((subject) => subject.id === assignment.subject_id);
                        return <div key={assignment.subject_id} className="sm:col-span-2 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2">
                            <div className="sm:col-span-2"><p className="text-sm font-semibold text-slate-700">{module?.name ?? 'Selected module'}</p><p className="mt-1 text-xs text-slate-500">{module ? subjectAssignmentLabels(module).join(', ') || 'Independent module' : 'Module unavailable'}{module?.code ? ` · ${module.code}` : ''}</p></div>
                            <FormInput name={`teaching_role_${assignment.subject_id}`} label="Teaching role" type="text" required={false} value={assignment.teaching_role} extra={{}} onChange={(value) => updateTeacherSubject(assignment.subject_id, 'teaching_role', value)} />
                            <BooleanField label="Assignment is active" checked={assignment.is_active} onChange={(checked) => updateTeacherSubject(assignment.subject_id, 'is_active', checked)} />
                            <div className="sm:col-span-2"><FormInput name={`assignment_notes_${assignment.subject_id}`} label="Assignment notes" type="text" required={false} value={assignment.notes} extra={{}} onChange={(value) => updateTeacherSubject(assignment.subject_id, 'notes', value)} /></div>
                        </div>;
                    })}
                    <div className="sm:col-span-2"><BooleanField label="Teacher is active" checked={Boolean(form.is_active)} onChange={(checked) => onChange('is_active', checked)} /></div>
                </div>}
                <footer className="sticky bottom-0 flex justify-between gap-2 border-t border-slate-200 bg-[#F8FAFC] pt-4">{onDelete ? <button type="button" onClick={onDelete} className="inline-flex items-center gap-2 rounded-lg border border-rose-200 bg-white px-4 py-2.5 text-sm font-semibold text-rose-600 hover:bg-rose-50"><Trash2 size={15} /> Delete {section === 'courses' ? 'course' : 'module'}</button> : <span /> }<div className="flex gap-2"><button type="button" onClick={onClose} className="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</button>{canSubmit && <button type="submit" disabled={saving} className="inline-flex items-center gap-2 rounded-lg bg-[#17375C] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#254878] disabled:opacity-60">{saving && <LoaderCircle size={15} className="animate-spin" />}{saving ? 'Saving...' : id ? 'Save changes' : 'Create record'}</button>}</div></footer>
            </form>
        </section>
    </div>;
}

/** UI-only course structure builder; these draft fields are not persisted yet. */
function CourseSetupForm({ form, branches, subjects, select, input, onChange, toggleId, canAddStage, isCreating }: {
    form: FormState;
    branches: BranchOption[];
    subjects: SubjectOption[];
    select: (name: string, label: string, options: Array<{ id: number | string; name: string }>, required?: boolean, afterChange?: (value: string) => void) => ReactNode;
    input: (name: string, label: string, type?: string, required?: boolean, extra?: Record<string, string>) => ReactNode;
    onChange: (name: string, value: unknown) => void;
    toggleId: (field: string, idValue: number, checked: boolean) => void;
    canAddStage: boolean;
    isCreating: boolean;
}) {
    const stages = Array.isArray(form.stages) ? form.stages as Array<{ name: string; duration: number; duration_unit: string; requires_exam?: boolean; certificate_enabled?: boolean; subject_ids: number[] }> : [];
    const modules = subjects;
    const availableBranches = branches;
    const selectedBranchIds = Array.isArray(form.branch_ids) ? form.branch_ids as number[] : [];
    const assignedBranches = availableBranches.filter((branch) => selectedBranchIds.includes(branch.id));
    const unassignedBranches = availableBranches.filter((branch) => !selectedBranchIds.includes(branch.id));
    const allBranchesSelected = availableBranches.length > 0 && unassignedBranches.length === 0;
    const setStage = (index: number, patch: Partial<(typeof stages)[number]>) => onChange('stages', stages.map((stage, current) => current === index ? { ...stage, ...patch } : stage));
    const durationField = (field: string, unitField: string, label: string) => <div className="grid grid-cols-[1fr_120px] gap-2">
        <label className="block text-xs font-medium text-slate-600">{label}<input type="number" min="1" required value={String(form[field] ?? 1)} onChange={(event) => onChange(field, Number(event.target.value))} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm" /></label>
        <SelectTextField label="Unit" value={String(form[unitField] ?? 'months')} options={['days', 'months']} onChange={(value) => onChange(unitField, value)} />
    </div>;

    return <div className="grid gap-5">
        <div className="grid gap-4 sm:grid-cols-2">
            {input('code', 'Course code', 'text', true)}{input('name', 'Course name', 'text', true)}
            <div className="sm:col-span-2"><label className={`flex items-center gap-3 rounded-xl border border-slate-200 px-3 py-3 text-sm font-medium text-slate-700 ${isCreating ? 'cursor-pointer' : 'cursor-not-allowed opacity-70'}`}><input type="checkbox" checked={Boolean(form.certificate_only)} disabled={!isCreating} onChange={(event) => onChange('certificate_only', event.target.checked)} className="size-4 rounded border-slate-300 text-[#087586] focus:ring-[#087586]" /><span>Certificate only (no price, duration, batch, or modules){!isCreating && <span className="ml-2 text-xs font-normal text-slate-500">Course type is fixed after creation.</span>}</span></label></div>
            {form.certificate_only ? <p className="rounded-lg bg-cyan-50 px-3 py-2 text-xs text-cyan-900 sm:col-span-2">This course uses one required exam stage and the standard certificate roster. Assign branches, then add an active Academic or Main certificate template before activation.</p> : <>
                {input('default_price', 'Default course price (BDT)', 'number', false, { min: '0.01', step: '0.01' })}
                {input('price_effective_from', 'Effective course price date', 'date')}
                <p className="text-xs text-slate-500 sm:col-span-2">Saving a price creates or updates the approved default fee version from this date. Existing enrollments keep their recorded fee.</p>
                {durationField('course_duration', 'course_duration_unit', 'Course duration')}{durationField('course_validity', 'course_validity_unit', 'Course validity')}
            </>}
            <SelectTextField label="Course mode" value={String(form.course_mode ?? 'offline')} options={['online', 'offline', 'dual']} onChange={(value) => onChange('course_mode', value)} />
            <div className="sm:col-span-2">{input('description', 'Description')}</div>
        </div>
        <section className="rounded-2xl border border-slate-200 bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div><h3 className="text-sm font-semibold text-[#17375C]">Course branch assignments</h3><p className="mt-1 text-xs text-slate-500">Add or remove the branches where this course is offered. Save the course to apply your changes.</p></div>
                <label className="block min-w-52 text-xs font-medium text-slate-600">Add branch
                    <select aria-label="Add branch to course" value="" disabled={availableBranches.length === 0} onChange={(event) => {
                        if (event.target.value === 'all') {
                            onChange('branch_ids', availableBranches.map((branch) => branch.id));
                            return;
                        }
                        const branchId = Number(event.target.value);
                        if (branchId && !selectedBranchIds.includes(branchId)) onChange('branch_ids', [...selectedBranchIds, branchId]);
                    }} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-[#16828D] disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400">
                        <option value="">{unassignedBranches.length ? 'Choose a branch' : 'All branches assigned'}</option>
                        <option value="all" disabled={allBranchesSelected}>All branches</option>
                        {unassignedBranches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
                    </select>
                </label>
            </div>
            {allBranchesSelected ? <ul className="mt-4 flex flex-wrap gap-2" aria-label="Assigned course branches"><li className="inline-flex items-center gap-1 rounded-full border border-cyan-100 bg-cyan-50 py-1 pl-3 pr-1 text-sm font-medium text-cyan-900"><span>All branches ({availableBranches.length})</span><button type="button" aria-label="Remove all branches from course" onClick={() => onChange('branch_ids', [])} className="grid size-7 place-items-center rounded-full text-cyan-800 hover:bg-cyan-100"><X size={14} /></button></li></ul> : assignedBranches.length ? <ul className="mt-4 flex flex-wrap gap-2" aria-label="Assigned course branches">{assignedBranches.map((branch) => <li key={branch.id} className="inline-flex items-center gap-1 rounded-full border border-cyan-100 bg-cyan-50 py-1 pl-3 pr-1 text-sm font-medium text-cyan-900"><span>{branch.name}</span><button type="button" aria-label={`Remove ${branch.name} from course`} onClick={() => onChange('branch_ids', selectedBranchIds.filter((branchId) => branchId !== branch.id))} className="grid size-7 place-items-center rounded-full text-cyan-800 hover:bg-cyan-100"><X size={14} /></button></li>)}</ul> : <p className="mt-4 rounded-lg border border-dashed border-slate-200 px-3 py-4 text-center text-xs text-slate-500">No branches are available for this system.</p>}
        </section>
        <section className="rounded-2xl border border-slate-200 bg-white p-4">
            <h3 className="text-sm font-semibold text-[#17375C]">Course structure</h3>
            {form.certificate_only ? <p className="mt-1 text-xs text-slate-600">One active certificate examination stage is created automatically. Modules and additional stages are not used.</p> : <>
                <p className="mt-1 text-xs text-slate-500">Choose multiple semesters with modules assigned to each, or a single module semester.</p>
                <div className="mt-3 flex gap-2">{[['semesters', 'Multiple semesters'], ['single', 'No semesters']].map(([value, label]) => <button key={value} type="button" onClick={() => onChange('structure_type', value)} className={`rounded-lg border px-3 py-2 text-xs font-semibold ${form.structure_type === value ? 'border-[#087586] bg-cyan-50 text-[#087586]' : 'border-slate-200 text-slate-600'}`}>{label}</button>)}</div>
                {form.structure_type === 'single' && <div className="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4"><BooleanField label="Exam required" checked={Boolean(form.single_requires_exam)} onChange={(checked) => onChange('single_requires_exam', checked)} /><p className="mt-1 text-xs text-slate-600">When enabled, paid active enrollments appear in the exam roster once the course duration is complete.</p></div>}
            </>}
        </section>
        {!form.certificate_only && form.structure_type === 'semesters' ? <div className="space-y-3">
            {stages.map((stage, index) => <section key={index} className="rounded-2xl border border-slate-200 bg-white p-4">
                <div className="flex items-center justify-between"><h4 className="text-sm font-semibold text-[#17375C]">Semester {index + 1}</h4>{stages.length > 1 && <button type="button" onClick={() => onChange('stages', stages.filter((_, current) => current !== index))} className="text-xs text-rose-600">Remove</button>}</div>
                <div className="mt-3 grid gap-3 sm:grid-cols-2"><FormInput name={`stage-${index}`} label="Semester name" type="text" required value={stage.name} extra={{}} onChange={(value) => setStage(index, { name: value })} />
                    <div className="grid grid-cols-[1fr_120px] gap-2"><FormInput name={`stage-duration-${index}`} label="Semester duration" type="number" required value={String(stage.duration)} extra={{ min: '1' }} onChange={(value) => setStage(index, { duration: Number(value) })} /><SelectTextField label="Unit" value={stage.duration_unit} options={['days', 'months']} onChange={(value) => setStage(index, { duration_unit: value })} /></div>
                    <div className="sm:col-span-2">
                        <label className={`flex cursor-pointer items-center justify-between gap-4 rounded-xl border p-4 transition ${stage.requires_exam ? 'border-amber-300 bg-amber-50' : 'border-slate-200 bg-slate-50 hover:border-slate-300'}`}>
                            <span>
                                <span className="block text-sm font-semibold text-[#17375C]">Exam required for this semester</span>
                                <span className="mt-1 block text-xs text-slate-600">{stage.requires_exam ? 'Students must pass an exam for this semester to meet exam and certificate requirements.' : 'No exam result is required for this semester.'}</span>
                            </span>
                            <span className="flex shrink-0 items-center gap-2">
                                <span className={`text-xs font-semibold ${stage.requires_exam ? 'text-amber-700' : 'text-slate-500'}`}>{stage.requires_exam ? 'Exam required' : 'Exam optional'}</span>
                                <input
                                    type="checkbox"
                                    aria-label={`Exam required for ${stage.name || `Semester ${index + 1}`}`}
                                    checked={Boolean(stage.requires_exam)}
                                    onChange={(event) => setStage(index, { requires_exam: event.target.checked })}
                                    className="size-5 rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                                />
                            </span>
                        </label>
                    </div>
                    <div className="sm:col-span-2">
                        <label className={`flex cursor-pointer items-center justify-between gap-4 rounded-xl border p-4 transition ${stage.certificate_enabled ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200 bg-slate-50 hover:border-slate-300'}`}>
                            <span>
                                <span className="block text-sm font-semibold text-[#17375C]">Certificate for this semester</span>
                                <span className="mt-1 block text-xs text-slate-600">{stage.certificate_enabled ? 'A certificate is required when this semester is completed.' : 'No certificate will be issued for this semester.'}</span>
                            </span>
                            <span className="flex shrink-0 items-center gap-2">
                                <span className={`text-xs font-semibold ${stage.certificate_enabled ? 'text-emerald-700' : 'text-slate-500'}`}>
                                    {stage.certificate_enabled ? 'Certificate required' : 'No certificate'}
                                </span>
                                <input
                                    type="checkbox"
                                    aria-label={`Certificate required for ${stage.name || `Semester ${index + 1}`}`}
                                    checked={Boolean(stage.certificate_enabled)}
                                    onChange={(event) => setStage(index, { certificate_enabled: event.target.checked })}
                                    className="size-5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                />
                            </span>
                        </label>
                    </div>
                    <div className="sm:col-span-2"><CheckList title="Modules in this semester" options={modules} selected={stage.subject_ids} onToggle={(subjectId, checked) => setStage(index, { subject_ids: checked ? [...stage.subject_ids, subjectId] : stage.subject_ids.filter((id) => id !== subjectId) })} emptyText="No modules loaded. They can be assigned after the course is created." /></div>
                </div>
            </section>)}
            {canAddStage && <button type="button" onClick={() => onChange('stages', [...stages, { name: `Semester ${stages.length + 1}`, duration: 1, duration_unit: 'months', requires_exam: false, certificate_enabled: false, subject_ids: [] }])} className="rounded-lg border border-dashed border-[#087586]/50 px-3 py-2 text-xs font-semibold text-[#087586]">+ Add semester</button>}
        </div> : !form.certificate_only ? <CheckList title="Course modules / subjects" options={modules} selected={Array.isArray(form.subject_ids) ? form.subject_ids as number[] : []} onToggle={(id, checked) => toggleId('subject_ids', id, checked)} emptyText="No modules loaded. They can be assigned after the course is created." /> : null}
        {!form.certificate_only && <p className="rounded-lg bg-cyan-50 px-3 py-2 text-xs text-cyan-900">Module selection links existing modules to the course or semester. It does not create duplicate module records.</p>}
        {isCreating ? <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">New courses start as drafts. Add an Academic or Main certificate template in Certificate Management before activating the course.</p> : <div className="grid gap-3 sm:grid-cols-2"><BooleanField label="Course is active" checked={Boolean(form.is_active)} onChange={(checked) => onChange('is_active', checked)} /><BooleanField label="Available for student enrollment" checked={Boolean(form.is_available_for_enrollment)} onChange={(checked) => onChange('is_available_for_enrollment', checked)} /></div>}
    </div>;
}

function ConfirmationModal({ title, message, confirmLabel, onCancel, onConfirm }: { title: string; message: string; confirmLabel: string; onCancel: () => void; onConfirm: () => void }) {
    return <div className="fixed inset-0 z-[80] flex items-center justify-center bg-[#10233B]/60 p-4 backdrop-blur-sm" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) onCancel(); }}>
        <section role="alertdialog" aria-modal="true" aria-labelledby="confirm-delete-title" className="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
            <h2 id="confirm-delete-title" className="text-lg font-semibold text-[#17375C]">{title}</h2>
            <p className="mt-2 text-sm leading-6 text-slate-600">{message}</p>
            <div className="mt-6 flex justify-end gap-2"><button type="button" onClick={onCancel} className="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</button><button type="button" onClick={onConfirm} className="rounded-lg bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-700">{confirmLabel}</button></div>
        </section>
    </div>;
}

function FormInput({ name, label, type, required, value, extra, onChange }: { name: string; label: string; type: string; required: boolean; value: string; extra: Record<string, string>; onChange: (value: string) => void }) {
    return <label className="block text-xs font-medium text-slate-600">{label}{required && <span className="ml-1 text-rose-500">*</span>}<input id={name} name={name} type={type} required={required} value={value} onChange={(event) => onChange(event.target.value)} {...extra} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-[#16828D] focus:ring-3 focus:ring-[#16828D]/10" /></label>;
}

function SelectTextField({ label, value, options, onChange }: { label: string; value: string; options: string[]; onChange: (value: string) => void }) {
    return <label className="block text-xs font-medium text-slate-600">{label}<select value={value} onChange={(event) => onChange(event.target.value)} className="mt-1.5 h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm outline-none focus:border-[#16828D]">{options.map((option) => <option key={option} value={option}>{option.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())}</option>)}</select></label>;
}

function CheckList({ title, options, selected, onToggle, emptyText }: { title: string; options: PickerOption[]; selected: number[]; onToggle: (id: number, checked: boolean) => void; emptyText: string }) {
    return <div className="rounded-xl border border-slate-200 bg-white p-4"><h3 className="text-xs font-semibold text-slate-700">{title}</h3>{options.length ? <div className="mt-3 grid max-h-48 gap-2 overflow-y-auto sm:grid-cols-2">{options.map((option) => <label key={option.id} className="flex items-center gap-2 rounded-lg px-2 py-1.5 text-xs text-slate-600 hover:bg-slate-50"><input type="checkbox" checked={selected.includes(option.id)} onChange={(event) => onToggle(option.id, event.target.checked)} className="rounded border-slate-300 text-[#087586] focus:ring-[#087586]" /><span className="min-w-0 truncate">{option.name}</span>{option.code && <span className="ml-auto shrink-0 font-mono text-[10px] text-slate-400">{option.code}</span>}</label>)}</div> : <p className="mt-2 text-xs text-slate-400">{emptyText}</p>}</div>;
}

/** Searchable multi-select keeps the module catalog manageable during teacher allocation. */
function SearchableMultiSelect({ title, options, selected, onToggle, emptyText }: { title: string; options: PickerOption[]; selected: number[]; onToggle: (id: number, checked: boolean) => void; emptyText: string }) {
    const [search, setSearch] = useState('');
    const [open, setOpen] = useState(false);
    const pickerRef = useRef<HTMLDivElement>(null);
    const matchingOptions = options.filter((option) => `${option.name} ${option.code ?? ''} ${option.course?.name ?? ''} ${option.course?.code ?? ''}`.toLowerCase().includes(search.trim().toLowerCase()));
    const selectedOptions = options.filter((option) => selected.includes(option.id));

    useEffect(() => {
        if (!open) return;

        // Close the results when a pointer action happens outside this picker.
        function closeOnOutsidePointer(event: PointerEvent) {
            if (event.target instanceof Node && !pickerRef.current?.contains(event.target)) setOpen(false);
        }

        document.addEventListener('pointerdown', closeOnOutsidePointer);
        return () => document.removeEventListener('pointerdown', closeOnOutsidePointer);
    }, [open]);

    return <div ref={pickerRef} className="rounded-xl border border-slate-200 bg-white p-4">
        <div className="flex items-center justify-between gap-3"><div><h3 className="text-xs font-semibold text-slate-700">{title}</h3><p className="mt-1 text-[11px] text-slate-500">Search and select one or more modules.</p></div><span className="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600">{selected.length} selected</span></div>
        <div className="relative mt-3">
            <Search size={15} className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-slate-400" />
            <input type="search" value={search} onFocus={() => setOpen(true)} onChange={(event) => { setSearch(event.target.value); setOpen(true); }} onKeyDown={(event) => { if (event.key === 'Escape') setOpen(false); if (event.key === 'Enter' && matchingOptions[0]) { event.preventDefault(); onToggle(matchingOptions[0].id, !selected.includes(matchingOptions[0].id)); } }} placeholder="Search modules by name or code" aria-label={`Search ${title.toLowerCase()}`} aria-expanded={open} className="h-10 w-full rounded-lg border border-slate-200 bg-white pr-3 pl-9 text-sm outline-none placeholder:text-slate-400 focus:border-[#16828D] focus:ring-3 focus:ring-[#16828D]/10" />
            {open && <div className="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg" role="listbox" aria-multiselectable="true" aria-label={title}>
                {matchingOptions.length ? matchingOptions.map((option) => {
                    const isSelected = selected.includes(option.id);
                    return <button key={option.id} type="button" role="option" aria-selected={isSelected} onMouseDown={(event) => event.preventDefault()} onClick={() => onToggle(option.id, !isSelected)} className="flex w-full items-center gap-3 px-3 py-2.5 text-left hover:bg-cyan-50 focus:bg-cyan-50 focus:outline-none">
                        <span className={`grid h-4 w-4 shrink-0 place-items-center rounded border ${isSelected ? 'border-[#087586] bg-[#087586] text-white' : 'border-slate-300 text-transparent'}`}><Check size={12} /></span>
                        <span className="min-w-0 flex-1"><span className="block truncate text-sm text-slate-700">{option.name}</span>{option.course && <span className="block truncate text-[10px] text-slate-400">{option.course.name}</span>}</span><span className="shrink-0 font-mono text-[10px] text-slate-400">{option.code}</span>
                    </button>;
                }) : <p className="px-3 py-3 text-sm text-slate-500">{options.length ? 'No matching modules found.' : emptyText}</p>}
            </div>}
        </div>
        {selectedOptions.length > 0 && <ul className="mt-3 flex flex-wrap gap-2" aria-label="Selected modules">{selectedOptions.map((option) => <li key={option.id} className="inline-flex max-w-full items-center gap-1.5 rounded-full border border-cyan-100 bg-cyan-50 py-1 pl-3 pr-1 text-xs text-[#17636D]"><span className="truncate">{option.name}</span><button type="button" onClick={() => onToggle(option.id, false)} aria-label={`Remove ${option.name}`} className="grid h-6 w-6 shrink-0 place-items-center rounded-full hover:bg-cyan-100"><X size={13} /></button></li>)}</ul>}
        {open && <button type="button" onClick={() => setOpen(false)} className="mt-2 text-[11px] font-medium text-[#087586] hover:underline">Close module list</button>}
    </div>;
}

function BooleanField({ label, checked, onChange }: { label: string; checked: boolean; onChange: (checked: boolean) => void }) {
    return <label className="inline-flex items-center gap-2 text-xs font-medium text-slate-600"><input type="checkbox" checked={checked} onChange={(event) => onChange(event.target.checked)} className="rounded border-slate-300 text-[#087586] focus:ring-[#087586]" />{label}</label>;
}

function CellTitle({ title, subtitle }: { title: string; subtitle: string }) {
    return <div className="min-w-40"><p className="text-sm font-semibold text-[#17375C]">{title}</p><p className="mt-1 text-xs text-slate-400">{subtitle}</p></div>;
}

function StatusBadge({ active, label = active ? 'Active' : 'Inactive' }: { active: boolean; label?: string }) {
    return <span className={`inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold ${active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'}`}>{label}</span>;
}

