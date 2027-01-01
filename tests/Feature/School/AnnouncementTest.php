<?php

namespace Tests\Feature\School;

use App\Enums\SchoolRole;
use App\Models\Announcement;
use App\Models\School;
use App\Support\SchoolClock;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function add(School $school, string $title, array $extra = []): Announcement
    {
        return $this->inSchool($school, fn () => Announcement::create(['title' => $title, 'body' => 'Isi', 'audience' => 'all', 'starts_on' => SchoolClock::today(), ...$extra]));
    }

    private function assertSees(School $school, SchoolRole $role, string $route, array $titles): void
    {
        $this->actingAs($this->memberOf($school, $role))->get(route($route))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('announcements', fn ($items) => collect($items)->pluck('title')->all() === $titles));
    }

    public function test_each_role_sees_only_current_announcements_meant_for_it(): void
    {
        $school = $this->newSchool();
        $today = Carbon::parse(SchoolClock::today());
        $this->add($school, 'Semua');
        $this->add($school, 'Guru', ['audience' => 'staff']);
        $this->add($school, 'Wali', ['audience' => 'portal']);
        $this->add($school, 'Besok', ['starts_on' => $today->copy()->addDay()->toDateString()]);
        $this->add($school, 'Kemarin', ['starts_on' => $today->copy()->subDays(3)->toDateString(), 'ends_on' => $today->copy()->subDay()->toDateString()]);
        $this->add($school, 'Hari terakhir', ['is_pinned' => true, 'starts_on' => $today->copy()->subDays(3)->toDateString(), 'ends_on' => $today->toDateString()]);
        $this->add($this->newSchool(), 'Sekolah lain');

        $this->assertSees($school, SchoolRole::TEACHER, 'dashboard', ['Hari terakhir', 'Guru', 'Semua']);
        $this->assertSees($school, SchoolRole::GUARDIAN, 'dashboard', ['Hari terakhir', 'Wali', 'Semua']);
        $this->assertSees($school, SchoolRole::GUARDIAN, 'portal.index', ['Hari terakhir', 'Wali', 'Semua']);
    }

    public function test_managers_write_change_and_delete_announcements(): void
    {
        $school = $this->newSchool();
        $form = ['title' => 'Libur', 'body' => 'Sekolah libur.', 'audience' => 'all', 'starts_on' => '2027-01-02', 'ends_on' => '', 'is_pinned' => false];
        $this->actingAs($this->memberOf($school, SchoolRole::TEACHER))->post(route('school.announcements.store'), $form)->assertForbidden();
        $this->actingAs($this->memberOf($school, SchoolRole::STAFF));
        $this->post(route('school.announcements.store'), [...$form, 'ends_on' => '2027-01-01'])->assertSessionHasErrors('ends_on');
        $this->post(route('school.announcements.store'), $form)->assertSessionHasNoErrors();
        $id = Announcement::query()->withoutGlobalScopes()->value('id');
        $this->put(route('school.announcements.update', $id), [...$form, 'title' => 'Libur semester'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('announcements', ['id' => $id, 'school_id' => $school->id, 'title' => 'Libur semester']);
        $this->get(route('school.audit-logs.index', ['type' => 'announcements']))->assertOk();

        $this->actingAs($this->memberOf($this->newSchool()));
        $this->put(route('school.announcements.update', $id), $form)->assertNotFound();
        $this->delete(route('school.announcements.destroy', $id))->assertNotFound();
        $this->actingAs($this->memberOf($school))->delete(route('school.announcements.destroy', $id))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('announcements', 0);
    }
}
