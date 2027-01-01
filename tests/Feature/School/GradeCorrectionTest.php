<?php

namespace Tests\Feature\School;

use App\Enums\SchoolRole;
use App\Models\Grade;
use App\Models\GradeCorrection;
use App\Models\School;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class GradeCorrectionTest extends TestCase
{
    private School $school;

    private User $teacher;

    private User $admin;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->school = $this->newSchool();
        $this->school->update(['grade_lock_after_days' => 7]);
        $this->teacher = $this->memberOf($this->school, SchoolRole::TEACHER);
        $this->admin = $this->memberOf($this->school);
        $this->data = $this->seedAcademic($this->school, $this->teacher);
        $this->actingAs($this->admin)->post(route('school.grades.store'), $this->payload([70, 80]))->assertSessionHasNoErrors();
    }

    private function payload(array $scores, array $extra = []): array
    {
        return [
            'school_class_id' => $this->data['class']->id, 'academic_year_id' => $this->data['year']->id, 'subject_id' => $this->data['subject']->id,
            'assessment_name' => 'UH 1', 'assessment_date' => now()->subDays(30)->toDateString(), 'max_score' => 100,
            'students' => array_map(fn ($enrollment, $score) => ['enrollment_id' => $enrollment->id, 'score' => $score, 'note' => ''], $this->data['enrollments'], $scores),
            'reason' => 'Salah ketik nilai', ...$extra,
        ];
    }

    private function scores(): array
    {
        return Grade::query()->withoutGlobalScopes()->orderBy('student_enrollment_id')->pluck('score')->map(fn ($value) => (float) $value)->all();
    }

    private function request(array $scores, array $extra = [])
    {
        return $this->actingAs($this->teacher)->post(route('school.grade-corrections.store'), $this->payload($scores, $extra));
    }

    private function review(string $status, ?string $note = null, ?User $user = null)
    {
        $id = GradeCorrection::query()->withoutGlobalScopes()->latest('id')->value('id');

        return $this->actingAs($user ?? $this->admin)->put(route('school.grade-corrections.review', $id), compact('status', 'note'));
    }

    public function test_approved_correction_changes_only_the_requested_grade(): void
    {
        $this->request([75, 80])->assertSessionHasNoErrors();
        $this->assertSame([70.0, 80.0], $this->scores());
        $this->assertCount(1, GradeCorrection::query()->withoutGlobalScopes()->sole()->changes);
        $this->request([76, 80])->assertSessionHasErrors('students');

        $this->actingAs($this->admin)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('pending_corrections', 1));
        $this->review('approved', null, $this->teacher)->assertForbidden();
        $this->review('approved', null, $this->memberOf($this->newSchool()))->assertNotFound();
        $this->review('approved')->assertSessionHasNoErrors();
        $this->assertSame([75.0, 80.0], $this->scores());
        $this->review('rejected', 'Terlambat')->assertSessionHasErrors('record');
        $this->get(route('school.audit-logs.index', ['type' => 'grade-corrections']))->assertOk();
    }

    public function test_rejection_needs_a_reason_and_keeps_the_grade(): void
    {
        $this->request([75, 80]);
        $this->review('rejected')->assertSessionHasErrors('note');
        $this->review('rejected', 'Lampirkan lembar jawaban')->assertSessionHasNoErrors();
        $this->assertSame([70.0, 80.0], $this->scores());
        $this->request([75, 80])->assertSessionHasNoErrors();
    }

    public function test_stale_correction_cannot_overwrite_a_newer_grade(): void
    {
        $this->request([75, 80]);
        $this->actingAs($this->admin)->post(route('school.grades.store'), $this->payload([90, 80]));
        $this->review('approved')->assertSessionHasErrors('record');
        $this->assertSame([90.0, 80.0], $this->scores());
    }

    public function test_invalid_requests_are_refused(): void
    {
        $this->request([70, 80])->assertSessionHasErrors('students');
        $this->request(['', 80])->assertSessionHasErrors('students');
        $this->request([101, 80])->assertSessionHasErrors('students');
        // Skala yang tersimpan berlaku, bukan skala yang dikirim.
        $this->request([150, 80], ['max_score' => 200])->assertSessionHasErrors('students');
        $this->request([75, 80], ['reason' => ''])->assertSessionHasErrors('reason');
        $this->request([75, 80], ['assessment_name' => 'UH 2', 'assessment_date' => now()->toDateString()])->assertSessionHasErrors('students');
        $this->actingAs($this->memberOf($this->school, SchoolRole::TEACHER))->post(route('school.grade-corrections.store'), $this->payload([75, 80]))->assertForbidden();
        $this->assertDatabaseCount('grade_corrections', 0);
    }

    public function test_teachers_see_only_their_own_requests(): void
    {
        $this->request([75, 80]);
        $this->get(route('school.grade-corrections.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('corrections', 1)->where('can_review', false));
        $this->actingAs($this->memberOf($this->school, SchoolRole::TEACHER))->get(route('school.grade-corrections.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('corrections', 0));
        $this->actingAs($this->admin)->get(route('school.grade-corrections.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('corrections', 1)->where('can_review', true));
        $this->actingAs($this->memberOf($this->school, SchoolRole::GUARDIAN))->get(route('school.grade-corrections.index'))->assertForbidden();
    }
}
