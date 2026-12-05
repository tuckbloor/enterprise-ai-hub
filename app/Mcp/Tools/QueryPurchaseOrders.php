<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use stdClass;

#[IsReadOnly]
#[Description('Look up purchase orders, rank suppliers by number of late orders, or total purchase order value in GBP. Dates refer to receipt dates.')]
class QueryPurchaseOrders extends Tool
{
    public const MODES = ['orders', 'late', 'value'];

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();
        $department = DB::table('factory_agents')->where('slug', 'purchasing')->first(['manager_only']);

        if (! $user instanceof User || $department === null || Gate::forUser($user)->denies('view-factory-agent', (bool) $department->manager_only)) {
            return Response::error('Purchasing access is required.');
        }

        $filters = $request->validate([
            'mode' => ['required', 'in:'.implode(',', self::MODES)],
            'reference' => ['nullable', 'string', 'regex:/^(PO|JOB|SUP)-[0-9]{3,8}$/'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);

        $query = DB::table('factory_records')
            ->where('agent_slug', 'purchasing')
            ->orderByDesc('recorded_on')
            ->orderBy('code');

        $reference = $filters['reference'] ?? null;
        if ($reference !== null) {
            $referenceColumn = match (strtok($reference, '-')) {
                'PO' => 'code',
                'JOB' => 'job_code',
                'SUP' => 'details->Supplier',
                default => null,
            };

            if ($referenceColumn === null) {
                return Response::error('Unsupported reference.');
            }

            $query->where($referenceColumn, $reference);
        }

        if (isset($filters['from'])) {
            $query->where('recorded_on', '>=', $filters['from']);
        }

        if (isset($filters['to'])) {
            $query->where('recorded_on', '<=', $filters['to']);
        }

        $orders = $query->get(['code', 'job_code', 'recorded_on', 'title', 'details'])
            ->map(static function (stdClass $order): array {
                $details = json_decode($order->details, associative: true, flags: JSON_THROW_ON_ERROR);

                return [
                    'code' => $order->code,
                    'job_code' => $order->job_code,
                    'title' => $order->title,
                    'supplier' => $details['Supplier'],
                    'supplier_name' => $details['Supplier name'],
                    'received_on' => $order->recorded_on,
                    'promised_on' => $details['Promised date'],
                    'days_late' => $details['Days late'],
                    'value_gbp' => $details['Order value (GBP)'],
                ];
            });

        $lateOrders = $orders->filter(fn (array $order): bool => $order['days_late'] > 0);
        $mode = $filters['mode'];
        $evidence = $mode === 'late' ? $lateOrders : $orders;

        $suppliers = $mode === 'late'
            ? $lateOrders->groupBy('supplier')->map(fn ($group, string $supplier): array => [
                'code' => $supplier,
                'name' => $group->first()['supplier_name'],
                'late_orders' => $group->count(),
            ])->sortBy([['late_orders', 'desc'], ['code', 'asc']])->values()->all()
            : [];

        return Response::structured([
            'mode' => $mode,
            'reference' => $reference,
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'order_count' => $orders->count(),
            'late_count' => $lateOrders->count(),
            'order_value_gbp' => $orders->sum('value_gbp'),
            'evidence_count' => $evidence->count(),
            'evidence' => $evidence->take(20)->values()->all(),
            'suppliers' => $suppliers,
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'mode' => $schema->string()->enum(self::MODES)->required(),
            'reference' => $schema->string()->description('Optional PO-, JOB-, or SUP- identifier.'),
            'from' => $schema->string()->description('Optional earliest receipt date, YYYY-MM-DD.'),
            'to' => $schema->string()->description('Optional latest receipt date, YYYY-MM-DD.'),
        ];
    }
}
