# Certificate placeholder customization

In `/academy/certificates`, open an enrollment's certificate dialog and select a template for the relevant document type. **Customize placeholder values** loads the actual Word tokens and template metadata with their resolved record values. Staff can edit or clear individual values, regenerate the preview, and then issue or print using the existing lifecycle. **Reset to record values** clears document overrides.

Edits change generated document text only. They do not update student, enrollment, template, certificate number, or issuance date records. Each private generation stores its resolved values and overrides. The latest overrides are restored only for the same certificate, template version, and original/reissue cycle. A replacement starts with its own values.

## API

- `GET /api/v1/certificate-control/enrollments/{enrollment}/document-placeholders`: requires certificate view access and the existing enrollment/branch scope. Query parameters are `document_type`, `template_id`, optional `stage_record_id`, `reissue_request_id`, `certificate_number`, and `issue_date`. Returns `fields` (`key`, `label`, `default_value`, `value`) and saved `overrides`.
- `POST /api/v1/certificate-control/enrollments/{enrollment}/documents`: each document accepts an optional `placeholder_values` map. Keys must belong to its selected template; values are strings of at most 5,000 characters, or null for an intentionally blank value. At most 100 entries are accepted. Unknown keys and nested values are rejected. Values are XML escaped when filling Word files.

Omitting `placeholder_values` preserves saved overrides for the same template version and cycle. Sending an empty map resets to record values. Overrides cannot bypass template ownership, print permissions, delivery locks, or reissue approval.

Editing invalidates the preview in the dialog. If regeneration changes a previously printed document, its print timestamp is cleared and the latest preview must be printed before delivery. Earlier generation URLs cannot mark that updated document printed. Browser print requests are recorded; physical printer completion cannot be detected.
