# Certificate Template Management — implementation report

## Feature location

Certificate controllers, requests, policies, services, enums, providers, configuration and routes are consolidated under `app/Modules/Academy/Certificate/`, using `App\Modules\Academy\Certificate\...` namespaces. Eloquent models live in `app/Models/Academy/Certificate/`, using `App\Models\Academy\Certificate\...` namespaces. Enrollment certificate initialization/cleanup and course-readiness rules are implemented in the module and invoked by the owning enrollment/catalog transactions.

React implementations are grouped under `resources/js/pages/academy/certificate/`. Feature tests are grouped under `tests/Feature/Academy/Certificate/`. Existing migrations remain in `database/migrations/` to preserve Laravel's migration history. The root config entry delegates to the feature, and its provider preserves historical audit subject identities through a morph map. `AGENTS.md` requires this layout for future changes.

The consolidation passes 199 Academy/development-seeder regression tests with 1,651 assertions, including historical audit-subject resolution. Targeted PHPStan and the production frontend build pass. A before/after route comparison confirms unchanged methods, URLs, route names and middleware. Composer autoload files were regenerated for the new namespaces.

After moving the four models into `app/Models/Academy/Certificate/`, the same 199-test regression selection passes with 1,665 assertions. Targeted PHPStan passes. Audit compatibility covers both the original model names and the earlier module-local model names. No schema, stored file or lifecycle changes were made for this model relocation.

## Scope and entry point

Open `/academy/certificates/templates`, or choose **Manage templates** from Certificate Control.

Course templates accept DOCX files with `${placeholder}` tokens and PDF files with readable `{placeholder}` or `${placeholder}` text. PDF placeholder positions and font sizes are detected automatically from the PDF. Generated PDF certificates replace each detected token in place. Scanned or flattened image text cannot be detected. DOCX templates retain the existing token replacement and PDF conversion flow.

## Database and business rules

The existing `certificate_templates` table has `category`, `document_type`, `placeholders` (JSON), and `is_default`. No new table was created. The UI uses one **Certificate type** dropdown, defined by the `CertificateTemplateType` PHP enum and cast on the model. Existing `academic_certificate` values were migrated in place to `academic`; IDs, files, defaults and course assignments are preserved.

The five user-facing types are **Academic, Testimony, Transcript, Main, Provisional**. The old grouping is retained only as an internal compatibility field for existing issuance and readiness workflows; clients do not submit or choose a category.

| Category | Document types |
| --- | --- |
| `academic` (internal) | `academic`, `main` |
| `extended` | `testimony`, `transcript`, `provisional` |

A database index permits at most one active default Academic or Main template per course. Classification/default constraints are implemented as a PostgreSQL CHECK and equivalent SQLite test triggers. Course-first row locks serialize template/default changes and course activation. The backend derives the internal grouping from the enum; a forged client category cannot change these rules.

Deleting, deactivating, or reclassifying the last active Academic/Main template is rejected. Templates referenced by issued certificates cannot be deleted. Testimony, Transcript and Provisional templates are optional.

New courses start as drafts in the course creation UI. The backend rejects creating an immediately usable course, and rejects later activation/enrollment availability without an active academic template. Existing active courses are not silently deactivated; unrelated edits remain permitted. Legacy automatic template selection excludes extended templates and prefers the active academic default, with its previous version/ID ordering as fallback.

Migrations:

- `2026_12_27_000001_add_certificate_template_management.php`
- `2026_12_27_000002_register_certificate_template_permissions.php`
- `2026_12_27_000003_simplify_certificate_template_types.php`

All three were applied successfully to the configured local development database. Tests use the isolated SQLite testing database. The type migration explicitly preserves SQLite's partial default index during its column rebuild. No production deployment or destructive database command was performed.

## Named web routes

All routes use the web session/CSRF stack, authentication, and `academy.certificates.view`. Each mutation also enforces its corresponding template action permission. Bound templates and selected courses are checked against the configured institute.

Base URL: `/academy/certificates/templates`.

| Method | Suffix | Route name | Additional permission |
| --- | --- | --- | --- |
| GET | — | `academy.certificates.templates.index` | — |
| POST | — | `academy.certificates.templates.store` | `academy.certificate_templates.upload` |
| PATCH | `/{template}` | `academy.certificates.templates.update` | `academy.certificate_templates.update` |
| POST | `/{template}/replace` | `academy.certificates.templates.replace` | `academy.certificate_templates.replace` |
| PATCH | `/{template}/default` | `academy.certificates.templates.default` | `academy.certificate_templates.manage_default` |
| PATCH | `/{template}/status` | `academy.certificates.templates.status` | `academy.certificate_templates.change_status` |
| DELETE | `/{template}` | `academy.certificates.templates.destroy` | `academy.certificate_templates.delete` |
| GET | `/{template}/view` | `academy.certificates.templates.view` | — |
| GET | `/{template}/preview` | `academy.certificates.templates.preview` | — |
| GET | `/{template}/download` | `academy.certificates.templates.download` | — |

