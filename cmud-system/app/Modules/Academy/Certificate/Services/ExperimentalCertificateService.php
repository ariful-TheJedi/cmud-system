<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Security\User;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use App\Support\Access\BranchAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\Settings;
use Throwable;
use ZipArchive;

/**
 * Private, persistent template experiments; never writes official certificate issuance records.
 *
 * @phpstan-type TemplateRecord array{id: string, course_id: int, course_name: string, name: string, original_filename: string, placeholders: list<string>, created_at: string}
 */
class ExperimentalCertificateService
{
    public const PLACEHOLDERS = [
        'student_name' => 'Student full name', 'student_id' => 'Enrollment ID (legacy token)', 'student_code' => 'Enrollment ID (legacy token)',
        'name' => 'Student full name', 'id' => 'Enrollment ID',
        'bmdc_number' => 'BMDC number', 'bmdc' => 'BMDC number',
        'father_name' => 'Father name', 'mother_name' => 'Mother name', 'date_of_birth' => 'Date of birth',
        'qualification' => 'Qualification', 'graduation_year' => 'Graduation year',
        'enrollment_id' => 'Enrollment ID', 'enrollment_code' => 'Enrollment ID',
        'enrollment_date' => 'Enrollment date', 'starts_on' => 'Course start date',
        'expected_completion_on' => 'Expected completion date', 'completed_on' => 'Actual completion date',
        'course_name' => 'Course name', 'course_code' => 'Course code', 'batch_name' => 'Batch name',
        'branch_name' => 'Branch name', 'institute_name' => 'Institute name',
        'certificate_number' => 'Number entered for this experiment', 'issue_date' => 'Date selected for this experiment',
    ];

    public function __construct(
        private readonly InstituteProfile $institute,
        private readonly CertificateAccessService $access,
        private readonly CertificatePdfConverter $converter,
    ) {}

    /**
     * Include courses offered in assigned branches, even before their first enrollment.
     *
     * @return Builder<Course>
     */
    private function courses(User $user): Builder
    {
        $query = Course::query()->where('institute_id', $this->institute->id() ?? 0);
        $branches = BranchAccess::ids($user);
        if ($branches !== null) {
            $query->where(fn (Builder $course) => $course
                ->whereHas('branches', fn (Builder $branch) => $branch->whereIn('branches.id', $branches))
                ->orWhereIn('id', $this->access->scopeEnrollments(Enrollment::query(), $user)->select('course_id')));
        }

        return $query;
    }

    private function directory(): string
    {
        return 'certificates/experimental/'.$this->institute->requireCurrent()->id;
    }

    /** @return array{courses: Collection<int, Course>, templates: list<TemplateRecord>, placeholders: array<string, string>, pdf_available: bool} */
    public function index(User $user): array
    {
        $courses = $this->courses($user)->orderBy('name')->get(['id', 'name', 'code']);
        $courseIds = $courses->pluck('id')->all();
        $templates = [];
        foreach (Storage::disk('local')->files($this->directory().'/templates') as $path) {
            if (str_ends_with($path, '.json')) {
                $record = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
                if (in_array($record['course_id'], $courseIds, true)) {
                    $templates[] = $record;
                }
            }
        }
        usort($templates, fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));

