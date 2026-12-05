<?php

namespace App\Actions;

use App\Mcp\FactoryMcpClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class InvestigateFactoryJob
{
    public const SCOPES = [
        'overview' => ['production', 'purchasing', 'maintenance', 'quality', 'finance'],
        'schedule' => ['production', 'purchasing', 'maintenance', 'quality'],
        'cost' => ['finance'],
        'maintenance' => ['maintenance'],
        'quality' => ['quality'],
        'purchasing' => ['purchasing'],
        'sources' => ['production', 'purchasing', 'maintenance', 'quality', 'finance'],
    ];

    public function __construct(private FactoryMcpClient $mcp) {}

    /** @return array<string, mixed>|null */
    public function __invoke(string $job, string $scope): ?array
    {
        $departments = self::SCOPES[$scope];
        $registry = DB::table('factory_agents')
            ->whereIn('slug', array_unique(['production', ...$departments]))
            ->get(['slug', 'name', 'manager_only'])
            ->keyBy('slug');

        $production = $registry->get('production');
        abort_if($production === null, 404);
        Gate::authorize('view-factory-agent', (bool) $production->manager_only);

        $jobResult = $this->mcp->call('query-job-records', ['department' => 'production', 'job' => $job]);
        if ($jobResult === null) {
            return null;
        }

        abort_if(empty($jobResult['records']), 404, 'That job could not be found.');

        $findings = [];
        foreach ($departments as $department) {
            $agent = $registry->get($department);
            $name = $agent->name ?? ucfirst($department);
            $finding = ['department' => $department, 'name' => $name, 'status' => 'unavailable', 'records' => []];

            if ($agent === null) {
                $findings[] = $finding;

                continue;
            }

            if (Gate::denies('view-factory-agent', (bool) $agent->manager_only)) {
                $findings[] = [...$finding, 'status' => 'restricted'];

                continue;
            }

            $response = match ($department) {
                'production' => $jobResult,
                'purchasing' => $this->mcp->call('query-purchase-orders', ['mode' => 'orders', 'reference' => $job]),
                default => $this->mcp->call('query-job-records', ['department' => $department, 'job' => $job]),
            };

            if ($response !== null) {
                $records = $department === 'purchasing' ? $this->purchaseEvidence($response['evidence']) : $response['records'];
                $finding = [...$finding, 'status' => 'available', 'records' => $records];
            }

            $findings[] = $finding;
        }

        return ['job' => $job, 'scope' => $scope, 'findings' => $findings];
    }

    /**
     * @param  list<array<string, mixed>>  $orders
     * @return list<array<string, mixed>>
     */
    private function purchaseEvidence(array $orders): array
    {
        return array_map(static fn (array $order): array => [
            'code' => $order['code'],
            'title' => $order['title'],
            'status' => $order['days_late'] > 0 ? 'Delivered late' : 'Delivered',
            'recorded_on' => $order['received_on'],
            'details' => [
                'Supplier' => $order['supplier_name'],
                'Promised date' => $order['promised_on'],
                'Days late' => $order['days_late'],
                'Order value (GBP)' => $order['value_gbp'],
            ],
        ], $orders);
    }
}
