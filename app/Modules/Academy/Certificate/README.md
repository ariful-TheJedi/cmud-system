# Academy Certificate feature

Certificate controllers, requests, services, policies and routes belong in this folder, with the namespace `App\Modules\Academy\Certificate`. Eloquent models belong in `app/Models/Academy/Certificate/`, with the namespace `App\Models\Academy\Certificate`.

```text
Certificate/
  Config/       Feature configuration
  Controllers/  Inertia pages, template files and certificate APIs
  Enums/        Template types and issuance/reissue statuses
  Policies/     Template authorization and course certificate readiness
  Providers/    Registration and persisted audit identity compatibility
  Requests/     Certificate and template Form Requests
  Services/     Template management, preview, issuance, delivery and enrollment hooks
  routes/       Certificate API and web route definitions
```

Application route files and `config/certificates.php` only register or load this feature. Other Academy modules call its services/policies and reference its models for shared relationships. Certificate workflow implementation must not be recreated in their folders.

`CertificateCommunicationService` owns certificate contact summaries and the certificate queries and message data used by notification synchronization. Shared communication services retain notification persistence and stale-alert resolution.

React pages are grouped under `resources/js/pages/academy/certificate/`. The control and experiment Inertia components now use `academy/certificate/index` and `academy/certificate/experiment`; the resolver retains their previous names as aliases. Page URLs are preserved. Certificate feature tests are grouped under `tests/Feature/Academy/Certificate/`; shared enrollment integration tests remain with enrollment tests.

Database migrations remain in `database/migrations/` to preserve Laravel's discovery, chronological ordering and applied migration history. Tables, files and data have not been moved or renamed.

The service provider maps historical certificate model names, including the earlier module-local model names, to `App\Models\Academy\Certificate`. This preserves existing audit subjects and avoids rewriting stored morph identities.
