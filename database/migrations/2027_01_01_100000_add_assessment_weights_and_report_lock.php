<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jenis asesmen + bobot per mata pelajaran, salinan rapor saat terbit, dan logo
 * sekolah. Jenis nilai lama ditebak dari nama asesmennya; tanpa bobot, jenis
 * tidak memengaruhi nilai akhir.
 */
return new class extends Migration
{
    private const GUESSES = [
        'midterm' => ['uts%', 'pts%', '% uts%', '% pts%', '%tengah semester%'],
        'final' => ['uas%', 'pas', 'pat', 'pas %', 'pat %', '% uas%', '%akhir semester%', '%akhir tahun%', '%ujian akhir%'],
        'practice' => ['%praktik%', '%praktek%', '%proyek%'],
    ];

    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            foreach (['weight_task', 'weight_practice', 'weight_midterm', 'weight_final'] as $column) {
                $table->unsignedTinyInteger($column)->nullable();
            }
        });
        Schema::table('grades', fn (Blueprint $table) => $table->string('category', 20)->default('task'));
        foreach (self::GUESSES as $category => $patterns) {
            DB::table('grades')->where('category', 'task')->where(function ($query) use ($patterns) {
                foreach ($patterns as $pattern) {
                    $query->orWhereRaw('lower(assessment_name) like ?', [$pattern]);
                }
            })->update(['category' => $category]);
        }
        Schema::table('report_cards', fn (Blueprint $table) => $table->json('published_document')->nullable());
        Schema::table('schools', fn (Blueprint $table) => $table->timestamp('logo_updated_at')->nullable());
        // Logo disimpan di basis data supaya ikut `school:backup`.
        Schema::create('school_logos', function (Blueprint $table) {
            $table->foreignId('school_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('mime', 30);
            $table->mediumText('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_logos');
        Schema::table('schools', fn (Blueprint $table) => $table->dropColumn('logo_updated_at'));
        Schema::table('report_cards', fn (Blueprint $table) => $table->dropColumn('published_document'));
        Schema::table('grades', fn (Blueprint $table) => $table->dropColumn('category'));
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn(['weight_task', 'weight_practice', 'weight_midterm', 'weight_final']));
    }
};
