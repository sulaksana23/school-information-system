<?php

namespace Tests\Feature\Console;

use App\Console\Commands\DemoSchoolCommand;
use App\Models\School;
use App\Models\User;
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
