# Certificate Control: three stages

`GET /academy/certificates` (`academy.certificates`) renders `academy/certificate/index` through `CertificateControlPageController`. It requires authentication, page access, and `academy.certificates.view` before returning records. Tabs are always visible; action buttons use their endpoint's permission key.

## Membership and transitions

| Tab | Query and behavior |
| --- | --- |
| Passed Students | Existing passed-semester roster and eligibility rules. Issuing one type does not hide other unissued types. |
| Ready for Print | Issued originals without original delivery, plus the latest issued reissue without its delivery. Every row identifies a certificate, document type, and cycle. |
| Delivered Certificates | Certificates with an original delivery, excluding those with an issued replacement awaiting delivery. Pending, approved, or rejected applications remain here until replacement issuance. |

Printing and downloading do not change `status` or stage membership. An accepted print request sets that cycle's `printed_at`. Explicit delivery confirmation requires that print record and validates chronology. Delivering one type affects neither other types nor other enrollments. Reissue requests retain the existing review/approval process; recording reissuance moves only that certificate back to Ready for Print. Its next explicit delivery returns it to Delivered.

The original certificate, original file reference, all generations, reissue applications, and delivery records remain intact. If another application is requested after a completed reissue, the delivered tab continues to show the last completed cycle while displaying the new application's status.

## Inertia props and filtering

The page receives `passed`, `ready`, and `delivered`, each containing `data` and `meta` (`current_page`, `last_page`, `per_page`, `total`). Other props are `counts`, `summary`, `filters`, `filterOptions` (courses, batches, accessible branches), `documentTypes`, and permission-key booleans in `permissions`.

Initial URL parameters: `tab=passed|ready|delivered`, `search`, `course_id`, `batch_id`, `branch_id`, `document_type`, `per_page`, `passed_page`, `ready_page`, `delivered_page`. Subsequent list requests use independent `page` parameters. Search covers student name, phone, student identifier, BMDC, enrollment code, and certificate number on the certificate registries. The passed roster retains its existing search behavior.

Ready/delivered rows contain:

```text
key, certificate_id, document_type, cycle, reissue_request_id
student, enrollment_id, enrollment_code, course, semester, stage_record_id, branch, batch
issued_on, cycle_issued_at, printed_at, delivered_at, status
certificate (original metadata, delivery history, reissue history)
reissue (latest application), templates, selected_template_id
document (current cycle's reusable file or null), history_documents
available_actions, blocked_reason
```

The row key is `certificate_id:original` or `certificate_id:reissue_request_id`, never an enrollment identifier. Tab counts honor shared filters but are not narrowed by a tab's local document-type selector. Both certificate-owned enrollment and semester-owned enrollment relationships use the existing institute/branch access scope.

## New read routes

All paths below use the `/api/v1/certificate-control` prefix and require `academy.certificates.view`.

| Method/path | Route name | Response |
| --- | --- | --- |
| `GET ready-for-print` | `certificate-control.ready-for-print` | `data`, `meta`, `counts` |
| `GET delivered-certificates` | `certificate-control.delivered-certificates` | `data`, `meta`, `counts` |
| `GET certificates/{certificate}/documents/{generation}/history-preview` | `certificate-control.documents.history-preview` | `{data: archivedDocument}` |
| `GET certificates/{certificate}/documents/{generation}/history-file` | `certificate-control.documents.history-file` | Private, noncached archived PDF |

An archived descriptor has `historical: true`, `can_print: false`, null `print_url`/`docx_url`, and authorized archive URLs. Archive access verifies the certificate, generation, owner, document type, issuance identity, and that the corresponding original/reissue delivery exists. It reads an existing file without conversion, placeholder resolution, audit mutation, or current-template activation checks. Normal generation/print endpoints remain locked after delivery.

## Existing mutations and permissions

These paths keep their existing route names and validation contracts:

| Operation | Path | Permission |
| --- | --- | --- |
| Issue semester certificate | `POST enrollments/{enrollment}/stages/{stageRecord}/issue` | `academy.certificates.issue` |
| Issue whole-enrollment certificate | `POST enrollments/{enrollment}/issue` | `academy.certificates.issue` |
| Generate preview | `POST enrollments/{enrollment}/documents` | `academy.certificates.print` |
| Download generated document | `GET documents/{generation}/download?format=pdf|docx` | `academy.certificates.print` |
| Print | `POST documents/{generation}/print` | `academy.certificates.print` |
| Original delivery | `POST certificates/{certificate}/deliver` | `academy.certificates.deliver` |
| Request reissue | `POST certificates/{certificate}/reissue-requests` | `academy.certificate_reissues.request` |
| Review / decide / issue / deliver replacement | Existing `reissue-requests/{id}/...` routes | Matching existing reissue action permissions |

Issuance sends `document_type`, `template_id`, `certificate_number`, `issued_on`, and optional existing `certificate_id`. Generation sends optional `stage_record_id` and a `documents` list containing the chosen type, template, optional `reissue_request_id`, and optional `placeholder_values`. Reissue generation/printing additionally retains the reissue-issue permission requirement.

Delivery confirmation sends `delivered_at`, `received_by`, `delivery_method`, optional `delivery_reference`. A reissue application sends `reason`; approval sends `decision`/`decision_note`; issuance sends `reissued_at`. Actor and ownership fields are server controlled.

Responses preserve `401` for unauthenticated requests, `403` for missing permissions, `404` for inaccessible/mismatched owners or documents, `422` with field-keyed `errors` for invalid inputs/transitions/duplicate submissions, and `503` for unexpected conversion failures. The browser preview page retains its existing conflict response for invalidated live artifacts.

No new certificate/delivery tables or status columns are introduced. Parent row locks, transactions, existing unique constraints, and immutable private document generations continue to protect transitions and history.
