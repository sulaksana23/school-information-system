<?php

namespace Tests\Feature\Console;

use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\AdmissionPeriod;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupDatabaseCommandTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = storage_path('framework/testing/backups-'.uniqid());
        File::ensureDirectoryExists($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_command_writes_a_gzip_dump_with_schema_and_rows(): void
    {
        School::create(['name' => 'Sekolah Cadangan']);

        $this->artisan('school:backup', ['--path' => $this->directory, '--no-prune' => true])
            ->assertExitCode(0);

        $files = glob($this->directory.'/school-*.sql.gz');
        $this->assertCount(1, $files);

        $dump = implode("\n", gzfile($files[0]) ?: []);
        $this->assertStringContainsString('CREATE TABLE', $dump);
        $this->assertStringContainsString('INSERT INTO', $dump);
        $this->assertStringContainsString('Sekolah Cadangan', $dump);
    }

    public function test_command_prunes_old_backups_beyond_the_keep_limit(): void
    {
        foreach (range(1, 3) as $i) {
            $path = $this->directory.'/school-2026010'.$i.'_000000.sql.gz';
            file_put_contents($path, gzencode('-- lama'));
            touch($path, time() - 86400 * (10 - $i));
        }

        $this->artisan('school:backup', ['--path' => $this->directory, '--keep' => 2])
            ->assertExitCode(0);

        $this->assertCount(2, glob($this->directory.'/school-*.sql.gz'));
    }

    public function test_applicant_documents_are_copied_and_removed_with_their_data(): void
    {
        Storage::fake('local');
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $path = 'admission-documents/'.$school->id.'/akta.pdf';
        Storage::disk('local')->put($path, 'isi akta');
        $document = $this->inSchool($school, function () use ($school, $data, $path) {
            $period = AdmissionPeriod::create(['academic_year_id' => $data['year']->id, 'name' => 'G1', 'opens_on' => '2026-01-01', 'closes_on' => '2026-02-01']);
            $application = AdmissionApplication::create([
                'school_id' => $school->id, 'admission_period_id' => $period->id, 'registration_number' => 'ABC', 'name' => 'Citra', 'gender' => 'female',
                'birth_date' => '2012-03-04', 'guardian_name' => 'Ibu', 'phone' => '08123456789', 'address' => 'Jalan', 'status' => 'submitted',
            ]);

            return AdmissionDocument::create(['school_id' => $school->id, 'admission_application_id' => $application->id, 'type' => 'birth_certificate', 'path' => $path, 'mime' => 'application/pdf', 'size' => 8]);
        });
        $this->artisan('school:backup', ['--path' => $this->directory])->assertExitCode(0);
        $this->assertSame('isi akta', file_get_contents($this->directory.'/'.$path));

        DB::table('admission_documents')->where('id', $document->id)->delete();
        $this->artisan('school:backup', ['--path' => $this->directory])->assertExitCode(0);
        $this->assertFileDoesNotExist($this->directory.'/'.$path);
    }

    public function test_backup_works_before_the_documents_table_exists(): void
    {
        Schema::drop('admission_documents');
        $this->artisan('school:backup', ['--path' => $this->directory])->assertExitCode(0);
        $this->assertCount(1, glob($this->directory.'/school-*.sql.gz'));
    }
}
