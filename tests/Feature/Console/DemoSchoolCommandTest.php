<?php

namespace Tests\Feature\Console;

use App\Console\Commands\DemoSchoolCommand;
use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DemoSchoolCommandTest extends TestCase
{
    public function test_every_demo_role_can_sign_in(): void
    {
        $this->withoutVite();
        $this->artisan('school:demo', ['--password' => 'demo-pass-123'])->assertSuccessful();

        foreach (['admin', 'staff', 'teacher', 'guardian'] as $role) {
            $this->post(route('login.store'), ['email' => "{$role}@demo.test", 'password' => 'demo-pass-123'])->assertSessionHasNoErrors();
            $this->get(route('dashboard'))->assertOk();
            $this->post(route('logout'));
        }
        $this->assertDatabaseCount('students', 36);
        $this->assertDatabaseCount('invoices', 108);
        $this->assertDatabaseCount('admission_applications', 3);
    }

    public function test_every_level_gets_printable_report_cards(): void
    {
        $this->withoutVite();
        foreach (['sd', 'sma', 'pt'] as $level) {
            $this->artisan('school:demo', ['--password' => 'demo-pass-123', '--level' => $level])->assertSuccessful();
            $class = SchoolClass::withoutGlobalScopes()->latest('id')->first();
            $year = AcademicYear::withoutGlobalScopes()->where('is_active', true)->latest('id')->first();
            $this->actingAs(User::query()->where('email', 'admin@demo.test')->sole())
                ->get(route('school.report-cards.print-class', ['classId' => $class->id, 'academic_year_id' => $year->id, 'semester' => 1]))
                ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->has('documents', 12)->has('documents.0.subjects', 6)->where('documents.0.is_college', $level === 'pt'));
            $this->assertDatabaseCount('course_selections', $level === 'pt' ? 2 : 0);
            User::query()->delete();
            $this->app['auth']->forgetGuards();
            session()->flush();
        }
        $this->artisan('school:demo', ['--level' => 'tidak-ada'])->assertFailed();
    }

    public function test_it_refuses_to_run_twice(): void
    {
        $this->artisan('school:demo')->assertSuccessful();
        $this->artisan('school:demo')->assertFailed();
        $this->assertSame(1, School::query()->where('name', DemoSchoolCommand::SCHOOL_NAME)->count());
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('school:demo')->assertFailed();
        $this->assertSame(0, User::query()->count());
    }
}
