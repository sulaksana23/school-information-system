<?php

namespace Tests\Feature\School;

use App\Enums\SchoolRole;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SchoolLogoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_admin_uploads_and_removes_the_logo(): void
    {
        $school = $this->newSchool();
        $this->actingAs($this->memberOf($school));
        $this->get(route('school-logo.show', $school->id))->assertNotFound();
        $this->post(route('school.profile.logo.store'), ['logo' => UploadedFile::fake()->image('logo.png', 200, 200)])->assertSessionHasNoErrors();
        $this->assertNotNull($school->refresh()->logoUrl());
        $this->get($school->logoUrl())->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('school.profile.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('profile.logo_url', $school->logoUrl()));
        $this->delete(route('school.profile.logo.destroy'))->assertSessionHasNoErrors();
        $this->assertNull($school->refresh()->logoUrl());
        $this->assertDatabaseCount('school_logos', 0);
    }

    public function test_unsafe_or_small_files_and_teachers_are_refused(): void
    {
        $school = $this->newSchool();
        $this->actingAs($this->memberOf($school));
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post(route('school.profile.logo.store'), ['logo' => $svg])->assertSessionHasErrors('logo');
        $this->post(route('school.profile.logo.store'), ['logo' => UploadedFile::fake()->image('kecil.png', 10, 10)])->assertSessionHasErrors('logo');
        $this->actingAs($this->memberOf($school, SchoolRole::TEACHER));
        $this->post(route('school.profile.logo.store'), ['logo' => UploadedFile::fake()->image('logo.png', 200, 200)])->assertForbidden();
    }
}
