<?php

namespace App\Http\Controllers;

use App\Actions\InterpretFactoryQuestion;
use App\Actions\InvestigateFactoryJob;
use App\Mcp\FactoryMcpClient;
use App\Mcp\Tools\QueryProductionJobs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Mcp\Server;

class JobInvestigationController extends Controller
{
    public function show(Request $request): Response
    {
        $starter = $request->query('question');

        return Inertia::render('JobInvestigation', [
            'available' => class_exists(Server::class),
            'starterQuestion' => is_string($starter) ? mb_substr($starter, 0, 500) : '',
        ]);
    }

    public function __invoke(Request $request, InterpretFactoryQuestion $interpret, InvestigateFactoryJob $investigate, FactoryMcpClient $mcp): JsonResponse
    {
        abort_unless(class_exists(Server::class), 503);

        $input = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'previous_job' => ['nullable', 'string', 'regex:/^JOB-[0-9]{3,8}$/D'],
        ]);
        $question = $input['question'];
        preg_match_all('/\bJOB-[0-9]{3,8}\b/i', $question, $matches);
        $jobs = array_values(array_unique(array_map(strtoupper(...), $matches[0])));

        if (count($jobs) > 1 || ($jobs === [] && preg_match('/\b(?:jobs|job register|job count)\b/i', $question))) {
            return $this->acrossJobs($question, $jobs, $interpret, $mcp);
        }

        $job = $jobs[0] ?? $input['previous_job'] ?? null;

        if (! is_string($job)) {
            throw ValidationException::withMessages(['question' => 'Ask about all jobs, or include a job code such as JOB-1042 for a specific investigation.']);
        }

        $instructions = <<<'TEXT'
            Route a read-only question about one manufacturing job. The job has already been selected.
            overview: a general investigation or a combined question about lateness and budget.
            schedule: delivery date, schedule impact, or why the job was late.
            cost: budget, actual costs, rework cost, or cost breakdown.
            maintenance: machine, work order, repair, stoppage, or downtime.
            quality: defects, rework quantity, inspections, or corrective actions.
            purchasing: suppliers, PO, or whether materials arrived on time.
            sources: requests for evidence or the underlying records.
            unsupported: changes, unrelated topics, or questions outside these categories.
            Return the scope as JSON.
            TEXT;
        $scopes = [...array_keys(InvestigateFactoryJob::SCOPES), 'unsupported'];
        $route = $interpret($instructions, $question, ['scope' => ['type' => 'string', 'enum' => $scopes]]);
        $scope = $route['scope'] ?? null;

        if (! in_array($scope, $scopes, true)) {
            return response()->json(['message' => 'The local AI model is unavailable. Try again in a moment.'], 503);
        }

        if ($scope === 'unsupported') {
            throw ValidationException::withMessages(['question' => 'Ask about the job schedule, purchase orders, downtime, quality, costs or supporting records.']);
        }

        $answer = $investigate($job, $scope);
        if ($answer === null) {
            return response()->json(['message' => 'The job records could not be retrieved. Try again.'], 502);
        }

        return response()->json($answer);
    }

    /** @param list<string> $jobs */
    private function acrossJobs(string $question, array $jobs, InterpretFactoryQuestion $interpret, FactoryMcpClient $mcp): JsonResponse
    {
        $production = DB::table('factory_agents')->where('slug', 'production')->first(['manager_only']);
        abort_if($production === null, 404);
        Gate::authorize('view-factory-agent', (bool) $production->manager_only);

        if (count($jobs) > 10) {
            throw ValidationException::withMessages(['question' => 'Compare up to ten job codes at a time.']);
        }

        $simpleQuestion = strtolower(rtrim(trim($question), '?.!'));
        $mode = match ($simpleQuestion) {
            'how many jobs are on the system', 'how many jobs are in the system', 'how many jobs are there' => 'count',
            'which jobs finished late' => 'late',
            default => null,
        };

        if ($mode === null) {
            $instructions = <<<'TEXT'
                Classify this read-only question about the factory job register.
                count: total job count across the entire register.
                late: list or count jobs that finished late, across the entire register.
                compare: compare schedules or production hours of two or more explicit JOB codes.
                unsupported: date filtering, filters on other fields, costs, other department records,
                requests to modify records, and any request that cannot be answered by the above modes.
                Return the mode as JSON.
                TEXT;
            $modes = [...QueryProductionJobs::MODES, 'unsupported'];
            $route = $interpret($instructions, $question, ['mode' => ['type' => 'string', 'enum' => $modes]]);
            $mode = $route['mode'] ?? null;
            if (! in_array($mode, $modes, true)) {
                return response()->json(['message' => 'The local AI model is unavailable. Try again in a moment.'], 503);
            }
        }

        if ($mode === 'unsupported' || ($mode === 'compare') !== ($jobs !== [])) {
            throw ValidationException::withMessages(['question' => 'Try a total job count, ask which jobs finished late, or compare the schedules of two or more job codes.']);
        }

        $arguments = ['mode' => $mode];
        if ($mode === 'compare') {
            $arguments['jobs'] = $jobs;
        }
        $portfolio = $mcp->call('query-production-jobs', $arguments);
        if ($portfolio === null) {
            return response()->json(['message' => 'The production job register could not be retrieved. Try again.'], 502);
        }

        return response()->json(['job' => null, 'scope' => 'portfolio', 'findings' => [], 'portfolio' => $portfolio]);
    }
}
