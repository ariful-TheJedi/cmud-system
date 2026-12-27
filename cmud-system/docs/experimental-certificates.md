# Experimental certificate templates

Open **Certificates → Experimental templates** at `/academy/certificates/experimental`.

1. Choose a course, enter a template name, and upload a `.docx` file (maximum 10 MB).
2. Use single-brace placeholders such as `{student_name}`, `{student_id}`, `{enrollment_code}`, `{bmdc_number}`, `{course_name}`, and `{issue_date}`. The page lists every supported placeholder and provides a downloadable example.
3. Choose a saved template and search for a student enrollment in its course. Review the information before generating a PDF preview or downloading the filled Word document.
4. Open the PDF preview in a new tab and use the PDF viewer's print controls.

Templates preserve Word page dimensions, formatting, embedded images, headers, and footers. Install the template's fonts on the server and review the converted PDF before printing. Embed images; externally linked resources and macro-enabled documents are rejected. Optional missing student values are left blank. Unknown placeholders are rejected during upload.

## Dependencies

Run `composer install` to install PHPWord from the lock file. The project explicitly requires PHP's DOM, GD, XML, XMLWriter, and ZIP extensions so Composer checks the Word-processing prerequisites on every installation. Run `composer check-platform-reqs` to verify the active PHP runtime.

PDF generation requires LibreOffice on the server. The app detects standard Windows installation paths and `soffice` or `libreoffice` on PATH. Set `LIBREOFFICE_BINARY` to the executable's absolute path if needed, then reload configuration and restart long-running PHP workers. LibreOffice runs headlessly with a separate temporary profile for each conversion. Word downloads remain available when the converter is missing.

## Storage and authorization

This experiment uses the explicitly configured `local` disk, rooted at `storage/app/private`:

```text
certificates/experimental/{institute_id}/templates/{uuid}.docx
certificates/experimental/{institute_id}/templates/{uuid}.json
certificates/experimental/{institute_id}/generated/{uuid}/certificate.docx
```

Each JSON file holds the template name, course, original filename, detected placeholders, and upload timestamp. UUIDs prevent name collisions. Generated files are streamed through the authenticated endpoint and removed after the response; failed generation directories are also removed.

Page access uses the existing Certificates page policy. Listing templates, student lookup, and sample downloads require `academy.certificates.view`. Uploading templates and generating documents require `academy.certificates.issue`. Both course and enrollment lookups respect institute and branch access; the selected enrollment must belong to the template's course. The header link remains visible, with backend authorization controlling access.

The experiment does not change `certificate_templates`, `certificates`, delivery/reissue records, eligibility, or issuance status. It requires no database migration. Its files are persistent private storage for trying designs before integrating the official certificate workflow.

Run the focused checks with:

```shell
php artisan test --compact --filter=ExperimentalCertificateTest
npm run build
```

The real PDF conversion test runs when LibreOffice is installed and is skipped otherwise.
