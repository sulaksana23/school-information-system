<?php

namespace App\Services\Portal;

use App\Repositories\Portal\PortalRepository;
use App\Repositories\ReportCard\ReportCardRepository;
use App\Services\Finance\FinanceServiceImplement;
use App\Services\Tenancy\TenantContext;
use App\Support\SchoolClock;
use Itmm\EasyRepository\Service;

class PortalServiceImplement extends Service
{
    public function __construct(
        protected PortalRepository $mainRepository,
        protected ReportCardRepository $reportCards,
        protected FinanceServiceImplement $finance,
    ) {}

    public function page(int $userId): array
    {
        $student = $this->mainRepository->studentForUser($userId);

        if ($student === null) {
            return ['linked' => false, 'today' => SchoolClock::today()];
        }

        $enrollment = $this->mainRepository->currentEnrollment($student);
        $yearId = $enrollment['academic_year_id'] ?? null;
        $classId = $enrollment['school_class_id'] ?? null;

        return [
            'linked' => true,
            'today' => SchoolClock::today(),
            'student' => [
                'name' => $student->name,
                'student_number' => $student->student_number,
                'nisn' => $student->nisn,
                'status_label' => $student->status->label(),
                'class_name' => $enrollment['class_name'] ?? null,
                'year_name' => $enrollment['year_name'] ?? null,
            ],
            'attendance' => $this->mainRepository->attendanceSummary($student->id, $yearId),
            'grades' => $this->mainRepository->grades($student->id, $yearId),
            'report_cards' => $this->reportCards->publishedFor($student->id),
            'invoices' => $this->finance->forPortal($userId),
            'is_college' => (bool) TenantContext::active()->school()?->level?->isCollege(),
            'schedule' => $this->mainRepository->schedule($classId, $yearId),
        ];
    }
}
