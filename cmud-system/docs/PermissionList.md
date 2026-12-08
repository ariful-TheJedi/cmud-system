# Permission Catalog

This document lists permissions identified from the Academy API routes. Permissions control **what a user can do**. Branch assignments control **which branch’s records they can access**.

## Academy

### Courses

| Action | Permission |
|---|---|
| View courses | `academy.courses.view` |
| Create a course | `academy.courses.create` |
| Update a course | `academy.courses.update` |
| Delete a course | `academy.courses.delete` |

### Course stages

| Action | Permission |
|---|---|
| View stages | `academy.course_stages.view` |
| Create a stage | `academy.course_stages.create` |
| Update a stage | `academy.course_stages.update` |
| Delete a stage | `academy.course_stages.delete` |

### Batches

| Action | Permission |
|---|---|
| View batches | `academy.batches.view` |
| Create a batch | `academy.batches.create` |
| Update a batch | `academy.batches.update` |
| Delete a batch | `academy.batches.delete` |

### Subjects

| Action | Permission |
|---|---|
| View subjects | `academy.subjects.view` |
| Create a subject | `academy.subjects.create` |
| Update a subject | `academy.subjects.update` |
| Delete a subject | `academy.subjects.delete` |

### Teachers

| Action | Permission |
|---|---|
| View teachers | `academy.teachers.view` |
| Create a teacher | `academy.teachers.create` |
| Update a teacher | `academy.teachers.update` |
| Delete a teacher | `academy.teachers.delete` |

### Students

| Action | Permission |
|---|---|
| View student records | `academy.students.view` |
| Admit a student | `academy.students.admit` |
| Update a student | `academy.students.update` |

The plural and singular admission endpoints perform the same action and use `academy.students.admit`.
The Admission page also exposes `academy.enrollments.create` so admission staff can be granted permission to enroll a student after admission.

### Enrollments

| Action | Permission |
|---|---|
| View enrollments and history | `academy.enrollments.view` |
| Open enrollment management | `academy.enrollment_management.view` |
| Create an enrollment | `academy.enrollments.create` |
| Update enrollment assignment | `academy.enrollments.update_assignment` |
| Transfer enrollment to another batch | `academy.enrollments.transfer_batch` |
| Update enrollment status | `academy.enrollments.update_status` |
| Delete a safe pending enrollment | `academy.enrollments.delete` |

### Academic progress

| Action | Permission |
|---|---|
| View academic progress and eligibility | `academy.academic_progress.view` |
| Update stage status | `academy.academic_progress.update_stage_status` |
| Advance a stage | `academy.academic_progress.advance_stage` |
| Record an exam attempt | `academy.academic_progress.record_exam_attempt` |
| Complete an enrollment | `academy.academic_progress.complete_enrollment` |
| Request an academic exception | `academy.academic_progress.request_exception` |
| Decide an academic exception | `academy.academic_exceptions.decide` |

### Exam control

| Action | Permission |
|---|---|
| View exam candidates and batches | `academy.exams.view` |
| Update exam status | `academy.exams.update_status` |
| Publish an exam result | `academy.exam_results.publish` |

### Certificates

| Action | Permission |
|---|---|
| View certificates, eligibility, and passed-student roster | `academy.certificates.view` |
| Issue a certificate | `academy.certificates.issue` |
| Record certificate delivery | `academy.certificates.deliver` |
| Request a certificate reissue | `academy.certificate_reissues.request` |
| View a reissue request | `academy.certificate_reissues.view` |
| Review a reissue request | `academy.certificate_reissues.review` |
| Decide a reissue request | `academy.certificate_reissues.decide` |
| Issue a reissued certificate | `academy.certificate_reissues.issue` |
| Record reissued certificate delivery | `academy.certificate_reissues.deliver` |

### Communications

| Action | Permission |
|---|---|
| View student communications | `academy.student_communications.view` |
| Create a communication | `academy.student_communications.create` |
| View communication groups | `academy.communication_groups.view` |
| Join a communication group | `academy.communication_groups.join` |
| Leave a communication group | `academy.communication_groups.leave` |

