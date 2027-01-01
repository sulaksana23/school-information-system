<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->string('title', 100);
            // Bulan tagihan (tanggal 1); null untuk tagihan sekali bayar.
            $table->date('period')->nullable();
            // Rupiah utuh.
            $table->unsignedBigInteger('amount');
            $table->date('due_on');
            // Mencegah tagihan ganda walau tombol ditekan dua kali; null setelah dihapus.
            $table->string('active_key', 64)->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['school_id', 'active_key']);
            $table->index(['school_id', 'due_on']);
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('receipt_sequence');
            $table->unsignedBigInteger('amount');
            $table->date('paid_on');
            $table->string('method', 20);
            $table->string('note')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            // Pembayaran tidak pernah dihapus; salah catat dibatalkan dengan alasan.
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'receipt_sequence']);
        });
        Schema::create('admission_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->date('opens_on');
            $table->date('closes_on');
            $table->unsignedInteger('quota')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('admission_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_period_id')->constrained()->restrictOnDelete();
            $table->string('registration_number', 20)->unique();
            $table->string('name');
            $table->string('nisn', 20)->nullable();
            $table->string('gender', 10);
            $table->date('birth_date');
            $table->string('previous_school')->nullable();
            $table->string('study_program', 100)->nullable();
            $table->string('guardian_name');
            $table->string('phone', 30);
            $table->string('email')->nullable();
            $table->text('address');
            $table->string('status', 20)->default('submitted');
            $table->string('note', 500)->nullable();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['admission_applications', 'admission_periods', 'payments', 'invoices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