New action permissions are registered without granting them to existing users. Administrators assign them through the existing access catalog. Changing default designation through upload/metadata requests also requires `manage_default`.

## Request payloads

List query: optional `course_id` (integer), `search` (course name, maximum 100 characters), and `page`. The certificate-type filter has been removed; every template for the selected course is listed. Retired `document_type` query parameters are ignored. The older `section` query remains accepted for compatibility but is no longer shown in the UI.

Upload uses multipart form data:

```text
course_id: integer
name: string, maximum 255 characters
document_type: academic | testimony | transcript | main | provisional
file: DOCX, maximum 10 MB
placeholders: JSON array (native arrays also accepted)
is_default: optional boolean
```

Metadata update uses an Inertia PATCH payload:

```text
name: string
document_type: academic | testimony | transcript | main | provisional
placeholders: array
is_default: optional boolean
```

Replacement uses multipart `file` only. It updates the same template row and increments `version_number`. Status uses `{ "is_active": true|false }`. Default and delete require no payload. Mutations preserve the selected course and discard retired type filters. Academic and Main are eligible to be the default.

Each placeholder has this shape:

```json
{
  "key": "student_name",
  "label": "Student Name",
  "value_source": "student.name",
  "required": true
}
```

`placeholders` is a list of at most 100 definitions; keys must be unique and match `[a-z][a-z0-9_]*`. Labels are required; `value_source` is optional metadata and is never executed or resolved. An empty placeholder list is supported. Administrators insert tokens such as `${student_name}` into Word themselves. Upload and metadata editing never change the document bytes.

## Inertia page props

Component: `academy/certificate/templates`.

| Prop | Shape |
| --- | --- |
| `courses` | Laravel pagination envelope, including `data`, `current_page`, `last_page`, previous/next URLs and total. Each item: `id`, `name`, `status`, `has_active_academic_template`. |
| `selectedCourse` | `{ id, name }` or `null`; selection is resolved separately from the current search/page. |
| `templates` | All template objects for the selected course, default first. |
| `academicTemplates`, `extendedTemplates` | Older grouped props retained for compatibility; the current UI uses `templates`. |
| `permissions` | `can_upload`, `can_update`, `can_replace`, `can_delete`, `can_manage_default`, `can_change_status`. |
| `filters` | `search`; older `section` retained for compatibility. No certificate-type filter. |
| `actions` | Named-route URLs `index` and `store`. |
| `documentTypes` | Flat backend-supplied mapping: `academic`, `testimony`, `transcript`, `main`, `provisional` to their display labels. |
| `defaultEligibleTypes` | Backend-provided `academic` and `main`, used for the default action/checkbox affordance. |
| `flash` | Session `success` and `error` strings, or null. |

Every template object includes `id`, `name`, `category`, `document_type`, `version_number`, `is_default`, `is_active`, `placeholders`, `created_at` (ISO timestamp), and `view_url`, `preview_url`, `download_url`, `update_url`, `replace_url`, `default_url`, `status_url`, `destroy_url`.

`preview_url` opens the Inertia component `academy/certificate/preview`, receiving `template: {id, name, version_number}`, `pdfUrl`, `downloadUrl`, and `backUrl`. Its PDF.js renderer is bundled locally and loaded on demand. It draws PDF pages in a canvas with loading/error states, retry, and page navigation, so no browser PDF plug-in or external viewer is required. The viewer starts on page 1 and explicitly identifies visually blank pages. `pdfUrl` points to the existing authorized raw PDF response at `view_url`.

The transformer deliberately omits private paths, storage directories, institute internals, and raw model serialization. React submits to these named-route URLs and does not decide business eligibility. Permission flags control action buttons; course information, template information, and navigation remain visible.

## Responses and private files

Successful writes redirect to the management page with the selected course and section, fresh props, and a session success message. Validation uses standard Inertia errors (`name`, `file`, `placeholders.0.key`, etc.); business protection errors use `template` or `is_default`. Forms display field errors and processing/progress state. Storage/database failures return safe feedback, preserve input, and log technical details server-side.

Missing records/files return 404; unauthorized access returns 403 (guests follow the existing authentication redirect). View/preview/download URLs always authorize before accessing private files. No public storage URL is exposed. **Preview** opens the in-app viewer, which fetches a private PDF rendering of the unchanged DOCX through the existing local LibreOffice converter. The raw response is `application/pdf` with an inline disposition. Placeholder tokens remain visible. **Download** returns the original DOCX as an attachment. No external document viewer is used.

Preview files use unique temporary directories and are removed after streaming or conversion failure. The original file and template version are unchanged. If LibreOffice is unavailable or conversion fails, the management page displays a safe error message instead of automatically downloading a DOCX. The locally installed converter was exercised in the preview regression tests.

