<?php

namespace Tests\Feature\School;

use App\Models\Grade;
use App\Models\ReportCard;
use App\Models\School;
use App\Support\FinalScore;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AssessmentWeightTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function grade(int $enrollmentId, int $subjectId, string $category, float $score): Grade
    {
        return Grade::create([
            'student_enrollment_id' => $enrollmentId, 'subject_id' => $subjectId, 'semester' => 1, 'category' => $category,
            'assessment_name' => "Nilai {$category} {$score}", 'assessment_date' => '2026-09-01', 'score' => $score, 'max_score' => 100,
        ]);
    }

    private function weighted(School $school): array
    {
        $data = $this->seedAcademic($school);
        $this->inSchool($school, function () use ($data) {
            $data['subject']->update(['weight_task' => 20, 'weight_midterm' => 30, 'weight_final' => 50]);
            [$a, $s] = [$data['enrollments'][0]->id, $data['subject']->id];
            $this->grade($a, $s, 'task', 100);
            $this->grade($a, $s, 'task', 80);
            $this->grade($a, $s, 'midterm', 70);
            $this->grade($a, $s, 'final', 60);
        });

        return $data;
    }

    private function publish(array $data, bool $published, array $extra = []): array
    {
        return ['school_class_id' => $data['class']->id, 'academic_year_id' => $data['year']->id, 'semester' => 1, 'published' => $published, ...$extra];
    }

    public function test_final_score_uses_weights_and_skips_missing_categories(): void
    {
        $groups = ['task' => ['total' => 180.0, 'count' => 2], 'midterm' => ['total' => 70.0, 'count' => 1]];
        $this->assertSame(83.33, FinalScore::calculate($groups, null));
        $this->assertSame(78.0, FinalScore::calculate($groups, ['task' => 20, 'midterm' => 30, 'final' => 50]));
        $this->assertNull(FinalScore::calculate([], ['task' => 100]));
        $this->assertNull(FinalScore::calculate(['final' => ['total' => 90.0, 'count' => 1]], ['task' => 100, 'final' => 0]));
    }

    public function test_weighted_score_is_the_same_on_report_class_list_and_summary(): void
    {
        $school = $this->newSchool();
        $data = $this->weighted($school);
        $this->actingAs($this->memberOf($school));
        // 90*20% + 70*30% + 60*50% = 69 (rata-rata biasa 77,5).
        $this->get(route('school.report-card.show', ['id' => $data['students'][0]->id, 'academic_year_id' => $data['year']->id, 'semester' => 1]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subjects.0.average', 69)->where('subjects.0.missing_categories', []));
        $this->get(route('school.report-cards.index', ['school_class_id' => $data['class']->id, 'academic_year_id' => $data['year']->id, 'semester' => 1]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.average', 69));
        $this->get(route('school.reports.index', ['academic_year_id' => $data['year']->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('summary.rows.0.average_score', 69));
    }

    public function test_weights_must_total_one_hundred(): void
    {
        $school = $this->newSchool();
        $this->actingAs($this->memberOf($school));
        $subject = ['code' => 'FIS', 'name' => 'Fisika', 'weight_task' => 40, 'weight_final' => 50];
        $this->post(route('school.catalog.store', 'subjects'), $subject)->assertSessionHasErrors('weight_final');
        $this->post(route('school.catalog.store', 'subjects'), [...$subject, 'weight_final' => 60])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('subjects', ['code' => 'FIS', 'weight_task' => 40, 'weight_final' => 60]);
    }

    public function test_assessment_category_is_guessed_then_kept_and_can_be_changed(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $save = fn (array $extra = []) => $this->post(route('school.grades.store'), [
            'school_class_id' => $data['class']->id, 'academic_year_id' => $data['year']->id, 'subject_id' => $data['subject']->id,
            'semester' => 1, 'assessment_name' => 'UTS', 'assessment_date' => '2026-09-01', 'max_score' => 100,
            'students' => array_map(fn ($row) => ['enrollment_id' => $row->id, 'score' => 80], $data['enrollments']), ...$extra,
        ])->assertSessionHasNoErrors();
        $save();
        $this->assertDatabaseHas('grades', ['assessment_name' => 'UTS', 'category' => 'midterm']);
        $save(['category' => 'practice']);
        $this->assertDatabaseMissing('grades', ['category' => 'midterm']);
        $save();
        $this->assertDatabaseMissing('grades', ['category' => 'midterm']);
    }

    public function test_published_report_is_locked_until_it_is_withdrawn(): void
    {
        $school = $this->newSchool();
        $data = $this->weighted($school);
        $this->actingAs($this->memberOf($school));
        $enrollment = $data['enrollments'][0];
        $print = fn () => $this->get(route('school.report-card.print', ['id' => $data['students'][0]->id, 'academic_year_id' => $data['year']->id, 'semester' => 1]));
        $this->post(route('school.report-cards.publish'), $this->publish($data, true))->assertSessionHasNoErrors();
        $this->assertNotNull(ReportCard::query()->withoutGlobalScopes()->sole()->published_document);

        $this->inSchool($school, fn () => $this->grade($enrollment->id, $data['subject']->id, 'final', 100));
        $print()->assertInertia(fn (AssertableInertia $page) => $page->where('documents.0.subjects.0.average', 69));
        $this->get(route('school.report-cards.index', ['school_class_id' => $data['class']->id, 'academic_year_id' => $data['year']->id, 'semester' => 1]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.outdated', true));
        $this->put(route('school.report-cards.update', $enrollment->id), ['semester' => 1, 'homeroom_note' => 'Diubah', 'extracurriculars' => [], 'achievements' => [], 'subject_notes' => []])->assertSessionHasErrors('record');

        $one = ['enrollment_id' => $enrollment->id];
        $this->post(route('school.report-cards.publish'), $this->publish($data, false, $one))->assertSessionHasNoErrors();
        $this->post(route('school.report-cards.publish'), $this->publish($data, true, $one))->assertSessionHasNoErrors();
        // 90*20% + 70*30% + 80*50% = 79.
        $print()->assertInertia(fn (AssertableInertia $page) => $page->where('documents.0.subjects.0.average', 79));
    }

    public function test_publishing_a_student_of_another_class_is_refused(): void
    {
        $school = $this->newSchool();
        $data = $this->weighted($school);
        $this->actingAs($this->memberOf($school));
        $this->post(route('school.report-cards.publish'), $this->publish($data, true, ['enrollment_id' => 9999]))->assertNotFound();
    }
}
