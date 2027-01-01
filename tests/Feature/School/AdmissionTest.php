<?php

namespace Tests\Feature\School;

use App\Enums\SchoolRole;
use App\Models\AdmissionApplication;
use App\Models\AdmissionPeriod;
use App\Models\School;
use App\Support\SchoolClock;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdmissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function open(School $school, array $data, array $extra = []): AdmissionPeriod
    {
        config(['landing.school_id' => $school->id]);

        return $this->inSchool($school, fn () => AdmissionPeriod::create([
            'academic_year_id' => $data['year']->id, 'name' => 'Gelombang 1', 'opens_on' => SchoolClock::today(), 'closes_on' => SchoolClock::today(), ...$extra,
        ]));
    }

    private function form(array $extra = []): array
    {
        return [
            'name' => 'Citra Lestari', 'nisn' => '0012345678', 'gender' => 'female', 'birth_date' => '2012-03-04', 'previous_school' => 'SMP Contoh',
            'guardian_name' => 'Ibu Lestari', 'phone' => '0812 3456 7890', 'address' => 'Jl. Contoh 1', 'consent' => true, ...$extra,
        ];
    }

    private function application(): AdmissionApplication
    {
        return AdmissionApplication::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_visitor_registers_then_checks_the_status(): void
    {
        $school = $this->newSchool();
        $this->open($school, $this->seedAcademic($school));
        $this->get('/ppdb')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('period.name', 'Gelombang 1'));
        $this->post('/ppdb', $this->form())->assertSessionHasNoErrors()->assertSessionHas('admission_number');
        $number = $this->application()->registration_number;
        $this->assertSame($school->id, $this->application()->school_id);
        $this->post('/ppdb', $this->form())->assertSessionHasErrors('record');
        $this->post('/ppdb/status', ['registration_number' => strtolower($number), 'birth_date' => '2012-03-04'])->assertSessionHas('admission_result');
        $this->post('/ppdb/status', ['registration_number' => $number, 'birth_date' => '2012-03-05'])->assertSessionHasErrors('registration_number');
    }

    public function test_closed_period_missing_consent_and_bots_are_refused(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        config(['landing.school_id' => $school->id]);
        $this->post('/ppdb', $this->form())->assertSessionHasErrors('record');
        $this->open($school, $data);
        $this->post('/ppdb', $this->form(['consent' => false]))->assertSessionHasErrors('consent');
        $this->post('/ppdb', $this->form(['website' => 'http://spam.test']))->assertSessionHasErrors('website');
        $this->assertDatabaseCount('admission_applications', 0);
    }

    public function test_accepted_applicant_becomes_a_student_in_a_class(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->open($school, $data);
        $this->post('/ppdb', $this->form());
        $id = $this->application()->id;
        $this->actingAs($this->memberOf($school));
        $enroll = fn (string $number) => $this->post(route('school.admissions.enroll', $id), ['student_number' => $number, 'school_class_id' => $data['class']->id]);
        $enroll('S-99')->assertSessionHasErrors('record');
        $this->put(route('school.admissions.decide', $id), ['status' => 'accepted'])->assertSessionHasNoErrors();
        $enroll('S-1')->assertSessionHasErrors('student_number');
        $enroll('S-99')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('students', ['school_id' => $school->id, 'student_number' => 'S-99', 'name' => 'Citra Lestari', 'nisn' => '0012345678']);
        $this->assertDatabaseHas('student_enrollments', ['student_id' => $this->application()->student_id, 'school_class_id' => $data['class']->id]);
        $enroll('S-100')->assertSessionHasErrors('record');
        $this->delete(route('school.admissions.destroy', $id))->assertSessionHasErrors('record');
    }

    public function test_existing_nisn_is_reported_instead_of_crashing(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->inSchool($school, fn () => $data['students'][0]->update(['nisn' => '0012345678']));
        $this->open($school, $data);
        $this->post('/ppdb', $this->form());
        $id = $this->application()->id;
        $this->actingAs($this->memberOf($school));
        $this->put(route('school.admissions.decide', $id), ['status' => 'accepted']);
        $this->post(route('school.admissions.enroll', $id), ['student_number' => 'S-99'])->assertSessionHasErrors('record');
    }

    public function test_quota_and_period_rules(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $period = $this->open($school, $data, ['quota' => 1]);
        $this->post('/ppdb', $this->form());
        $this->post('/ppdb', $this->form(['name' => 'Dewi']));
        $this->actingAs($this->memberOf($school));
        [$first, $second] = AdmissionApplication::query()->withoutGlobalScopes()->orderBy('id')->pluck('id')->all();
        $this->put(route('school.admissions.decide', $first), ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->put(route('school.admissions.decide', $second), ['status' => 'accepted'])->assertSessionHasErrors('status');
        $this->delete(route('school.admissions.periods.destroy', $period->id))->assertSessionHasErrors('record');
        $this->get(route('school.admissions.index', ['status' => 'accepted']))->assertInertia(fn (AssertableInertia $page) => $page->has('applications', 1)->where('counts.accepted', 1));
        $this->get(route('school.admissions.export'))->assertOk();
    }

    public function test_applicants_are_private_to_managers_of_the_same_school(): void
    {
        $school = $this->newSchool();
        $this->open($school, $this->seedAcademic($school));
        $this->post('/ppdb', $this->form());
        $id = $this->application()->id;
        $this->get(route('school.admissions.index'))->assertRedirect(route('login'));
        $this->actingAs($this->memberOf($school, SchoolRole::TEACHER))->get(route('school.admissions.index'))->assertForbidden();
        $this->actingAs($this->memberOf($this->newSchool()));
        $this->get(route('school.admissions.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('applications', 0));
        $this->put(route('school.admissions.decide', $id), ['status' => 'accepted'])->assertNotFound();
    }
}
