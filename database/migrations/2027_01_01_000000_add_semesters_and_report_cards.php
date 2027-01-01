<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nilai per semester, KKM/SKS mata pelajaran, program studi kelas, dan isian
 * rapor. Nilai lama dibagi ke semester menurut tanggal asesmennya: paruh kedua
 * tahun ajaran menjadi semester 2, sisanya semester 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->string('city', 100)->nullable();
            $table->string('headmaster_number', 40)->nullable();
        });
        Schema::table('academic_years', function (Blueprint $table) {
            $table->date('second_semester_starts_at')->nullable();
        });
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('subject_group', 80)->nullable();
            $table->decimal('passing_score', 5, 2)->nullable();
            $table->unsignedTinyInteger('credits')->nullable();
        });
        Schema::table('school_classes', function (Blueprint $table) {
            $table->string('study_program', 120)->nullable();
        });
        Schema::table('grades', function (Blueprint $table) {
            $table->unsignedTinyInteger('semester')->default(1);
        });

        foreach (DB::table('academic_years')->get(['id', 'starts_at']) as $year) {
            DB::table('grades')
                ->whereIn('student_enrollment_id', fn ($query) => $query->select('id')
                    ->from('student_enrollments')->where('academic_year_id', $year->id))
                ->where('assessment_date', '>=', Carbon::parse($year->starts_at)->addMonthsNoOverflow(6)->toDateString())
                ->update(['semester' => 2]);
        }

        // Index baru dibuat sebelum yang lama dilepas: MariaDB memakainya
        // sebagai penopang foreign key student_enrollment_id.
        Schema::table('grades', function (Blueprint $table) {
            $table->unique(['student_enrollment_id', 'subject_id', 'semester', 'assessment_name'], 'grade_semester_assessment_unique');
        });
        Schema::table('grades', function (Blueprint $table) {
            $table->dropUnique('grade_assessment_unique');
        });

        Schema::create('report_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_enrollment_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->string('spiritual_attitude', 20)->nullable();
            $table->string('social_attitude', 20)->nullable();
            $table->text('homeroom_note')->nullable();
            $table->json('extracurriculars')->nullable();
            $table->json('achievements')->nullable();
            $table->json('subject_notes')->nullable();
            $table->string('decision', 20)->nullable();
            $table->date('issued_on')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_enrollment_id', 'semester']);
        });
    }

    /** Gagal bila satu asesmen bernama sama sudah ada di kedua semester; ganti namanya dulu. */
    public function down(): void
    {
        Schema::dropIfExists('report_cards');
        Schema::table('grades', function (Blueprint $table) {
            $table->unique(['student_enrollment_id', 'subject_id', 'assessment_name'], 'grade_assessment_unique');
        });
        Schema::table('grades', function (Blueprint $table) {
            $table->dropUnique('grade_semester_assessment_unique');
        });
        Schema::table('grades', fn (Blueprint $table) => $table->dropColumn('semester'));
        Schema::table('school_classes', fn (Blueprint $table) => $table->dropColumn('study_program'));
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn(['subject_group', 'passing_score', 'credits']));
        Schema::table('academic_years', fn (Blueprint $table) => $table->dropColumn('second_semester_starts_at'));
        Schema::table('schools', fn (Blueprint $table) => $table->dropColumn(['city', 'headmaster_number']));
    }
};
