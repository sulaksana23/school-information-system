<?php

namespace Tests\Feature\School;

use App\Enums\SchoolLevel;
use App\Enums\SchoolRole;
use App\Models\Grade;
use App\Models\LessonSchedule;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CourseSelectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private School $school;

    private array $data;

    private User $student;

    private User $advisor;

    private SchoolClass $other;

    private Subject $elective;

    /** Kampus dengan dua kelas: kelas A (MTK 3 SKS) dan kelas B (BD 4 SKS). */
    private function campus(): void
    {
        $this->school = $this->newSchool();
        $this->school->forceFill(['level' => SchoolLevel::PT, 'course_selection_semester' => 2])->save();
        $this->advisor = $this->memberOf($this->school, SchoolRole::TEACHER);
        $this->student = $this->memberOf($this->school, SchoolRole::GUARDIAN);
        $this->data = $this->seedAcademic($this->school, $this->advisor);
        $this->inSchool($this->school, function () {
            $this->data['class']->update(['homeroom_teacher_id' => $this->data['teacher']->id]);
            $this->data['subject']->update(['credits' => 3]);
            $this->data['students'][0]->update(['user_id' => $this->student->id]);
            $this->other = SchoolClass::create(['name' => 'TI-B', 'grade_level' => 1, 'section' => 'B']);
            $this->elective = Subject::create(['code' => 'BD', 'name' => 'Basis Data', 'credits' => 4]);
            TeacherAssignment::create(['teacher_id' => $this->data['teacher']->id, 'school_class_id' => $this->other->id, 'subject_id' => $this->elective->id, 'academic_year_id' => $this->data['year']->id]);
        });
    }

    private function keys(): array
    {
        return [$this->data['class']->id.'-'.$this->data['subject']->id, $this->other->id.'-'.$this->elective->id];
    }

    private function submit(array $keys, bool $submit = true)
    {
        return $this->actingAs($this->student)->post(route('portal.course-selection.store'), ['courses' => $keys, 'submit' => $submit]);
    }

    private function review(string $status, ?string $note = null, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->advisor)->put(route('school.course-selections.review', $this->data['enrollments'][0]->id), ['semester' => 2, 'status' => $status, 'note' => $note]);
    }

    public function test_student_submits_and_advisor_approves(): void
    {
        $this->campus();
        $this->submit($this->keys())->assertSessionHasNoErrors();
        $this->submit([$this->keys()[0]])->assertSessionHasErrors('record');
        $this->review('approved')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('course_selections', ['status' => 'approved', 'reviewed_by' => $this->advisor->id]);
        $this->assertDatabaseCount('course_selection_items', 2);
        $this->actingAs($this->student)->get(route('portal.course-selection.print', ['semester' => 2]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('total_credits', 7)->has('courses', 2));
    }

    public function test_approved_selection_decides_who_is_on_the_grade_list(): void
    {
        $this->campus();
        $this->submit([$this->keys()[1]])->assertSessionHasNoErrors();
        $this->review('approved')->assertSessionHasNoErrors();
        $this->actingAs($this->memberOf($this->school));
        $roster = fn (int $classId, int $subjectId, int $semester) => $this->get(route('school.grades.index', [
            'academic_year_id' => $this->data['year']->id, 'school_class_id' => $classId, 'subject_id' => $subjectId, 'semester' => $semester, 'assessment_name' => 'UTS',
        ]));
        $own = [$this->data['class']->id, $this->data['subject']->id];
        // Andi pindah ke Basis Data di kelas lain; Budi tetap ikut paket kelasnya.
        $roster(...[...$own, 2])->assertInertia(fn (AssertableInertia $page) => $page->has('students', 1)->where('students.0.name', 'Budi'));
        $roster($this->other->id, $this->elective->id, 2)->assertInertia(fn (AssertableInertia $page) => $page->has('students', 1)->where('students.0.name', 'Andi'));
        $roster(...[...$own, 1])->assertInertia(fn (AssertableInertia $page) => $page->has('students', 2));
    }

    public function test_credit_limit_clash_and_duplicates_are_refused(): void
    {
        $this->campus();
        $this->inSchool($this->school, function () {
            foreach ([[$this->data['class']->id, $this->data['subject']->id, '08:00', '10:00'], [$this->other->id, $this->elective->id, '09:00', '11:00']] as [$class, $subject, $start, $end]) {
                LessonSchedule::create(['academic_year_id' => $this->data['year']->id, 'school_class_id' => $class, 'subject_id' => $subject,
                    'teacher_id' => $this->data['teacher']->id, 'day_of_week' => 1, 'starts_at' => $start, 'ends_at' => $end]);
            }
        });
        $this->submit($this->keys())->assertSessionHasErrors('courses');
        $this->inSchool($this->school, fn () => $this->elective->update(['credits' => 24]) && LessonSchedule::query()->delete());
        $this->submit($this->keys())->assertSessionHasErrors('courses');
        $this->submit(['999-999'])->assertSessionHasErrors('courses');
        $this->assertDatabaseCount('course_selections', 0);
    }

    public function test_low_gpa_lowers_the_credit_limit(): void
    {
        $this->campus();
        $this->inSchool($this->school, fn () => Grade::create([
            'student_enrollment_id' => $this->data['enrollments'][0]->id, 'subject_id' => $this->data['subject']->id, 'semester' => 1,
            'assessment_name' => 'UAS', 'assessment_date' => '2026-12-01', 'score' => 30, 'max_score' => 100,
        ]));
        $this->actingAs($this->student)->get(route('portal.course-selection'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('credit_limit', 15)->where('previous_gpa', 0));
    }

    public function test_return_needs_a_reason_and_reopens_the_form(): void
    {
        $this->campus();
        $this->submit([$this->keys()[0]]);
        $this->review('returned')->assertSessionHasErrors('note');
        $this->review('returned', 'Tambah Basis Data')->assertSessionHasNoErrors();
        $this->submit($this->keys())->assertSessionHasNoErrors();
        $this->review('approved')->assertSessionHasNoErrors();
    }

    public function test_graded_selection_cannot_be_reopened(): void
    {
        $this->campus();
        $this->submit([$this->keys()[0]]);
        $this->review('approved');
        $this->inSchool($this->school, fn () => Grade::create([
            'student_enrollment_id' => $this->data['enrollments'][0]->id, 'subject_id' => $this->data['subject']->id, 'semester' => 2,
            'assessment_name' => 'UTS', 'assessment_date' => '2027-01-01', 'score' => 80, 'max_score' => 100,
        ]));
        $this->review('returned', 'Ulangi')->assertSessionHasErrors('record');
    }

    public function test_closed_period_other_advisors_and_other_levels_are_refused(): void
    {
        $this->campus();
        $stranger = $this->memberOf($this->school, SchoolRole::TEACHER);
        $this->submit([$this->keys()[0]]);
        $this->review('approved', null, $stranger)->assertForbidden();
        $this->actingAs($stranger)->get(route('school.course-selections.index'))->assertForbidden();
        $this->actingAs($this->memberOf($this->school))->put(route('school.course-selections.period'), ['semester' => null])->assertSessionHasNoErrors();
        $this->submit([$this->keys()[0]])->assertSessionHasErrors('record');
        $this->actingAs($this->memberOf($this->newSchool()))->get(route('school.course-selections.index'))->assertNotFound();
    }
}
