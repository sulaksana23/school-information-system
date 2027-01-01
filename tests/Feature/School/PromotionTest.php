<?php

namespace Tests\Feature\School;

use App\Enums\SchoolRole;
use App\Models\AcademicYear;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\SchoolClass;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PromotionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function prepare(School $school): array
    {
        $data = $this->seedAcademic($school);

        return $this->inSchool($school, function () use ($data) {
            $data['next_year'] = AcademicYear::create(['name' => '2027/2028', 'starts_at' => '2027-07-01', 'ends_at' => '2028-06-30', 'is_active' => false]);
            $data['next_class'] = SchoolClass::create(['name' => 'XI IPA 1', 'grade_level' => 11, 'section' => 'IPA 1']);
            ReportCard::create(['student_enrollment_id' => $data['enrollments'][0]->id, 'semester' => 2, 'decision' => 'promoted']);
            ReportCard::create(['student_enrollment_id' => $data['enrollments'][1]->id, 'semester' => 2, 'decision' => 'retained']);

            return $data;
        });
    }

    private function payload(array $data, array $students): array
    {
        return ['academic_year_id' => $data['year']->id, 'school_class_id' => $data['class']->id, 'target_year_id' => $data['next_year']->id, 'students' => $students];
    }

    public function test_page_suggests_a_destination_from_the_report_decision(): void
    {
        $school = $this->newSchool();
        $data = $this->prepare($school);
        $this->actingAs($this->memberOf($school));
        $this->get(route('school.promotions.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selected_target', $data['next_year']->id)
            ->where('students.0.school_class_id', $data['next_class']->id)->where('students.1.school_class_id', $data['class']->id));
    }

    public function test_class_is_promoted_at_once_and_cannot_run_twice(): void
    {
        $this->travelTo('2027-07-02 03:00:00');
        $school = $this->newSchool();
        $data = $this->prepare($school);
        $this->actingAs($this->memberOf($school));
        $payload = $this->payload($data, [
            ['enrollment_id' => $data['enrollments'][0]->id, 'action' => 'move', 'school_class_id' => $data['next_class']->id],
            ['enrollment_id' => $data['enrollments'][1]->id, 'action' => 'graduate'],
        ]);
        $this->post(route('school.promotions.store'), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('student_enrollments', ['id' => $data['enrollments'][0]->id, 'status' => 'completed']);
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $data['students'][0]->id, 'academic_year_id' => $data['next_year']->id, 'school_class_id' => $data['next_class']->id, 'status' => 'active',
        ]);
        $this->assertDatabaseHas('students', ['id' => $data['students'][1]->id, 'status' => 'graduated']);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'enrollments', 'event' => 'created']);
        $this->post(route('school.promotions.store'), $payload)->assertSessionHasErrors('students');
        $this->assertDatabaseCount('student_enrollments', 3);
    }

    public function test_early_promotion_keeps_the_student_in_the_running_year(): void
    {
        $this->travelTo('2027-06-01 03:00:00');
        $school = $this->newSchool();
        $data = $this->prepare($school);
        $guardian = $this->memberOf($school, SchoolRole::GUARDIAN);
        $this->inSchool($school, fn () => $data['students'][0]->update(['user_id' => $guardian->id]));
        $this->actingAs($this->memberOf($school));
        $this->post(route('school.promotions.store'), $this->payload($data, [
            ['enrollment_id' => $data['enrollments'][0]->id, 'action' => 'move', 'school_class_id' => $data['next_class']->id],
            ['enrollment_id' => $data['enrollments'][1]->id, 'action' => 'graduate'],
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('student_enrollments', ['id' => $data['enrollments'][0]->id, 'status' => 'active']);
        // Yang sudah lulus tidak ditawarkan lagi, yang sudah pindah ditandai.
        $this->get(route('school.promotions.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('students', 1)->where('students.0.already_placed', true));
        $this->actingAs($guardian)->get(route('portal.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.year_name', $data['year']->name)->etc());
    }

    public function test_one_invalid_row_cancels_the_whole_class(): void
    {
        $school = $this->newSchool();
        $data = $this->prepare($school);
        $foreign = $this->inSchool($this->newSchool(), fn () => SchoolClass::create(['name' => 'Asing', 'grade_level' => 11, 'section' => 'Z']));
        $this->actingAs($this->memberOf($school));
        $this->post(route('school.promotions.store'), $this->payload($data, [
            ['enrollment_id' => $data['enrollments'][0]->id, 'action' => 'move', 'school_class_id' => $data['next_class']->id],
            ['enrollment_id' => $data['enrollments'][1]->id, 'action' => 'move', 'school_class_id' => $foreign->id],
        ]))->assertSessionHasErrors('students');
        $this->assertDatabaseCount('student_enrollments', 2);
        $this->assertDatabaseHas('student_enrollments', ['id' => $data['enrollments'][0]->id, 'status' => 'active']);
    }

    public function test_teacher_cannot_promote(): void
    {
        $school = $this->newSchool();
        $this->actingAs($this->memberOf($school, SchoolRole::TEACHER));
        $this->get(route('school.promotions.index'))->assertForbidden();
    }
}
