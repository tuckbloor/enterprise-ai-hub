<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Mcp\Server;
use stdClass;

class FactoryAgentController extends Controller
{
    private const JOB_STARTERS = [
        'production' => 'Why did JOB-1042 finish late?',
        'maintenance' => 'Which machine stopped while running JOB-1042?',
        'quality' => 'How many parts from JOB-1042 needed rework?',
        'finance' => 'How much over budget was JOB-1042?',
    ];

    public function index(): Response
    {
        $recordCounts = DB::table('factory_records')
            ->select('agent_slug')
            ->selectRaw('count(*) as record_count')
            ->groupBy('agent_slug');

        $agents = DB::table('factory_agents')
            ->leftJoinSub($recordCounts, 'counts', 'counts.agent_slug', '=', 'factory_agents.slug')
            ->orderBy('name')
            ->get(['slug', 'name', 'description', 'record_type', 'manager_only', 'record_count'])
            ->map(function (stdClass $agent): array {
                $accessible = Gate::allows('view-factory-agent', (bool) $agent->manager_only);

                return [
                    'slug' => $agent->slug,
                    'name' => $agent->name,
                    'description' => $agent->description,
                    'record_type' => $agent->record_type,
                    'accessible' => $accessible,
                    'record_count' => $accessible ? (int) $agent->record_count : null,
                ];
            });

        return Inertia::render('Dashboard', [
            'factory' => DB::table('factories')->orderBy('code')->first(),
            'agents' => $agents,
        ]);
    }

    public function show(Request $request, string $agent): Response
    {
        $department = DB::table('factory_agents')->where('slug', $agent)->first();
        abort_if($department === null, 404);

        Gate::authorize('view-factory-agent', (bool) $department->manager_only);

        $recordCode = $request->query('record');
        abort_if($recordCode !== null && (! is_string($recordCode) || ! preg_match('/^[A-Z]+-[0-9]{3,8}$/D', $recordCode)), 404);

        $records = DB::table('factory_records')
            ->where('agent_slug', $agent)
            ->when($recordCode !== null, fn ($query) => $query->where('code', $recordCode))
            ->orderByDesc('recorded_on')
            ->orderBy('code')
            ->paginate(20, ['code', 'job_code', 'recorded_on', 'title', 'status', 'details'])
            ->through(static function (stdClass $record): stdClass {
                $record->details = json_decode($record->details, associative: true, flags: JSON_THROW_ON_ERROR);

                return $record;
            });

        return Inertia::render('FactoryAgent', [
            'agent' => [
                'slug' => $department->slug,
                'name' => $department->name,
                'description' => $department->description,
                'record_type' => $department->record_type,
                'starter_question' => self::JOB_STARTERS[$agent] ?? $department->starter_question,
                'questions_available' => class_exists(Server::class),
            ],
            'selectedRecord' => $recordCode,
            'records' => $records,
        ]);
    }
}
