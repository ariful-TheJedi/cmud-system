export type RoutineType = 'course' | 'all_classes';
export type PublicationStatus = 'draft' | 'published';
export type ArchiveRoutineType = RoutineType | 'mixed';

export type RoutinePortion = {
    room_number: string;
    start_time: string;
    end_time: string;
    teacher: string;
    patient: string;
};

export type RoutineEntry = {
    id: number;
    date: string;
    routine_type: RoutineType;
    course_name: string;
    class_topic: string;
    theory: RoutinePortion;
    practical: RoutinePortion;
    /** Client-only toggle; excluded from API payloads. */
    practical_enabled?: boolean;
};

export type RoutineArchiveRecord = {
    id: number;
    name: string;
    routine_type: ArchiveRoutineType;
    publication_status: PublicationStatus;
    start_date: string;
    week_count: 1 | 4;
    created_at: string;
    published_at: string | null;
    entries: RoutineEntry[];
};

export type ClassRoutineApiRecord = Omit<RoutineArchiveRecord, 'publication_status' | 'week_count'> & {
    status: PublicationStatus;
};

/** Adapt the API's status field to the archive view model used by the UI. */
export function toRoutineArchiveRecord(record: ClassRoutineApiRecord): RoutineArchiveRecord {
    const { status, ...routine } = record;

    return {
        ...routine,
        entries: routine.entries.map(entry => ({
            ...entry,
            practical_enabled: Object.values(entry.practical).some(value => value.trim() !== ''),
        })),
        publication_status: status,
        week_count: 1,
    };
}

/** Build the request body without client-only display properties. */
export function toClassRoutinePayload(routine: RoutineArchiveRecord): Omit<ClassRoutineApiRecord, 'id' | 'created_at' | 'published_at'> {
    return {
        name: routine.name,
        routine_type: routine.routine_type === 'mixed' ? 'all_classes' : routine.routine_type,
        status: routine.publication_status,
        start_date: routine.start_date,
        entries: routine.entries.map(({ practical_enabled: _practicalEnabled, ...entry }) => entry),
    };
}


