<?php

use App\Models\Academy\Teacher;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(User::query()->create([
        'name' => 'Teacher Photo Admin', 'email' => 'teacher-photo-admin@example.test',
        'password' => 'password', 'is_active' => true, 'is_super_admin' => true,
    ]));
});

function teacherPhotoInstitute(): Institute
{
    return Institute::query()->create([
        'code' => 'TEACHER-PHOTO-INSTITUTE',
        'name' => 'Teacher Photo Institute',
        'phone' => '01700000401',
        'email' => 'teacher-photo-institute@example.test',
        'address' => 'Test address',
        'is_active' => true,
    ]);
}

it('creates a teacher with an optional uploaded profile photo', function (): void {
    Storage::fake('public');
    $institute = teacherPhotoInstitute();
    $payload = [
        'institute_id' => $institute->id,
        'teacher_code' => 'PHOTO-TEACHER-001',
        'full_name' => 'Teacher With Photo',
        'phone' => '01700000402',
        'is_active' => true,
        'branch_ids' => [],
        'subject_assignments' => [],
    ];

    $response = $this->post('/api/v1/academy-catalog/teachers', [
        'data' => json_encode($payload, JSON_THROW_ON_ERROR),
        'photo' => UploadedFile::fake()->image('teacher.png'),
    ], ['Accept' => 'application/json'])->assertCreated();

    $teacher = Teacher::query()->findOrFail($response->json('data.id'));
    expect($teacher->photo_path)->toStartWith('academy/teacher-photos/');
    Storage::disk('public')->assertExists($teacher->photo_path);
    expect($response->json('data.photo_url'))->toBe(Storage::disk('public')->url($teacher->photo_path));
});

it('replaces an existing teacher photo and preserves it when no new photo is submitted', function (): void {
    Storage::fake('public');
    $institute = teacherPhotoInstitute();
    $payload = [
        'institute_id' => $institute->id,
        'teacher_code' => 'PHOTO-TEACHER-002',
        'full_name' => 'Replace Teacher Photo',
        'phone' => '01700000403',
        'is_active' => true,
    ];
    $created = $this->post('/api/v1/academy-catalog/teachers', [
        'data' => json_encode($payload, JSON_THROW_ON_ERROR),
        'photo' => UploadedFile::fake()->image('first.png'),
    ], ['Accept' => 'application/json'])->assertCreated();
    $teacher = Teacher::query()->findOrFail($created->json('data.id'));
    $oldPath = $teacher->photo_path;

    $this->putJson('/api/v1/academy-catalog/teachers/'.$teacher->id, [
        'full_name' => 'Photo Preserved',
    ])->assertOk();
    expect($teacher->fresh()->photo_path)->toBe($oldPath);

    $replacement = $this->post('/api/v1/academy-catalog/teachers/'.$teacher->id, [
        '_method' => 'PUT',
        'data' => json_encode(['full_name' => 'Photo Replaced'], JSON_THROW_ON_ERROR),
        'photo' => UploadedFile::fake()->image('second.png'),
    ], ['Accept' => 'application/json'])->assertOk();

    $teacher->refresh();
    expect($teacher->photo_path)->not->toBe($oldPath)
        ->and($replacement->json('data.photo_url'))->toBe(Storage::disk('public')->url($teacher->photo_path));
    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($teacher->photo_path);
});

it('rejects files that are not supported teacher images', function (): void {
    $institute = teacherPhotoInstitute();

    $this->post('/api/v1/academy-catalog/teachers', [
        'data' => json_encode([
            'institute_id' => $institute->id,
            'teacher_code' => 'PHOTO-TEACHER-003',
            'full_name' => 'Invalid Photo Teacher',
            'phone' => '01700000404',
        ], JSON_THROW_ON_ERROR),
        'photo' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');
});