Before conversion, the disposable DOCX copy has empty trailing body paragraphs removed to prevent an extra blank PDF page. Text, images, fields, layout sections, and page breaks between content pages are retained. The uploaded DOCX bytes and downloadable version are never modified. The current uploaded template was verified in the browser as **Page 1 of 1** after this fix.

The blank-page regression tests verify trailing paragraph/break cleanup, unchanged source bytes, and preservation of intentional content page breaks. The dedicated template suite now passes 31 tests with 247 assertions; targeted PHPStan also passes.

Files are stored privately with unique names. Prior files are retained on replacement, including legacy paths, and version numbers appear in filenames. Database failures remove newly stored files and retain the current version. Deleting an unused template removes the database record while retaining private files as historical artifacts. Old files have no public endpoints. Exact historical issuance-to-template-version linkage remains Phase 2 work.

## Verification

### PDF template generation

PDF templates use `mpdf/mpdf` **8.2.7** with `setasign/fpdi` **2.6.12**. The installed mPDF release supports PHP 8.0–8.5 and FPDI 2.x, compatible with this project’s PHP `^8.3` requirement and PHP 8.4 runtime. The renderer imports each original page, overlays saved placeholder values and writes the result to the existing private generated-document directory. The uploaded template remains unchanged. Preview, download and final print use the same generated artifact and existing authorized artifact routes.

The PDF placeholder editor stores font family, point size, hex colour, bold, alignment, multiline layout and optional text-box width/height in the existing `placeholders` JSON. Coordinates remain those detected from the PDF; no database migration is needed. `NotoSansBengali` (regular and bold) is bundled and embedded for Bengali Unicode output. DejaVu Sans/Serif and FreeSans/FreeSerif are also selectable. Additional fonts can be registered in the renderer’s mPDF font configuration and bundled with their font license.

Dependency and font licensing: mPDF 8.2.7 is **GPL-2.0-only**; FPDI 2.6.12 is **MIT**; Noto Sans Bengali is **SIL Open Font License 1.1**, with the license retained at `resources/fonts/certificates/OFL.txt`. Review the GPL terms for the project’s distribution model. The previous direct FPDF dependency was removed because the renderer no longer uses it. Package versions are pinned in `composer.json`/`composer.lock`.

The PDF renderer feature test verifies generated text extraction for an English name and Bengali course name and confirms the source PDF bytes are unchanged.

- 23 dedicated Pest tests pass, including real DOCX multipart uploads, classifications, multiple templates, placeholder validation, defaults and database uniqueness, last-template protection, same-row replacement, retained bytes, course activation, private file permissions, scope isolation, pagination/search, and storage/database failures.
- Browser preview adds five regression cases: inline PDF responses and cleanup, unavailable converter feedback, conversion failure cleanup, missing source files, and real local LibreOffice rendering. The dedicated template suite now has 28 passing tests.
- After the preview fix, the full certificate-related regression selection passes: 78 tests and 657 assertions. Targeted PHPStan, frontend formatting/lint, and the production build also pass.
- The broader Academy and relevant development-seeder regression run passes: 180 tests, 1,462 assertions.
- Targeted PHPStan passes for the new controller, policy, requests, services, and DOCX validator with a 1 GB analysis memory limit.
- New React page formatting and lint checks pass. Production frontend build passes.
- Repository TypeScript checking remains blocked by existing errors in the Inertia app resolver/security layouts, a `.tsx` import in `app.tsx`, institute billing, and the experimental permission-page catalog. No TypeScript errors remain in the new template page.
- The user-management suite has an existing missing dashboard-permission registration problem. A temporary baseline comparison using the original tests and catalog without template permissions reproduced the pre-existing failures; the temporary comparison file was removed. Production dashboard authorization was not changed.
- Existing unrelated whitespace in `docs/current-requirement.md` is outside this change.

The contract is exercised through real HTTP requests and Inertia assertions. After adding the in-app viewer, 29 dedicated template tests pass, including the new preview page's props, permission checks, and missing-file handling. Targeted PHPStan and frontend page lint pass; the production build passes. Global TypeScript checking still reports only the unrelated issues listed above.

The production preview bundle was also exercised in headless Microsoft Edge against the existing uploaded template's converted PDF. Canvas inspection and a screenshot confirmed certificate content on page 1; navigation confirmed a genuinely blank page 2. The preview starts on page 1 and displays a blank-page message when appropriate. This browser smoke test used a local PDF fixture; route authorization is covered separately by the Laravel HTTP tests.

After simplifying the certificate types, all 40 dedicated template tests pass, and the broader Academy/development-seeder regression run passes 197 tests with 1,639 assertions. Tests cover all five enum values, Main defaults/readiness, category-forgery resistance, type filters, and migration preservation. Targeted PHPStan and the frontend build/lint pass. A headless Edge check of the production form confirms exactly one type dropdown with the five requested choices, no category field, and no Extended section. Repository-wide TypeScript checks remain blocked only by the pre-existing errors noted above.
