<?php

namespace App\Modules\Report\Services;

use App\Models\Finance\InstituteExpenseType;
use App\Models\Institute\Branch;
use App\Models\Security\User;
use App\Modules\Finance\Services\StudentFinance\StudentPaymentService;
use App\Support\Access\BranchAccess;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Build branch-scoped finance reports from confirmed money movements. */
class ReportService
{
    public function __construct(private readonly StudentPaymentService $studentPayments) {}

    /** @return array<string, mixed> */
    public function studentRevenue(array $filters, User $user): array
    {
        return $this->studentPayments->revenueReportSummary($filters, $user);
    }

    /** @return array<string, mixed> */
    public function studentRevenueTransactions(array $filters, User $user): array
    {
        $report = $this->studentPayments->revenueReportPage($filters, $user);
        $summary = $this->studentPayments->revenueReportSummary($filters, $user);

        return [
            'branches' => $report['branches'],
            'categories' => $summary['categories'],
            'total' => $summary['total'],
            'transaction_count' => $summary['transaction_count'],
            'rows' => array_map(fn (object $row): array => $this->formatStudentRow($row), $report['rows']),
            'meta' => $report['meta'],
        ];
    }

    /** Sum only confirmed outgoing payments, grouped by institute expense head. */
    public function instituteExpenditure(array $filters, User $user): array
    {
        $groups = $this->outgoingPaymentsQuery($filters, $user)
            ->selectRaw("COALESCE(expense_type.name, 'Other expense') as head, COUNT(*) as transaction_count, COALESCE(SUM(payment.amount), 0) as total")
            ->groupBy('expense_type.name')
            ->orderBy('expense_type.name')
            ->get();

        return [
            'branches' => $this->branches($user),
            'categories' => $groups->map(fn (object $group): array => [
                'category' => (string) $group->head,
                'count' => (int) $group->transaction_count,
                'total' => number_format((float) $group->total, 2, '.', ''),
            ])->all(),
            'total' => number_format((float) $groups->sum(fn (object $group): float => (float) $group->total), 2, '.', ''),
            'transaction_count' => (int) $groups->sum(fn (object $group): int => (int) $group->transaction_count),
        ];
    }

