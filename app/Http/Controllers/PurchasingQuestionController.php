<?php

namespace App\Http\Controllers;

use App\Actions\InterpretFactoryQuestion;
use App\Mcp\FactoryMcpClient;
use App\Mcp\Tools\QueryPurchaseOrders;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server;

class PurchasingQuestionController extends Controller
{
    public function __invoke(Request $request, FactoryMcpClient $mcp, InterpretFactoryQuestion $interpret): JsonResponse
    {
        abort_unless(class_exists(Server::class), 503);

        $department = DB::table('factory_agents')->where('slug', 'purchasing')->first(['manager_only', 'factory_code']);
        abort_if($department === null, 404);
        Gate::authorize('view-factory-agent', (bool) $department->manager_only);

        $question = $request->validate(['question' => ['required', 'string', 'max:500']])['question'];
        $end = DB::table('factories')->where('code', $department->factory_code)->value('history_ends_on');
        $referenceDate = CarbonImmutable::parse($end)->addDay();

        $filters = $this->interpret($interpret, $question, $referenceDate);

        if ($filters === null) {
            return response()->json(['message' => 'The local model could not interpret the question. Try again in a moment.'], 503);
        }

        if ($filters['mode'] === 'unsupported') {
            throw ValidationException::withMessages([
                'question' => 'Try asking about purchase orders, late deliveries or order value. Include a PO, job or supplier code to narrow the results.',
            ]);
        }

        $result = $mcp->call('query-purchase-orders', array_filter($filters, fn (string $value): bool => $value !== ''));
        if ($result === null) {
            return response()->json(['message' => 'Purchasing could not retrieve matching records. Try rephrasing the question.'], 502);
        }

        return response()->json($result);
    }

    /** @return array<string, string>|null */
    private function interpret(InterpretFactoryQuestion $interpret, string $question, CarbonImmutable $referenceDate): ?array
    {
        $date = $referenceDate->toDateString();
        $instructions = <<<TEXT
            Convert the user's question into filters for a read-only purchase order tool.
            Use orders for order lookup and delivery details, late for late deliveries and supplier rankings,
            value for total purchase order value, and unsupported for unrelated or write requests or requests
            needing filters that the schema cannot express.
            Copy a PO-, JOB-, or SUP- code if present, otherwise return an empty reference.
            Return inclusive receipt dates in YYYY-MM-DD only if the user explicitly asks for a date
            or period. If none is requested, both dates must be empty. Never add a default period.
            All relative dates are as of {$date}, the day after the fictional data period ended.
            Last quarter means the preceding calendar quarter. Return only the requested JSON.
            TEXT;
        $modes = [...QueryPurchaseOrders::MODES, 'unsupported'];

        $filters = $interpret($instructions, $question, [
            'mode' => ['type' => 'string', 'enum' => $modes],
            'reference' => ['type' => 'string'],
            'from' => ['type' => 'string'],
            'to' => ['type' => 'string'],
        ]);
        if ($filters === null) {
            return null;
        }

        preg_match_all('/\b(?:PO|JOB|SUP)-[0-9]{3,8}\b/i', $question, $matches);
        $references = array_unique(array_map(strtoupper(...), $matches[0]));
        if (count($references) > 1) {
            $filters['mode'] = 'unsupported';
        }
        $filters['reference'] = reset($references) ?: '';

        if (preg_match('/\b(?:last|previous) (quarter|month|year)\b/i', $question, $period)) {
            [$start, $finish] = match (strtolower($period[1])) {
                'quarter' => [$referenceDate->startOfQuarter()->subQuarter(), $referenceDate->startOfQuarter()->subDay()],
                'month' => [$referenceDate->startOfMonth()->subMonth(), $referenceDate->startOfMonth()->subDay()],
                default => [$referenceDate->startOfYear()->subYear(), $referenceDate->startOfYear()->subDay()],
            };
            $filters['from'] = $start->toDateString();
            $filters['to'] = $finish->toDateString();
        } elseif (! preg_match('/\b(?:today|yesterday|since|before|after|between|until|through|last|past|previous|this|week|month|quarter|year|january|february|march|april|may|june|july|august|september|october|november|december|20\d{2})\b/i', $question)) {
            $filters['from'] = '';
            $filters['to'] = '';
        }

        $validator = Validator::make($filters, [
            'mode' => ['required', 'in:'.implode(',', $modes)],
            'reference' => ['present', 'string', 'regex:/^(?:(?:PO|JOB|SUP)-[0-9]{3,8})?$/'],
            'from' => ['present', 'string', 'date_format:Y-m-d'],
            'to' => ['present', 'string', 'date_format:Y-m-d', ...(! empty($filters['from']) ? ['after_or_equal:from'] : [])],
        ]);

        return $validator->passes() ? $validator->validated() : null;
    }
}
