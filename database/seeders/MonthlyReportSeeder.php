<?php

namespace Database\Seeders;

use App\Models\MonthlyReport;
use Illuminate\Database\Seeder;

class MonthlyReportSeeder extends Seeder
{
    /**
     * Seed the last three monthly emergency response reports.
     */
    public function run(): void
    {
        if (MonthlyReport::query()->exists()) {
            return;
        }

        $currentMonth = now()->startOfMonth();

        $reports = [
            [$currentMonth->copy(), 'approved'],
            [$currentMonth->copy()->subMonthNoOverflow(), 'approved'],
            [$currentMonth->copy()->subMonthsNoOverflow(2), 'draft'],
        ];

        foreach ($reports as [$start, $status]) {
            MonthlyReport::create([
                'title' => 'Incident Report of Emergency Response',
                'period_start' => $start->toDateString(),
                'period_end' => $start->copy()->endOfMonth()->toDateString(),
                'prepared_by' => 'Maria B. Dela Cruz',
                'prepared_by_position' => 'CDRRMO Operations Officer',
                'approved_by' => $status === 'approved' ? 'Engr. Ramon L. Bautista' : null,
                'approved_by_position' => $status === 'approved' ? 'CDRRMO Officer-in-Charge' : null,
                'status' => $status,
            ]);
        }
    }
}
