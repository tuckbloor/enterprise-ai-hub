<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FactoryDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            DB::table('factories')->updateOrInsert(['code' => 'FAC-001'], [
                'name' => 'Alder Span Engineering',
                'history_starts_on' => '2025-12-01',
                'history_ends_on' => '2026-11-30',
            ]);

            $this->registerAgents();

            foreach (range(0, 149) as $index) {
                $this->seedJobRecords($index);
            }
        });
    }

    private function registerAgents(): void
    {
        $departments = [
            'purchasing' => ['Purchasing', 'Purchase orders', 'Suppliers, material orders and incoming deliveries.', 'Which suppliers delivered late most often last quarter? Show the orders.'],
            'maintenance' => ['Maintenance', 'Work orders', 'Machine breakdowns, planned work and downtime.', 'Which machines lost the most production time last month?'],
            'quality' => ['Quality', 'Non-conformance reports', 'Inspection failures, rework and corrective actions.', 'Which defects keep coming back and which corrective actions are open?'],
            'production' => ['Production', 'Manufacturing jobs', 'Job schedules, production lines and actual hours.', 'Why did job JOB-1042 finish late?'],
            'finance' => ['Finance', 'Job cost reports', 'Job budgets, material costs and labour variances.', 'Why did job JOB-1042 go over budget?'],
            'hr' => ['HR', 'Training records', 'Staff qualifications, training history and renewal dates.', 'Which forklift qualifications expire in the next 30 days?'],
            'it' => ['IT / Infrastructure', 'Service incidents', 'Factory application outages and incident recovery.', 'Which services caused the most downtime last quarter?'],
            'documents' => ['Documents', 'Document records', 'Drawings, procedures and approval history.', 'Which approved inspection instruction applies to job JOB-1042?'],
        ];

        foreach ($departments as $slug => [$name, $recordType, $description, $question]) {
            DB::table('factory_agents')->upsert([[
                'slug' => $slug,
                'factory_code' => 'FAC-001',
                'name' => $name,
                'record_type' => $recordType,
                'description' => $description,
                'starter_question' => $question,
                'manager_only' => in_array($slug, ['finance', 'hr'], true),
            ]], ['slug'], ['factory_code', 'name', 'record_type', 'description', 'starter_question']);
        }
    }

    private function seedJobRecords(int $index): void
    {
        $scenario = $index === 149;
        $date = CarbonImmutable::create(2025, 12, 23)->addDays(intdiv(342 * $index, 149));
        $jobNumber = $scenario ? 1042 : 1100 + $index;
        $job = "JOB-{$jobNumber}";
        $asset = sprintf('AST-%03d', $scenario ? 21 : 1 + $index % 24);
        $supplier = sprintf('SUP-%03d', $scenario ? 14 : 1 + $index % 20);
        $batch = 'LOT-'.(3000 + $index);
        $product = $scenario ? 'Valve housing' : ['Pump casing', 'Flange assembly', 'Spindle sleeve', 'Valve housing', 'Bearing carrier'][$index % 5];
        $deliveryDelay = $scenario ? 3 : ($index % 7 === 0 ? 2 : 0);
        $downtime = $scenario ? 18 : ($index % 4 === 0 ? 2 + $index % 9 : 0);
        $rework = $scenario ? 3 : 1 + $index % 4;
        $plannedHours = $scenario ? 80 : 24 + $index % 75;
        $actualHours = $plannedHours + ($scenario ? 12 : $index % 13 - 4);
        $materialCost = $scenario ? 46000 : 800 + $index * 79;
        $labourCost = $scenario ? 32000 : $actualHours * 52;
        $reworkCost = $scenario ? 1800 : $rework * 92;
        $actualCost = $materialCost + $labourCost + $reworkCost;
        $budget = $scenario ? 70000 : $actualCost + ($index % 11 - 5) * 110;
        $openIncident = $index % 17 === 0 && $index > 130;
        $qualification = ['Forklift operation', 'Overhead crane operation', 'Dimensional inspection', 'CNC setup'][$index % 4];

        $records = [
            ['production', $job, $product, $deliveryDelay > 0 ? 'Completed late' : 'Completed', $date, [
                'Production line' => 'Line '.(1 + $index % 3),
                'Asset' => $asset,
                'Material batch' => $batch,
                'Due date' => $date->subDays($scenario ? 5 : $deliveryDelay)->toDateString(),
                'Planned hours' => $plannedHours,
                'Actual hours' => $actualHours,
                'Schedule note' => $scenario ? 'Material arrived three days late. A spindle stoppage and rework pushed completion a further two days.' : 'Completed after final inspection.',
            ]],
            ['purchasing', 'PO-'.(2400 + $index), "Materials for {$product}", $deliveryDelay > 0 ? 'Delivered late' : 'Delivered', $date->subDays(7), [
                'Supplier' => $supplier,
                'Supplier name' => $this->supplierName($supplier),
                'Material batch' => $batch,
                'Ordered on' => $date->subDays(21)->toDateString(),
                'Promised date' => $date->subDays(7 + $deliveryDelay)->toDateString(),
                'Days late' => $deliveryDelay,
                'Order value (GBP)' => $materialCost,
            ]],
            ['maintenance', 'WO-'.(3100 + $index), $downtime > 0 ? 'Spindle stoppage' : 'Scheduled machine service', 'Closed', $date->subDays(5), [
                'Asset' => $asset,
                'Asset name' => 'Machining centre '.substr($asset, 4),
                'Downtime hours' => $downtime,
                'Work carried out' => $downtime > 0 ? 'Replaced spindle bearings and confirmed alignment on a test cut.' : 'Inspected guards, checked lubrication and recorded the service.',
            ]],
            ['quality', 'NCR-'.(6200 + $index), ['Bore out of tolerance', 'Surface finish outside specification', 'Incorrect hole position'][$scenario ? 0 : $index % 3], $scenario || $index % 5 !== 0 ? 'Closed' : 'Open', $date->subDays(2), [
                'Material batch' => $batch,
                'Parts sent for rework' => $rework,
                'Corrective action' => 'Check fixture alignment before the next batch and confirm the first-piece measurement.',
                'Action due date' => $date->addDays(14)->toDateString(),
            ]],
            ['finance', "COST-{$jobNumber}", "Cost report for {$product}", $actualCost > $budget ? 'Over budget' : 'Within budget', $date, [
                'Budget (GBP)' => $budget,
                'Material (GBP)' => $materialCost,
                'Labour excluding rework (GBP)' => $labourCost,
                'Rework (GBP)' => $reworkCost,
                'Actual cost (GBP)' => $actualCost,
                'Variance (GBP)' => $actualCost - $budget,
            ]],
            ['hr', 'TRN-'.(1200 + $index), $qualification, 'Completed', $date, [
                'Employee' => sprintf('EMP-%03d', 1 + intdiv($index, 4)),
                'Shift' => intdiv($index, 4) % 2 === 0 ? 'Day' : 'Evening',
                'Expires on' => $date->addYear()->toDateString(),
                'Assessment' => 'Practical assessment passed.',
            ]],
            ['it', 'INC-'.(1100 + $index), ['Scheduling service interruption', 'Label printer queue stalled', 'Shop-floor terminal unavailable'][$index % 3], $openIncident ? 'Investigating' : 'Resolved', $date, [
                'Service' => ['Production scheduling', 'Label printing', 'Shop-floor terminals'][$index % 3],
                'Minutes interrupted' => $openIncident ? 'In progress' : 5 + $index % 46,
                'Impact' => 'Affected one production line.',
                'Recovery' => $openIncident ? 'Support team investigating.' : 'Service restored and tested with the production supervisor.',
            ]],
            ['documents', 'DOC-'.(8700 + $index), "{$product} inspection instruction", 'Approved', $date->subDays(22), [
                'Drawing' => 'DRW-'.(8700 + $index),
                'Current revision' => 'C',
                'Previous revision' => 'B (superseded)',
                'Approval' => 'Quality engineering',
                'Instruction' => 'Verify the first piece against the approved drawing. Record the bore diameter, hole position and surface finish before releasing the batch.',
            ]],
        ];

        $rows = [];
        foreach ($records as [$agent, $code, $title, $status, $recordDate, $details]) {
            $rows[] = [
                'code' => $code,
                'agent_slug' => $agent,
                'job_code' => in_array($agent, ['production', 'hr', 'it'], true) ? null : $job,
                'recorded_on' => $recordDate->toDateString(),
                'title' => $title,
                'status' => $status,
                'details' => json_encode($details, JSON_THROW_ON_ERROR),
            ];
        }

        DB::table('factory_records')->upsert($rows, ['code'], ['agent_slug', 'job_code', 'recorded_on', 'title', 'status', 'details']);
    }

    private function supplierName(string $code): string
    {
        $number = (int) substr($code, 4) - 1;
        $names = ['Kestrel Vale', 'Orchard Flint', 'Willow Crest', 'Bramble Shore', 'Ashmere'];

        return $names[$number % count($names)].' '.['Metals', 'Alloys', 'Castings', 'Components'][intdiv($number, count($names))];
    }
}