    /** Return paginated confirmed outgoing payments and their bill context. */
    public function instituteExpenditureTransactions(array $filters, User $user): array
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $query = $this->outgoingPaymentsQuery($filters, $user);
        $totalAmount = (float) (clone $query)->sum('payment.amount');
        $payments = (clone $query)
            ->select([
                'payment.id',
                'payment.payment_number',
                'payment.amount',
                'payment.paid_at',
                'payment.transaction_reference',
                'payment.status as payment_status',
                'payment_method.name as payment_method',
                'expense.id as expense_id',
                'expense.invoice_number',
                'expense.bill_name',
                'expense.payee_name',
                'expense.branch_id',
                'branch.name as branch_name',
                'expense.expense_date',
                'expense.due_on',
                'expense.quantity',
                'expense.unit_amount',
                'expense.status as approval_status',
                'expense.description',
                'expense_type.name as expense_head',
                'expense_category.name as expense_category',
            ])
            ->orderByDesc('payment.paid_at')
            ->orderByDesc('payment.id')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'rows' => array_map(fn (object $payment): array => $this->formatInstitutePayment($payment), $payments->items()),
            'meta' => [
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'per_page' => $payments->perPage(),
                'total' => $payments->total(),
                'total_amount' => number_format($totalAmount, 2, '.', ''),
            ],
            'branches' => $this->branches($user),
            'expense_heads' => $this->expenseHeads($user),
        ];
    }

    /** Compare student receipts and institute payments over the same filters. */
    public function incomeVsExpense(array $filters, User $user): array
    {
        $income = $this->studentPayments->revenueReportSummary($filters, $user);
        $expenses = $this->instituteExpenditure($filters, $user);
        $otherBillIncome = $this->instituteOtherBillIncome($filters, $user);
        $incomeCategories = array_map(fn (array $item): array => [
            'head' => $item['category'],
            'total' => (float) $item['total'],
            'transaction_count' => $item['count'],
        ], $income['categories']);
        if ($otherBillIncome['transaction_count'] > 0) {
            $incomeCategories[] = $otherBillIncome;
        }

        return [
            'branches' => $income['branches'],
            'income' => $incomeCategories,
            'expenses' => array_map(fn (array $item): array => [
                'head' => $item['category'],
                'total' => (float) $item['total'],
                'transaction_count' => $item['count'],
            ], $expenses['categories']),
            'total_income' => (float) $income['total'] + $otherBillIncome['total'],
            'total_expense' => (float) $expenses['total'],
            'income_transaction_count' => $income['transaction_count'] + $otherBillIncome['transaction_count'],
            'expense_transaction_count' => $expenses['transaction_count'],
        ];
    }

    /** Include approved Institute Other Bills under their issuing main branch. */
    private function instituteOtherBillIncome(array $filters, User $user): array
    {
        $branchIds = BranchAccess::ids($user);
        $mainBranch = Branch::query()->where('is_active', true)
            ->when(Schema::hasColumn('branches', 'is_main_branch'), fn (EloquentBuilder $query) => $query->where('is_main_branch', true))
            ->orderBy('id')->first(['id']);
        $mainBranchId = $mainBranch === null ? null : (int) $mainBranch->id;

        if ($mainBranchId === null
            || ($branchIds !== null && ! in_array($mainBranchId, $branchIds, true))
            || (! empty($filters['branch_id']) && (int) $filters['branch_id'] !== $mainBranchId)) {
            return ['head' => 'Institute Other Bill', 'total' => 0.0, 'transaction_count' => 0];
        }

        $totals = DB::table('institute_income_bill')
            ->where('status', 'approved')
            ->when(! empty($filters['from_date']), fn (Builder $query) => $query->whereDate('bill_date', '>=', $filters['from_date']))
            ->when(! empty($filters['to_date']), fn (Builder $query) => $query->whereDate('bill_date', '<=', $filters['to_date']))
            ->selectRaw('COUNT(*) as transaction_count, COALESCE(SUM(total_amount), 0) as total')
            ->first();

        return [
            'head' => 'Institute Other Bill',
            'total' => (float) ($totals->total ?? 0),
            'transaction_count' => (int) ($totals->transaction_count ?? 0),
        ];
    }

    /** Base query shared by the outgoing-payment summary and register. */
    private function outgoingPaymentsQuery(array $filters, User $user): Builder
    {
        $branchIds = BranchAccess::ids($user);

        return DB::table('institute_expense_payments as payment')
            ->join('institute_expenses as expense', 'expense.id', '=', 'payment.institute_expense_id')
            ->leftJoin('institute_expense_types as expense_type', 'expense_type.id', '=', 'expense.institute_expense_type_id')
            ->leftJoin('institute_expense_categories as expense_category', 'expense_category.id', '=', 'expense.institute_expense_category_id')
            ->leftJoin('branches as branch', 'branch.id', '=', 'expense.branch_id')
            ->leftJoin('payment_methods as payment_method', 'payment_method.id', '=', 'payment.payment_method_id')
            ->where('payment.status', 'confirmed')
            ->when($branchIds !== null, fn (Builder $query) => $query->whereIn('expense.branch_id', $branchIds))
            ->when(! empty($filters['branch_id']), fn (Builder $query) => $query->where('expense.branch_id', (int) $filters['branch_id']))
            ->when(! empty($filters['from_date']), fn (Builder $query) => $query->whereDate('payment.paid_at', '>=', $filters['from_date']))
            ->when(! empty($filters['to_date']), fn (Builder $query) => $query->whereDate('payment.paid_at', '<=', $filters['to_date']))
            ->when(! empty($filters['expense_head']), fn (Builder $query) => $query->where('expense_type.name', $filters['expense_head']));
    }

    /** @return array<int, array{id: int, name: string}> */
    private function branches(User $user): array
    {
        $branchIds = BranchAccess::ids($user);

        return Branch::query()
            ->where('is_active', true)
            ->when($branchIds !== null, fn (EloquentBuilder $query) => $query->whereIn('id', $branchIds))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Branch $branch): array => ['id' => (int) $branch->id, 'name' => $branch->name])
            ->all();
    }

    /** Return report head options across the user's accessible institutes. */
    private function expenseHeads(User $user): array
    {
        $branchIds = BranchAccess::ids($user);
        $instituteIds = $branchIds === null
            ? null
            : Branch::query()->whereIn('id', $branchIds)->distinct()->pluck('institute_id')->all();

        return InstituteExpenseType::query()
            ->when($instituteIds !== null, fn (EloquentBuilder $query) => $query->whereIn('institute_id', $instituteIds))
            ->orderBy('name')
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }

    /** Format an outgoing payment without confusing it with the full bill amount. */
    private function formatInstitutePayment(object $payment): array
    {
        $billAmount = round((float) $payment->quantity * (float) $payment->unit_amount, 2);

        return [
            'id' => (int) $payment->id,
            'payment_number' => (string) $payment->payment_number,
            'paid_at' => $payment->paid_at,
            'amount' => number_format((float) $payment->amount, 2, '.', ''),
            'payment_method' => $payment->payment_method,
            'transaction_reference' => $payment->transaction_reference,
            'status' => (string) $payment->payment_status,
            'bill' => [
                'id' => (int) $payment->expense_id,
                'invoice_number' => $payment->invoice_number,
                'billing_name' => $payment->bill_name ?: $payment->expense_category ?: 'Institute bill',
                'payee_name' => $payment->payee_name,
                'branch' => $payment->branch_id === null ? null : [
                    'id' => (int) $payment->branch_id,
                    'name' => (string) $payment->branch_name,
                ],
                'billing_date' => $payment->expense_date,
                'due_date' => $payment->due_on,
                'amount' => number_format($billAmount, 2, '.', ''),
                'expense_head' => $payment->expense_head ?: 'Other expense',
                'expense_category' => $payment->expense_category,
                'description' => $payment->description,
                'approval_status' => (string) $payment->approval_status,
            ],
        ];
    }

    /** Format a student payment row for the stable API response. */
    private function formatStudentRow(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'payment_key' => $row->source.'-'.$row->id,
            'source' => $row->source,
            'payment_number' => $row->payment_number,
            'amount' => (string) $row->amount,
            'paid_at' => $row->paid_at,
            'status' => $row->status,
            'payment_method' => $row->payment_method,
            'transaction_reference' => $row->transaction_reference,
            'payer_phone' => $row->payer_phone,
            'notes' => $row->notes,
            'recorded_by_name' => $row->recorded_by_name,
            'category' => $row->category,
            'description' => $row->description,
            'expense_id' => $row->expense_id ? (int) $row->expense_id : null,
            'student' => [
                'id' => (int) $row->student_pk,
                'student_code' => $row->student_code,
                'full_name' => $row->full_name,
            ],
            'branch' => ['id' => (int) $row->branch_id, 'name' => $row->branch_name],
            'enrollment' => [
                'id' => $row->enrollment_id === null ? null : (int) $row->enrollment_id,
                'enrollment_code' => $row->enrollment_code,
                'course_name' => $row->course_name,
                'batch_name' => $row->batch_name,
            ],
        ];
    }
}
