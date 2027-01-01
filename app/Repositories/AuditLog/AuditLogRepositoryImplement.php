<?php

namespace App\Repositories\AuditLog;

use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\CourseSelection;
use App\Models\Grade;
use App\Models\GradeCorrection;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ReportCard;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Support\SchoolClock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Itmm\EasyRepository\Implementations\Eloquent;

class AuditLogRepositoryImplement extends Eloquent implements AuditLogRepository
{
    public function __construct(protected AuditLog $model) {}

    public function paginate(?string $type, int $perPage): LengthAwarePaginator
    {
        $page = AuditLog::query()->with('user:id,name')
            ->when($type, fn ($query) => $query->where('auditable_type', $type))
            ->latest('id')->paginate($perPage)->withQueryString();

        // Label subjek (siswa + konteks) diambil sekali per tipe, bukan per baris.
        $logs = $page->getCollection();
        $ids = fn (string $type) => $logs->where('auditable_type', $type)->pluck('auditable_id');
        $grades = Grade::query()->with(['enrollment.student:id,name', 'subject:id,name'])
            ->whereIn('id', $ids('grade'))->get()->keyBy('id');
        $attendances = Attendance::query()->with('enrollment.student:id,name')
            ->whereIn('id', $ids('attendance'))->get()->keyBy('id');
        $reportCards = ReportCard::query()->with('enrollment.student:id,name')
            ->whereIn('id', $ids('report-card'))->get()->keyBy('id');
        // Master data bisa sudah di-soft delete; label tetap ditampilkan.
        $students = Student::withTrashed()->whereIn('id', $ids('students'))->get(['id', 'student_number', 'name'])->keyBy('id');
        $teachers = Teacher::withTrashed()->whereIn('id', $ids('teachers'))->get(['id', 'employee_number', 'name'])->keyBy('id');
        $classes = SchoolClass::query()->whereIn('id', $ids('classes'))->get(['id', 'name'])->keyBy('id');
        $subjects = Subject::query()->whereIn('id', $ids('subjects'))->get(['id', 'code', 'name'])->keyBy('id');
        $years = AcademicYear::query()->whereIn('id', $ids('academic-years'))->get(['id', 'name'])->keyBy('id');

        $enrollments = StudentEnrollment::query()->with(['student:id,name', 'schoolClass:id,name'])->whereIn('id', $ids('enrollments'))->get()->keyBy('id');
        $selections = CourseSelection::query()->with('enrollment.student:id,name')->whereIn('id', $ids('course-selections'))->get()->keyBy('id');
        $invoices = Invoice::query()->withTrashed()->with('student:id,name')->whereIn('id', $ids('invoices'))->get()->keyBy('id');
        $payments = Payment::query()->with('invoice.student:id,name')->whereIn('id', $ids('payments'))->get()->keyBy('id');
        $admissions = AdmissionApplication::query()->whereIn('id', $ids('admissions'))->get(['id', 'registration_number', 'name'])->keyBy('id');
        $announcements = Announcement::query()->whereIn('id', $ids('announcements'))->get(['id', 'title'])->keyBy('id');
        $corrections = GradeCorrection::query()->with(['schoolClass:id,name', 'subject:id,name'])->whereIn('id', $ids('grade-corrections'))->get()->keyBy('id');

        $page->setCollection($logs->map(function (AuditLog $log) use ($grades, $attendances, $reportCards, $students, $teachers, $classes, $subjects, $years, $enrollments, $selections, $invoices, $payments, $admissions, $announcements, $corrections) {
            $subject = match ($log->auditable_type) {
                'grade' => ($row = $grades->get($log->auditable_id))
                    ? "{$row->enrollment?->student?->name} · {$row->subject?->name} · {$row->assessment_name}" : null,
                'attendance' => ($row = $attendances->get($log->auditable_id))
                    ? "{$row->enrollment?->student?->name} · {$row->attendance_date?->format('Y-m-d')}" : null,
                'report-card' => ($row = $reportCards->get($log->auditable_id))
                    ? "{$row->enrollment?->student?->name} · Semester {$row->semester}" : null,
                'students' => ($row = $students->get($log->auditable_id))
                    ? "{$row->student_number} · {$row->name}" : null,
                'teachers' => ($row = $teachers->get($log->auditable_id))
                    ? "{$row->employee_number} · {$row->name}" : null,
                'classes' => ($row = $classes->get($log->auditable_id)) ? $row->name : null,
                'subjects' => ($row = $subjects->get($log->auditable_id))
                    ? "{$row->code} · {$row->name}" : null,
                'academic-years' => ($row = $years->get($log->auditable_id)) ? $row->name : null,
                'enrollments' => ($row = $enrollments->get($log->auditable_id))
                    ? "{$row->student?->name} · {$row->schoolClass?->name}" : null,
                'course-selections' => ($row = $selections->get($log->auditable_id))
                    ? "{$row->enrollment?->student?->name} · Semester {$row->semester}" : null,
                'invoices' => ($row = $invoices->get($log->auditable_id)) ? "{$row->student?->name} · {$row->title}" : null,
                'payments' => ($row = $payments->get($log->auditable_id))
                    ? "{$row->receiptNumber()} · {$row->invoice?->student?->name}" : null,
                'admissions' => ($row = $admissions->get($log->auditable_id)) ? "{$row->registration_number} · {$row->name}" : null,
                'announcements' => $announcements->get($log->auditable_id)?->title,
                'grade-corrections' => ($row = $corrections->get($log->auditable_id))
                    ? "{$row->schoolClass?->name} · {$row->subject?->name} · {$row->assessment_name}" : null,
                default => null,
            };

            return [
                'id' => $log->id, 'event' => $log->event, 'type' => $log->auditable_type,
                'subject' => $subject ?? "#{$log->auditable_id}", 'user_name' => $log->user?->name,
                'old_values' => $log->old_values, 'new_values' => $log->new_values,
                'created_at' => SchoolClock::display($log->created_at),
            ];
        }));

        return $page;
    }
}
