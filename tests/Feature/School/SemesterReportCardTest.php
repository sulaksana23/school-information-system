<?php

namespace Tests\Feature\School;

use App\Enums\SchoolLevel;
use App\Enums\SchoolRole;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Grade;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SemesterReportCardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function grade(int $enrollmentId, int $subjectId, int $semester, float $score, string $name = 'UAS'): Grade
    {
        return Grade::create([
            'student_enrollment_id' => $enrollmentId, 'subject_id' => $subjectId, 'semester' => $semester,
            'assessment_name' => $name, 'assessment_date' => $semester === 1 ? '2026-10-01' : '2027-02-01',
            'score' => $score, 'max_score' => 100,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'semester' => 2, 'spiritual_attitude' => 'good', 'social_attitude' => 'excellent',
            'homeroom_note' => 'Pertahankan.', 'extracurriculars' => [['name' => 'Pramuka', 'grade' => 'A', 'note' => 'Aktif']],
            'achievements' => ['Juara 1 lomba cerdas cermat'], 'subject_notes' => [], 'decision' => 'promoted',
            'issued_on' => '2027-06-20', ...$overrides,
        ];
    }

    private function college(): School
    {
        $school = $this->newSchool();
        $school->update(['level' => SchoolLevel::PT]);

        return $school;
    }

    public function test_each_semester_has_its_own_grades_and_attendance(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $enrollment = $data['enrollments'][0];
        $this->inSchool($school, function () use ($data, $enrollment) {
            $data['subject']->update(['passing_score' => 70]);
            $this->grade($enrollment->id, $data['subject']->id, 1, 60);
            $this->grade($enrollment->id, $data['subject']->id, 2, 95);
            foreach (['2026-12-31' => 'sick', '2027-01-01' => 'absent'] as $date => $status) {
                Attendance::create(['student_enrollment_id' => $enrollment->id, 'attendance_date' => $date, 'status' => $status]);
            }
        });
        $this->actingAs($this->memberOf($school));
        $url = fn (int $semester) => route('school.report-card.show', [
            'id' => $data['students'][0]->id, 'academic_year_id' => $data['year']->id, 'semester' => $semester,
        ]);

        $this->get($url(1))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('subjects.0.average', 60)->where('subjects.0.predicate', 'D')->where('subjects.0.passed', false)
            ->where('attendance.sick', 1)->where('attendance.absent', 0));
        $this->get($url(2))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('subjects.0.average', 95)->where('subjects.0.predicate', 'A')->where('subjects.0.passed', true)
            ->where('attendance.sick', 0)->where('attendance.absent', 1));
    }

    public function test_same_assessment_name_is_kept_apart_per_semester(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        foreach ([1 => 70, 2 => 90] as $semester => $score) {
            $this->post(route('school.grades.store'), [
                'school_class_id' => $data['class']->id, 'academic_year_id' => $data['year']->id,
                'subject_id' => $data['subject']->id, 'semester' => $semester, 'assessment_name' => 'UTS',
                'assessment_date' => '2026-09-01', 'max_score' => 100,
                'students' => array_map(fn ($row) => ['enrollment_id' => $row->id, 'score' => $score], $data['enrollments']),
            ])->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('grades', 4);
        $this->assertDatabaseHas('grades', ['semester' => 1, 'score' => 70]);
        $this->assertDatabaseHas('grades', ['semester' => 2, 'score' => 90]);
    }

    public function test_homeroom_teacher_fills_the_report_and_it_is_audited(): void
    {
        $school = $this->newSchool();
        $user = $this->memberOf($school, SchoolRole::TEACHER);
        $data = $this->seedAcademic($school, $user);
        $enrollment = $data['enrollments'][0];
        $this->inSchool($school, function () use ($data, $enrollment) {
            $data['class']->update(['homeroom_teacher_id' => $data['teacher']->id]);
            $this->grade($enrollment->id, $data['subject']->id, 2, 80);
        });
        $this->actingAs($user);

        $this->put(route('school.report-cards.update', $enrollment->id), $this->payload([
            'subject_notes' => [$data['subject']->id => 'Mahir aljabar.', 9999 => 'Bukan mapelnya.'],
        ]))->assertSessionHasNoErrors();

        $this->get(route('school.report-card.print', [
            'id' => $data['students'][0]->id, 'academic_year_id' => $data['year']->id, 'semester' => 2,
        ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('school/pages/SchoolReportCardPrint')
            ->has('documents', 1)
            ->where('documents.0.subjects.0.description', 'Mahir aljabar.')
            ->where('documents.0.record.decision_label', 'Naik kelas')
            ->where('documents.0.record.extracurriculars.0.name', 'Pramuka')
            ->where('documents.0.issued_on', '2027-06-20'));

        $this->inSchool($school, function () use ($data) {
            $this->assertSame([$data['subject']->id => 'Mahir aljabar.'], ReportCard::query()->sole()->subject_notes);
            $this->assertSame(1, AuditLog::query()->where('auditable_type', 'report-card')->count());
        });
    }

    public function test_teacher_who_is_not_the_homeroom_teacher_is_refused(): void
    {
        $school = $this->newSchool();
        $user = $this->memberOf($school, SchoolRole::TEACHER);
        $data = $this->seedAcademic($school, $user);
        $this->actingAs($user);
        $period = ['academic_year_id' => $data['year']->id, 'semester' => 1];

        $this->put(route('school.report-cards.update', $data['enrollments'][0]->id), $this->payload())->assertForbidden();
        $this->get(route('school.report-cards.print-class', ['classId' => $data['class']->id, ...$period]))->assertForbidden();
        $this->get(route('school.report-card.print', ['id' => $data['students'][0]->id, ...$period]))->assertForbidden();
        $this->post(route('school.report-cards.publish'), ['school_class_id' => $data['class']->id, 'published' => true, ...$period])->assertForbidden();
        $this->get(route('school.report-cards.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('classes', 0)->has('students', 0));
    }

    public function test_report_of_another_school_cannot_be_changed_or_printed(): void
    {
        $school = $this->newSchool();
        $foreign = $this->seedAcademic($this->newSchool());
        $this->actingAs($this->memberOf($school));
        $period = ['academic_year_id' => $foreign['year']->id, 'semester' => 1];

        $this->put(route('school.report-cards.update', $foreign['enrollments'][0]->id), $this->payload())->assertNotFound();
        $this->get(route('school.report-card.print', ['id' => $foreign['students'][0]->id, ...$period]))->assertNotFound();
        $this->get(route('school.report-cards.print-class', ['classId' => $foreign['class']->id, ...$period]))->assertForbidden();
    }

    public function test_final_decision_is_only_allowed_in_the_second_semester(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));

        $this->put(route('school.report-cards.update', $data['enrollments'][0]->id), $this->payload(['semester' => 1]))
            ->assertSessionHasErrors('decision');
    }

    public function test_class_print_contains_every_student(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->inSchool($school, fn () => $this->grade($data['enrollments'][0]->id, $data['subject']->id, 1, 88));
        $this->actingAs($this->memberOf($school));

        $this->get(route('school.report-cards.print-class', [
            'classId' => $data['class']->id, 'academic_year_id' => $data['year']->id, 'semester' => 1,
        ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('documents', 2)->where('documents.0.student.name', 'Andi')->where('documents.1.student.name', 'Budi'));
    }

    public function test_portal_only_opens_published_reports(): void
    {
        $school = $this->newSchool();
        $guardian = $this->memberOf($school, SchoolRole::GUARDIAN);
        $data = $this->seedAcademic($school);
        $this->inSchool($school, function () use ($data, $guardian) {
            $data['students'][0]->update(['user_id' => $guardian->id]);
            $this->grade($data['enrollments'][0]->id, $data['subject']->id, 1, 88);
        });
        $period = ['academic_year_id' => $data['year']->id, 'semester' => 1];

        $this->actingAs($guardian)->get(route('portal.report-card', $period))->assertNotFound();

        $admin = $this->memberOf($school);
        $publish = fn (bool $published) => $this->actingAs($admin)->post(route('school.report-cards.publish'),
            ['school_class_id' => $data['class']->id, 'published' => $published, ...$period])->assertSessionHasNoErrors();
        $publish(true);
        // Siswa kedua belum punya nilai, jadi rapornya tidak ikut terbit.
        $this->assertDatabaseCount('report_cards', 1);

        $this->actingAs($guardian)->get(route('portal.report-card', $period))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('documents.0.student.name', 'Andi'));
        $this->get(route('portal.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('report_cards', 1));
        $this->get(route('school.report-card.show', $data['students'][0]->id))->assertForbidden();

        $publish(false);
        $this->actingAs($guardian)->get(route('portal.report-card', $period))->assertNotFound();
    }

    public function test_college_report_counts_credits_and_cumulative_gpa(): void
    {
        $school = $this->college();
        $data = $this->seedAcademic($school);
        $this->inSchool($school, function () use ($data) {
            $data['subject']->update(['credits' => 3]);
            $second = Subject::create(['code' => 'ALG', 'name' => 'Algoritma', 'credits' => 1]);
            $first = $data['enrollments'][0]->id;
            $this->grade($first, $data['subject']->id, 1, 50);  // D = 1,0 (3 SKS)
            $this->grade($first, $second->id, 1, 90);           // A = 4,0 (1 SKS)
            $this->grade($first, $data['subject']->id, 2, 82);  // diulang: AB = 3,5
        });
        $this->actingAs($this->memberOf($school));
        $url = fn (int $semester) => route('school.report-card.show', [
            'id' => $data['students'][0]->id, 'academic_year_id' => $data['year']->id, 'semester' => $semester,
        ]);

        $this->get($url(1))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('is_college', true)->where('grade_points.credits', 4)->where('grade_points.gpa', 1.75)
            ->where('grade_points.cumulative_gpa', 1.75));
        // (3 x 3,5 + 1 x 4,0) / 4 = 3,625
        $this->get($url(2))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('grade_points.credits', 3)->where('grade_points.gpa', 3.5)
            ->where('grade_points.total_credits', 4)->where('grade_points.cumulative_gpa', 3.63));
        $this->get(route('school.transcript.show', $data['students'][0]->id))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('courses', 2)->where('totals.gpa', 3.63));
    }

    public function test_transcript_is_only_for_colleges(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school))
            ->get(route('school.transcript.show', $data['students'][0]->id))->assertNotFound();
    }

    public function test_class_level_follows_the_school_level(): void
    {
        $school = $this->newSchool();
        $this->actingAs($this->memberOf($school));
        foreach ([['sd', 6, 7], ['smp', 9, 6], ['sma', 12, 13], ['pt', 1, 8]] as [$level, $valid, $invalid]) {
            $school->update(['level' => $level]);
            $store = fn (int $grade) => $this->post(route('school.catalog.store', 'classes'),
                ['name' => "Kelas {$level}", 'grade_level' => $grade, 'section' => $level]);
            $store($invalid)->assertSessionHasErrors('grade_level');
            $store($valid)->assertSessionHasNoErrors();
        }
    }

    public function test_custom_second_semester_date_is_used(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->inSchool($school, function () use ($data) {
            AcademicYear::query()->whereKey($data['year']->id)->update(['second_semester_starts_at' => '2026-09-01']);
            Attendance::create(['student_enrollment_id' => $data['enrollments'][0]->id, 'attendance_date' => '2026-09-01', 'status' => 'sick']);
        });
        $this->actingAs($this->memberOf($school))->get(route('school.report-card.show', [
            'id' => $data['students'][0]->id, 'academic_year_id' => $data['year']->id, 'semester' => 2,
        ]))->assertInertia(fn (AssertableInertia $page) => $page->where('attendance.sick', 1));
    }

    public function test_enrollment_with_a_filled_report_cannot_be_deleted(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $this->put(route('school.report-cards.update', $data['enrollments'][0]->id), $this->payload())->assertSessionHasNoErrors();

        $this->delete(route('school.enrollments.destroy', $data['enrollments'][0]->id))->assertSessionHasErrors();
        $this->inSchool($school, fn () => $this->assertSame(2, StudentEnrollment::query()->count()));
    }
}
