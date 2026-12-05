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
#[Description('Count manufacturing jobs, list jobs completed late, or compare the schedules and hours of specific manufacturing jobs. Scope is the complete demo job register.')]
class QueryProductionJobs extends Tool
{
    public const MODES = ['count', 'late', 'compare'];

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();
        $production = DB::table('factory_agents')->where('slug', 'production')->first(['manager_only']);
        if (! $user instanceof User || $production === null || Gate::forUser($user)->denies('view-factory-agent', (bool) $production->manager_only)) {
            return Response::error('Production access is required.');
        }

        $input = $request->validate([
            'mode' => ['required', 'in:'.implode(',', self::MODES)],
            'jobs' => ['required_if:mode,compare', 'prohibited_unless:mode,compare', 'array', 'list', 'min:2', 'max:10'],
            'jobs.*' => ['required', 'string', 'distinct', 'regex:/^JOB-[0-9]{3,8}$/D'],
        ]);
        $mode = $input['mode'];
        $query = DB::table('factory_records')->where('agent_slug', 'production');
        if ($mode === 'late') {
            $query->where('status', 'Completed late');
        } elseif ($mode === 'compare') {
            $query->whereIn('code', $input['jobs']);
        }

        $total = $query->count();
        $records = $mode === 'count' ? [] : $query->orderByDesc('recorded_on')->orderBy('code')
            ->limit(20)
            ->get(['code', 'title', 'status', 'recorded_on', 'details'])
            ->map(static function (stdClass $record): array {
                $details = json_decode($record->details, associative: true, flags: JSON_THROW_ON_ERROR);

                return [
                    'code' => $record->code,
                    'title' => $record->title,
                    'status' => $record->status,
                    'completed_on' => $record->recorded_on,
                    'due_on' => $details['Due date'],
                    'planned_hours' => $details['Planned hours'],
                    'actual_hours' => $details['Actual hours'],
                ];
            })->all();

        return Response::structured([
            'mode' => $mode,
            'total' => $total,
            'records' => $records,
            'missing_jobs' => array_values(array_diff($input['jobs'] ?? [], array_column($records, 'code'))),
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'mode' => $schema->string()->enum(self::MODES)->required(),
            'jobs' => $schema->array()->items($schema->string())->description('For comparisons, supply two to ten manufacturing job codes.'),
        ];
    }
}
