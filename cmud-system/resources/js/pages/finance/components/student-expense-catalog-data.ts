export type ExpensePrice = {
    id: number;
    student_expense_type_id: number;
    version_number: number;
    amount: string;
    effective_from: string;
    effective_to: string | null;
    status: 'draft' | 'approved';
    branch_id: number | null;
    branch_name: string | null;
    course_id: number | null;
    course_name: string | null;
    course_stage_id: number | null;
    course_stage_name: string | null;
    approved_by: string | null;
    approved_at: string | null;
    notes: string;
};

export type ExpenseType = {
    id: number;
    code: string;
    name: string;
    description: string;
    is_active: boolean;
    price_versions: ExpensePrice[];
};

// Catalog dates follow the institute's business timezone, including around midnight.
export function catalogToday(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Dhaka',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());
}

export function currentPrice(
    item: ExpenseType,
    date = catalogToday(),
): ExpensePrice | undefined {
    return item.price_versions
        .filter(
            (price) =>
                price.status === 'approved' &&
                price.branch_id === null &&
                price.course_id === null &&
                price.course_stage_id === null &&
                price.effective_from <= date &&
                (!price.effective_to || price.effective_to >= date),
        )
        .sort(
            (a, b) =>
                b.effective_from.localeCompare(a.effective_from) ||
                b.version_number - a.version_number,
        )[0];
}

export function priceState(price: ExpensePrice, date = catalogToday()): string {
    if (price.status === 'draft') return 'Draft';
    if (price.effective_from > date) return 'Scheduled';
    if (price.effective_to && price.effective_to < date) return 'Historical';
    return 'Current';
}