        return ['courses' => $courses, 'templates' => $templates, 'placeholders' => self::PLACEHOLDERS, 'pdf_available' => $this->converter->binary() !== null];
    }

    /** Validate the package before PHPWord reads its XML or LibreOffice opens its contents. */
    private function validateDocument(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'Upload a valid Word .docx template.']);
        }
        try {
            $valid = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false;
            $size = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if ($entry === false) {
                    $valid = false;
                    break;
                }
                $size += $entry['size'];
                if ($size > 30 * 1024 * 1024 || $zip->numFiles > 2000) {
                    $valid = false;
                    break;
                }
                if (str_contains(strtolower($entry['name']), 'vbaproject') || str_contains($entry['name'], '..')) {
                    $valid = false;
                }
                // Templates should embed images instead of fetching resources while printing.
                if (str_ends_with($entry['name'], '.rels') && preg_match('/TargetMode\s*=\s*["\']External["\']/i', $zip->getFromIndex($i) ?: '')) {
                    throw ValidationException::withMessages(['file' => 'Remove external links and linked images from the template. Embed images inside the Word document.']);
                }
            }
            if (! $valid) {
                throw ValidationException::withMessages(['file' => 'Use a standard .docx document without macros, with expanded contents smaller than 30 MB.']);
            }
        } finally {
            $zip->close();
        }
    }

    /** @return TemplateRecord */
    public function upload(User $user, int $courseId, string $name, UploadedFile $file): array
    {
        $course = $this->courses($user)->findOrFail($courseId);
        $this->validateDocument($file->getPathname());
        try {
            $processor = new ExperimentalWordTemplate($file->getPathname());
            $variables = $processor->getVariables();
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'This Word document could not be read. Open it in Word and save a new .docx copy.']);
        }
        $unknown = array_diff($variables, array_keys(self::PLACEHOLDERS));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['file' => 'Unknown placeholders: '.implode(', ', $unknown).'. Use the placeholders listed on this page.']);
        }
        if ($variables === []) {
            throw ValidationException::withMessages(['file' => 'Add at least one placeholder, such as {student_name}, to the Word document.']);
        }
        $id = (string) Str::uuid();
        $base = $this->directory().'/templates/'.$id;
        $record = [
            'id' => $id, 'course_id' => (int) $course->id, 'course_name' => $course->name,
            'name' => $name, 'original_filename' => $file->getClientOriginalName(),
            'placeholders' => array_values(array_unique($variables)), 'created_at' => now()->toIso8601String(),
        ];
        $disk = Storage::disk('local');
        if (! $disk->put($base.'.docx', $file->getContent())) {
            throw new \RuntimeException('Unable to store the Word template.');
        }
        if (! $disk->put($base.'.json', json_encode($record, JSON_THROW_ON_ERROR))) {
            $disk->delete($base.'.docx');
            throw new \RuntimeException('Unable to store the template details.');
        }

        return $record;
    }

    /** @return TemplateRecord */
    public function template(User $user, string $id): array
    {
        abort_unless(Str::isUuid($id), 404);
        $path = $this->directory().'/templates/'.$id.'.json';
        abort_unless(Storage::disk('local')->exists($path), 404);
        $record = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        $this->courses($user)->findOrFail($record['course_id']);

        return $record;
    }

    /** @return list<array{id: int, label: string, values: array<string, string>}> */
    public function enrollments(User $user, int $courseId, string $search): array
    {
        $this->courses($user)->findOrFail($courseId);

        return array_values($this->access->scopeEnrollments(Enrollment::query(), $user)
            ->where('course_id', $courseId)->whereHas('student')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('enrollment_code', 'like', '%'.$search.'%')
                    ->orWhereHas('student', fn (Builder $student) => $student->where('full_name', 'like', '%'.$search.'%')->orWhere('student_code', 'like', '%'.$search.'%')->orWhere('bmdc_number', 'like', '%'.$search.'%'));
            }))
            ->with(['student', 'course', 'batch', 'branch'])
            ->orderByDesc('id')->limit(50)->get()->map(fn (Enrollment $enrollment): array => [
                'id' => $enrollment->id, 'label' => $enrollment->student->full_name.' · '.$enrollment->student->student_code.' · '.$enrollment->enrollment_code,
                'values' => $this->values($enrollment),
            ])->all());
    }

    /** @return array<string, string> */
    private function values(Enrollment $enrollment): array
    {
        $enrollment->loadMissing(['student', 'course', 'batch', 'branch']);
        $student = $enrollment->student;

        return [
            'student_name' => $student->full_name, 'name' => $student->full_name,
            // Match production certificate IDs while supporting previously uploaded templates.
            'student_id' => $enrollment->enrollment_code, 'student_code' => $enrollment->enrollment_code, 'id' => $enrollment->enrollment_code,
            'bmdc_number' => $student->bmdc_number ?? '', 'bmdc' => $student->bmdc_number ?? '',
            'father_name' => $student->father_name ?? '', 'mother_name' => $student->mother_name ?? '',
            'date_of_birth' => $this->dateValue($student, 'date_of_birth'),
            'qualification' => $student->qualification ?? '', 'graduation_year' => (string) ($student->graduation_year ?? ''),
            'enrollment_id' => $enrollment->enrollment_code, 'enrollment_code' => $enrollment->enrollment_code,
            'enrollment_date' => $this->dateValue($enrollment, 'enrollment_date'),
            'starts_on' => $this->dateValue($enrollment, 'starts_on'),
            'expected_completion_on' => $this->dateValue($enrollment, 'expected_completion_on'),
            'completed_on' => $this->dateValue($enrollment, 'completed_on'),
            'course_name' => $enrollment->course->name, 'course_code' => $enrollment->course->code,
            'batch_name' => $enrollment->batch->name ?? '', 'branch_name' => $enrollment->branch->name ?? '',
            'institute_name' => $this->institute->requireCurrent()->name,
        ];
    }

    private function dateValue(Model $model, string $field): string
    {
        $value = $model->getRawOriginal($field);

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->format('d F Y') : '';
    }

    /**
     * Generate into a request-specific private directory, with data read freshly from the database.
     *
     * @param  array{enrollment_id: int, format: 'pdf'|'docx', issue_date: string, certificate_number?: string|null}  $data
     * @return array{path: string, directory: string, filename: string}
     */
    public function generate(User $user, string $id, array $data): array
    {
        $template = $this->template($user, $id);
        $enrollment = $this->access->enrollment($data['enrollment_id'], $user);
        if ((int) $enrollment->course_id !== $template['course_id']) {
            throw ValidationException::withMessages(['enrollment_id' => 'Choose an enrollment for the template’s course.']);
        }
        $directory = $this->directory().'/generated/'.Str::uuid();
        $disk = Storage::disk('local');
        $disk->makeDirectory($directory);
        try {
            $values = [...$this->values($enrollment), 'certificate_number' => $data['certificate_number'] ?? '', 'issue_date' => CarbonImmutable::parse($data['issue_date'])->format('d F Y')];
            // Escape names containing ampersands or angle brackets without changing Word formatting.
            $previousEscaping = Settings::isOutputEscapingEnabled();
            Settings::setOutputEscapingEnabled(true);
            try {
                $processor = new ExperimentalWordTemplate($disk->path($this->directory().'/templates/'.$id.'.docx'));
                $processor->setValues($values);
                $docx = $disk->path($directory.'/certificate.docx');
                $processor->saveAs($docx);
            } finally {
                Settings::setOutputEscapingEnabled($previousEscaping);
            }
            $path = $data['format'] === 'pdf' ? $this->converter->convert($docx) : $docx;

            return ['path' => $path, 'directory' => $directory, 'filename' => (Str::slug($template['name'].'-'.$enrollment->enrollment_code) ?: 'certificate').'.'.$data['format']];
        } catch (Throwable $exception) {
            $disk->deleteDirectory($directory);
            throw $exception;
        }
    }
}