### Notifications

| Action | Permission |
|---|---|
| View notifications | `academy.student_notifications.view` |
| Create a notification | `academy.student_notifications.create` |
| Synchronize notifications | `academy.student_notifications.synchronize` |
| Mark a notification as read | `academy.student_notifications.mark_read` |

## Finance

### Student payments

| API route/action | Permission |
|---|---|
| `GET /student-payments` — view payment register | `finance.student_payments.view` |
| `POST /student-payments/tuition` — record tuition payment | `finance.student_tuition_payments.create` |
| `POST /student-payments/other-expenses` — record other student payment | `finance.student_other_payments.create` |
| `GET /students/{studentCode}/payments`, `/payments/summary`, `/student-payments/{paymentKey}` — view payment history | `finance.student_payments.view` |
| `GET /students/{studentCode}/financial-summary` — view student financial summary | `finance.student_financial_summary.view` |

The payment history and financial summary endpoints are declared in Academy routes but use Finance controllers. They use the Finance permissions above. There are no payment update or delete routes in the current API.

### Student expense catalog and prices

| API route/action | Permission |
|---|---|
| `GET /academic-expenses` — view types and prices | `finance.student_expense_types.view` |
| `POST /academic-expenses` — create a type | `finance.student_expense_types.create` |
| `PUT /academic-expenses/{expenseType}` — update a type | `finance.student_expense_types.update` |
| `POST /academic-expenses/{expenseType}/prices` — add a price version | `finance.student_expense_prices.create` |
| `PUT /academic-expenses/{expenseType}/prices/{price}` — update a price version | `finance.student_expense_prices.update` |
| `POST /academic-expenses/{expenseType}/prices/{price}/approve` — approve a price version | `finance.student_expense_prices.approve` |

### Academic fees

| API route/action | Permission |
|---|---|
| `GET /academic-fees/courses` — view course fees | `finance.academic_fees.view` |
| `PUT /academic-fees/courses/{course}/fee` — update default course fee | `finance.academic_fees.update` |

The update operation creates or adjusts an effective-dated fee version; it is not a general edit or delete of fee history.

### Institute billing catalog

| API route/action | Permission |
|---|---|
| `GET /institute-billing-control` — view categories, items, and price history | `finance.institute_billing_control.view` |
| `POST /institute-billing-control/categories` — create a category | `finance.institute_billing_categories.create` |
| `POST /institute-billing-control/categories/{category}/items` — create an item | `finance.institute_billing_items.create` |
| `POST /institute-billing-control/items/{item}/prices` — add a price version | `finance.institute_billing_prices.create_version` |

The current API has no category, item, or price deletion route and no category/item update route.

### Institute bills

| API route/action | Permission |
|---|---|
| `GET /institute-bills`, `GET /institute-bills/{bill}` — view bills | `finance.institute_bills.view` |
| `GET /institute-bills/options`, `GET /institute-bills/billing-items` — load bill creation choices | `finance.institute_bills.create` |
| `POST /institute-bills` — create a bill | `finance.institute_bills.create` |
| `POST /institute-bills/{bill}/payments` — record a bill payment | `finance.institute_bill_payments.create` |
| `PATCH /institute-bills/{bill}/status` — update bill status | `finance.institute_bills.update_status` |

### Institute other income bills

| API route/action | Permission |
|---|---|
| `GET /institute-other-bills`, `GET /institute-other-bills/{bill}` — view bills | `finance.institute_other_bills.view` |
| `GET /institute-other-bills/options` — load bill creation choices | `finance.institute_other_bills.create` |
| `POST /institute-other-bills` — create a bill | `finance.institute_other_bills.create` |
| `PUT /institute-other-bills/{bill}` — update a bill | `finance.institute_other_bills.update` |
| `DELETE /institute-other-bills/{bill}` — delete a bill | `finance.institute_other_bills.delete` |

### Financial accounts

