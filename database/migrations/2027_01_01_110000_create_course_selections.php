<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** KRS per mahasiswa. Mahasiswa tanpa KRS disetujui tetap mengikuti paket mata kuliah kelasnya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', fn (Blueprint $table) => $table->unsignedTinyInteger('course_selection_semester')->nullable());
        Schema::create('course_selections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_enrollment_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->string('status', 20)->default('draft');
            $table->string('note', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['student_enrollment_id', 'semester']);
        });
        Schema::create('course_selection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_selection_id')->constrained()->cascadeOnDelete();
            // Kelas tempat mata kuliah diambil; boleh berbeda dari kelas asal mahasiswa.
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['course_selection_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_selection_items');
        Schema::dropIfExists('course_selections');
        Schema::table('schools', fn (Blueprint $table) => $table->dropColumn('course_selection_semester'));
    }
};
