<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jenis berkas yang diminta pada gelombang ini; kosong = tidak ada unggahan.
        Schema::table('admission_periods', fn (Blueprint $table) => $table->json('documents')->nullable());
        Schema::create('admission_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('path');
            $table->string('mime', 50);
            $table->unsignedInteger('size');
            $table->timestamps();
            $table->unique(['admission_application_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_documents');
        Schema::table('admission_periods', fn (Blueprint $table) => $table->dropColumn('documents'));
    }
};
