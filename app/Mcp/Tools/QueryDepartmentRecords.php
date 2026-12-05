<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Collection;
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
#[Description('Read fictional HR qualifications, IT incidents and downtime, or approved engineering documents. Cite the returned source records.')]
class QueryDepartmentRecords extends Tool
{
    public const MODES = [
        'hr' => ['lookup', 'expiry'],
        'it' => ['lookup', 'open', 'downtime'],
        'documents' => ['lookup', 'approved'],
    ];

    private const REFERENCE_COLUMNS = [
        'hr' => ['TRN' => 'code', 'EMP' => 'details->Employee'],
        'it' => ['INC' => 'code'],
        'documents' => ['DOC' => 'code', 'DRW' => 'details->Drawing', 'JOB' => 'job_code'],
    ];

    public const QUALIFICATIONS = [
        'forklift' => 'Forklift operation',
        'crane' => 'Overhead crane operation',
        'inspection' => 'Dimensional inspection',
        'cnc' => 'CNC setup',
    ];

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return Response::error('Sign in to read factory records.');
        }

        $input = $request->validate([
            'department' => ['required', 'in:'.implode(',', array_keys(self::MODES))],
            'mode' => ['required', 'string'],
            'reference' => ['nullable', 'string', 'regex:/^[A-Z]+-[0-9]{3,8}$/D'],
            'qualification' => ['nullable', 'in:'.implode(',', array_keys(self::QUALIFICATIONS))],
            'days' => ['nullable', 'integer', 'between:1,365'],
            'period' => ['nullable', 'in:last_quarter'],
        ]);
        $department = $input['department'];
        $mode = $input['mode'];

        $registry = DB::table('factory_agents')->where('slug', $department)->first(['manager_only', 'factory_code']);
        if ($registry === null || Gate::forUser($user)->denies('view-factory-agent', (bool) $registry->manager_only)) {
            return Response::error('Department access is required.');
        }

        if (! in_array($mode, self::MODES[$department], true)) {
            return Response::error('This query mode does not apply to the selected department.');
        }

        $query = DB::table('factory_records')->where('agent_slug', $department)->orderByDesc('recorded_on')->orderBy('code');

        if (isset($input['reference'])) {
            $prefix = explode('-', $input['reference'], 2)[0];
            $column = self::REFERENCE_COLUMNS[$department][$prefix] ?? null;
            if ($column === null) {
                return Response::error('This reference does not apply to the selected department.');
            }
            $query->where($column, $input['reference']);
        }

        if ($department === 'hr' && isset($input['qualification'])) {
            $query->where('title', self::QUALIFICATIONS[$input['qualification']]);
        }

        $from = null;
        $to = null;
        $historyEnd = DB::table('factories')->where('code', $registry->factory_code)->value('history_ends_on');
        $asOf = CarbonImmutable::parse($historyEnd)->addDay();
        if ($mode === 'expiry') {
            $from = $asOf->toDateString();
            $to = $asOf->addDays((int) ($input['days'] ?? 30) - 1)->toDateString();
            $query->whereBetween('details->Expires on', [$from, $to])->reorder('details->Expires on')->orderBy('code');
        } elseif ($department === 'it' && isset($input['period'])) {
            $quarterStart = $asOf->startOfQuarter();
            $from = $quarterStart->subQuarter()->toDateString();
            $to = $quarterStart->subDay()->toDateString();
            $query->whereBetween('recorded_on', [$from, $to]);
        }

        if ($mode === 'open') {
            $query->where('status', 'Investigating');
        } elseif ($mode === 'approved') {
            $query->where('status', 'Approved');
        }

        $records = $query->get(['code', 'title', 'status', 'recorded_on', 'details'])
            ->map(static fn (stdClass $record): array => [
                'code' => $record->code,
                'title' => $record->title,
                'status' => $record->status,
                'recorded_on' => $record->recorded_on,
                'details' => json_decode($record->details, associative: true, flags: JSON_THROW_ON_ERROR),
            ]);

        $groups = [];
        if ($mode === 'downtime') {
            $records = $records->filter(static fn (array $record): bool => is_int($record['details']['Minutes interrupted']));
            $groups = $records->groupBy(fn (array $record): string => $record['details']['Service'] ?? $record['title'])
                ->map(static fn (Collection $incidents, string $service): array => [
                    'service' => $service,
                    'minutes' => $incidents->sum('details.Minutes interrupted'),
                ])->sortBy([['minutes', 'desc'], ['service', 'asc']])->values()->all();
        }

        if ($mode === 'approved') {
            $records = $records->unique('details.Drawing');
        }

        return Response::structured([
            'department' => $department,
            'mode' => $mode,
            'from' => $from,
            'to' => $to,
            'total' => $records->count(),
            'groups' => $groups,
            'records' => $records->take(20)->values()->all(),
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'department' => $schema->string()->enum(array_keys(self::MODES))->required(),
            'mode' => $schema->string()->description('HR: lookup or expiry. IT: lookup, open or downtime. Documents: lookup or approved.')->required(),
            'reference' => $schema->string()->description('Optional TRN-, EMP-, INC-, DOC-, DRW- or JOB- identifier.'),
            'qualification' => $schema->string()->enum(array_keys(self::QUALIFICATIONS))->description('Optional HR training type.'),
            'days' => $schema->integer()->description('For HR expiry, the number of days to check from the demo reporting date. Defaults to 30.'),
            'period' => $schema->string()->enum(['last_quarter'])->description('Optional IT incident reporting period.'),
        ];
    }
}