| API route/action | Permission |
|---|---|
| `GET /financial-accounts` — list accounts | `finance.financial_accounts.view` |
| `POST /financial-accounts` — create an account | `finance.financial_accounts.create` |
| `PUT /financial-accounts/{financialAccount}` — update an account | `finance.financial_accounts.update` |
| `DELETE /financial-accounts/{financialAccount}` — delete an unused account | `finance.financial_accounts.delete` |

The service rejects deletion when an account is referenced by financial history; users should deactivate a referenced account instead.

### Finance reports

| Page | Permission |
|---|---|
| Student revenue (`/finance/student-revenue`) | `finance.revenue.view` |
| Institute expenditure (`/finance/institute-expenditure`) | `finance.expenditure.view` |

### Routes not yet implemented

- The bKash route file currently contains only a placeholder; no bKash permission is listed until endpoints exist.
- No Finance API routes are currently registered for account transfers or general institute expense records. Add permissions when those endpoints are introduced.

## Institute

### Institute and branch settings

| Action | Permission |
|---|---|
| View institute settings and branches | `institute.settings.view` |
| Update institute details, branch settings, or logo | `institute.settings.update` |

The settings update endpoint may modify institute details and branch records in one request, so both are covered by the same update permission.

### Staff records

| Action | Permission |
|---|---|
| View staff directory and profiles | `institute.staff.view` |
| Create a staff record | `institute.staff.create` |
| Update a staff profile and assignments | `institute.staff.update` |
| Download a staff NID document | `institute.staff.download_nid` |

The API has no staff delete route. NID download is listed separately because it exposes sensitive identity information.

### Inventory

| Action | Permission |
|---|---|
| View inventory overview and movement history | `institute.inventory.view` |
| Create a stock item | `institute.inventory.stocks.create` |
| Record a stock movement | `institute.inventory.stocks.move` |
| Register an asset | `institute.inventory.assets.create` |
| Record an asset movement | `institute.inventory.assets.move` |

The inventory options endpoint supplies form choices; protect it with the matching inventory view or create permission required by the consuming screen, rather than creating a permission just for options.

## Branch access rule

For branch-owned data, allow a request only when **both** conditions pass:

1. The user has the permission required for the action.
2. The record belongs to a branch assigned to the user, or the user has all-branch access.

Filter list queries and scope individual record lookups on the backend. For create and update requests, verify the requested or existing record’s branch as well.

| Data | Branch relationship to check |
|---|---|
| Academy students | `admission_branch_id` |
| Academy enrollments and batches | `branch_id` |
| Academy courses | Course-to-branch assignments |
| Academy teachers | Teacher-to-branch assignments |
| Academy stages, exams, certificates, communications, notifications | Related enrollment or student |
| Student payment records | Payment/enrollment branch relationship |
| Institute bills and branch-specific price versions | Their `branch_id` |
| Financial accounts | Optional `branch_id`; null is institute-wide |
| Shared fee/expense catalogs and subjects | Confirm whether the operation is institute-wide or branch-scoped |
| Institute staff | Staff branch assignments |
| Inventory stock and assets | Resource `branch_id` |
| Inventory movements | Source and destination branch IDs; verify access to both sides of a transfer |
| Institute settings | Institute-wide settings plus any branch records included in the update |

## Review before implementation

- Current Finance routes use authentication middleware, but do not yet check the permission keys listed here.
- Current Institute settings and staff routes do not declare route-level authentication or permission middleware; Inventory routes declare authentication only.
- Some billing routes use `RequireBillingBranch`, which currently relies on the legacy single `users.branch_id`; it must be updated before multi-branch assignments are enforced there.
- Confirm whether delete actions are allowed for courses, stages, batches, subjects, and teachers.
- Confirm whether communications and notifications are staff actions, student-facing actions, or both.
- Confirm whether branch-specific financial accounts and shared Finance catalog data should be visible to every branch or scoped to assigned branches.
- Route middleware and branch-scoped query enforcement still need to be implemented; this document is a permission proposal, not an enforcement status report.
