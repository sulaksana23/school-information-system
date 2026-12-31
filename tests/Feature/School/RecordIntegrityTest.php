<?php

namespace Tests\Feature\School;

use App\Enums\SchoolRole;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Grade;
use App\Models\LessonSchedule;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\Student;
use App\Support\SchoolClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Data yang sudah tersimpan tidak boleh berubah atau hilang tanpa disadari pengguna. */
class RecordIntegrityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function gradePayload(array $data, string $date, array $scores, int $max = 100): array
    {
        return [
            'school_class_id' => $data['class']->id, 'academic_year_id' => $data['year']->id,
            'subject_id' => $data['subject']->id, 'assessment_name' => 'UH 1',
            'assessment_date' => $date, 'max_score' => $max,
            'students' => array_map(
                fn ($enrollment, $score) => ['enrollment_id' => $enrollment->id, 'score' => $score, 'note' => ''],
                $data['enrollments'], $scores,
            ),
        ];
    }

    public function test_reopening_an_assessment_keeps_its_date_and_scale(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $date = now()->subDays(9)->toDateString();

        // Siswa pertama belum dinilai: skala tetap harus terbaca dari siswa lain.
        $this->post(route('school.grades.store'), $this->gradePayload($data, $date, ['', 40], 50))->assertSessionHasNoErrors();

        $this->get(route('school.grades.index', ['assessment_name' => 'UH 1']))->assertInertia(fn ($page) => $page
            ->where('assessment_date', $date)
            ->where('max_score', 50)
            ->where('assessments.0.name', 'UH 1'));
    }

    public function test_teacher_cannot_bypass_the_lock_by_sending_a_newer_date(): void
    {
        $school = $this->newSchool();
        $school->update(['grade_lock_after_days' => 7]);
        $teacher = $this->memberOf($school, SchoolRole::TEACHER);
        $data = $this->seedAcademic($school, $teacher);

        $this->actingAs($this->memberOf($school));
        $this->post(route('school.grades.store'), $this->gradePayload($data, now()->subDays(30)->toDateString(), [70, 70]))
            ->assertSessionHasNoErrors();

        $this->actingAs($teacher);
        $this->post(route('school.grades.store'), $this->gradePayload($data, now()->toDateString(), [100, 100]))
            ->assertSessionHasErrors('students');
        $this->inSchool($school, fn () => $this->assertEquals([70, 70], Grade::query()->pluck('score')->map(fn ($score) => (int) $score)->all()));
    }

    public function test_grades_can_be_saved_without_a_date(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $payload = $this->gradePayload($data, '', [80, 81]);

        $this->post(route('school.grades.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->inSchool($school, fn () => $this->assertSame(SchoolClock::today(), Grade::query()->first()->assessment_date->toDateString()));
    }

    public function test_monthly_recap_includes_the_last_day_of_the_month(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->inSchool($school, fn () => Attendance::query()->create([
            'student_enrollment_id' => $data['enrollments'][0]->id, 'attendance_date' => '2026-01-31', 'status' => 'present',
        ]));
        $this->actingAs($this->memberOf($school));

        $this->get(route('school.attendance.recap', ['month' => '2026-01']))
            ->assertInertia(fn ($page) => $page->where('totals.present', 1)->where('days_recorded', 1));
    }

    public function test_students_with_the_same_average_share_a_rank(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $this->post(route('school.grades.store'), $this->gradePayload($data, now()->toDateString(), [85, 85]))->assertSessionHasNoErrors();

        foreach ($data['students'] as $student) {
            $this->get(route('school.report-card.show', $student->id))
                ->assertInertia(fn ($page) => $page->where('summary.rank', 1));
        }
    }

    public function test_class_with_only_a_timetable_cannot_be_deleted(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $class = $this->inSchool($school, function () use ($data) {
            $class = $data['class']->replicate()->fill(['name' => 'Kelas Kosong', 'section' => 'Z']);
            $class->save();
            LessonSchedule::query()->create([
                'academic_year_id' => $data['year']->id, 'school_class_id' => $class->id,
                'subject_id' => $data['subject']->id, 'day_of_week' => 1, 'starts_at' => '07:00', 'ends_at' => '08:00',
            ]);

            return $class;
        });
        $this->actingAs($this->memberOf($school));

        $this->delete(route('school.catalog.destroy', ['section' => 'classes', 'id' => $class->id]))->assertSessionHasErrors('record');
        $this->assertDatabaseCount('lesson_schedules', 1);
    }

    public function test_enrollment_status_can_change_without_losing_records(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $enrollment = $data['enrollments'][0];
        $this->actingAs($this->memberOf($school));

        $this->put(route('school.enrollments.update', $enrollment->id), ['status' => 'transferred'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('student_enrollments', ['id' => $enrollment->id, 'status' => 'transferred']);
        $this->put(route('school.enrollments.update', $enrollment->id), ['status' => 'unknown'])->assertSessionHasErrors('status');

        $this->actingAs($this->memberOf($this->newSchool()));
        $this->put(route('school.enrollments.update', $enrollment->id), ['status' => 'active'])->assertNotFound();
    }

    public function test_removing_a_member_unlinks_the_student_portal(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $guardian = $this->memberOf($school, SchoolRole::GUARDIAN);
        $this->inSchool($school, fn () => $data['students'][0]->update(['user_id' => $guardian->id]));
        $this->actingAs($this->memberOf($school));

        $membership = SchoolMembership::query()->where('user_id', $guardian->id)->firstOrFail();
        $this->delete(route('school.members.destroy', $membership->id))->assertSessionHasNoErrors();
        $this->inSchool($school, fn () => $this->assertNull(Student::query()->find($data['students'][0]->id)->user_id));
    }

    public function test_saving_an_unchanged_academic_year_is_not_logged(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $year = $data['year'];
        $payload = [
            'name' => $year->name, 'starts_at' => $year->starts_at->toDateString(),
            'ends_at' => $year->ends_at->toDateString(), 'is_active' => $year->is_active,
        ];

        $this->put(route('school.catalog.update', ['section' => 'academic-years', 'id' => $year->id]), $payload)->assertSessionHasNoErrors();
        $this->inSchool($school, fn () => $this->assertSame([], AuditLog::query()->get(['old_values', 'new_values'])->toArray()));
    }

    public function test_imported_students_are_logged(): void
    {
        $school = $this->newSchool();
        $this->actingAs($this->memberOf($school));
        $file = UploadedFile::fake()->createWithContent('siswa.csv', "nis,nama,jk,status\nI-1,Siswa Impor,L,aktif\n");

        $this->post(route('school.students.import'), ['file' => $file])->assertSessionHasNoErrors();
        $this->inSchool($school, fn () => $this->assertSame(1, AuditLog::query()->where('auditable_type', 'students')->where('event', 'created')->count()));
    }

    public function test_times_are_shown_in_the_school_timezone(): void
    {
        config(['app.business_timezone' => 'Asia/Makassar']);

        $this->assertSame('2027-01-01 00:30', SchoolClock::display(Carbon::parse('2026-12-31 16:30', 'UTC')));
        $this->assertNull(SchoolClock::display(null));
    }

    public function test_fresh_install_has_no_placeholder_school(): void
    {
        $this->assertSame(0, School::query()->count());
    }

    public function test_validation_messages_are_in_indonesian(): void
    {
        $this->post(route('login.store'), [])->assertSessionHasErrors(['email' => 'Email wajib diisi.']);
    }
}
