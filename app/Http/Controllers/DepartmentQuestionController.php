<?php

namespace App\Http\Controllers;

use App\Actions\InterpretFactoryQuestion;
use App\Mcp\FactoryMcpClient;
use App\Mcp\Tools\QueryDepartmentRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server;

class DepartmentQuestionController extends Controller
{
    public function __invoke(Request $request, string $agent, InterpretFactoryQuestion $interpret, FactoryMcpClient $mcp): JsonResponse
    {
        abort_unless(class_exists(Server::class), 503);

        $registry = DB::table('factory_agents')->where('slug', $agent)->first(['manager_only']);
        abort_if($registry === null, 404);
        Gate::authorize('view-factory-agent', (bool) $registry->manager_only);

        $question = $request->validate(['question' => ['required', 'string', 'max:500']])['question'];
        $instructions = match ($agent) {
            'hr' => 'Classify HR questions as expiry for training renewal dates or lookup for existing qualifications and staff training records.',
            'it' => 'Classify IT service questions as downtime for duration or most downtime, open for unresolved incidents, or lookup for incident details.',
            'documents' => 'Classify document questions as approved for current approved drawings, instructions or revisions, or lookup for general document details.',
            default => abort(404),
        };

        $modes = [...QueryDepartmentRecords::MODES[$agent], 'unsupported'];
        $route = $interpret($instructions.' Return unsupported for write requests, unrelated topics, or questions outside the listed categories. Return the mode as JSON.', $question, [
            'mode' => ['type' => 'string', 'enum' => $modes],
        ]);
        $mode = $route['mode'] ?? null;
        if (! in_array($mode, $modes, true)) {
            return response()->json(['message' => 'The local AI model is unavailable. Try again in a moment.'], 503);
        }

        preg_match_all('/\b(?:TRN|EMP|INC|DOC|DRW|JOB)-[0-9]{3,8}\b/i', $question, $matches);
        $references = array_values(array_unique(array_map(strtoupper(...), $matches[0])));
        if ($mode === 'unsupported' || count($references) > 1) {
            throw ValidationException::withMessages(['question' => 'Try a starter question or ask about one record at a time.']);
        }

        if ($agent === 'documents' && $mode === 'lookup' && preg_match('/\b(?:approved|current revision|latest revision)\b/i', $question)) {
            $mode = 'approved';
        }

        $arguments = ['department' => $agent, 'mode' => $mode];
        if (isset($references[0])) {
            $arguments['reference'] = $references[0];
        }

        if ($agent === 'hr') {
            foreach (QueryDepartmentRecords::QUALIFICATIONS as $term => $qualification) {
                if (preg_match('/\b'.$term.'\b/i', $question)) {
                    $arguments['qualification'] = $term;
                    break;
                }
            }
            if ($mode === 'expiry' && preg_match('/\b([0-9]{1,3})\s+days?\b/i', $question, $days)) {
                if ((int) $days[1] < 1 || (int) $days[1] > 365) {
                    throw ValidationException::withMessages(['question' => 'Enter a renewal window between 1 and 365 days.']);
                }
                $arguments['days'] = $days[1];
            }
        }

        if ($agent === 'it' && preg_match('/\b(?:last|previous) (?:calendar )?quarter\b/i', $question)) {
            $arguments['period'] = 'last_quarter';
        }

        $result = $mcp->call('query-department-records', $arguments);

        if ($result === null) {
            throw ValidationException::withMessages(['question' => 'Check the record code and try a question for this department.']);
        }

        return response()->json($result);
    }
}
