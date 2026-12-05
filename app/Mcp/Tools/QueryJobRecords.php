<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Carbon\CarbonImmutable;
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
#[Description('Retrieve read-only production, maintenance, quality or finance evidence for one manufacturing job. Each department applies its own access rules.')]
class QueryJobRecords extends Tool
{
    private const DEPARTMENTS = ['production', 'maintenance', 'quality', 'finance'];

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return Response::error('Sign in to read factory records.');
        }

        $input = $request->validate([
            'department' => ['required', 'in:'.implode(',', self::DEPARTMENTS)],
            'job' => ['required', 'string', 'regex:/^JOB-[0-9]{3,8}$/D'],
        ]);

        $department = $input['department'];
        $registry = DB::table('factory_agents')->where('slug', $department)->first(['manager_only']);
        if ($registry === null || Gate::forUser($user)->denies('view-factory-agent', (bool) $registry->manager_only)) {
            return Response::error('Department access is required.');
        }

        $records = DB::table('factory_records')
            ->where('agent_slug', $department)
            ->where($department === 'production' ? 'code' : 'job_code', $input['job'])
            ->orderByDesc('recorded_on')
            ->orderBy('code')
            ->get(['code', 'title', 'status', 'recorded_on', 'details'])
            ->map(static function (stdClass $record) use ($department): array {
                $details = json_decode($record->details, associative: true, flags: JSON_THROW_ON_ERROR);
                if ($department === 'production' && isset($details['Due date'])) {
                    $details['Days past due'] = max(0, (int) CarbonImmutable::parse($details['Due date'])->diffInDays($record->recorded_on));
                }

                return [
                    'code' => $record->code,
                    'title' => $record->title,
                    'status' => $record->status,
                    'recorded_on' => $record->recorded_on,
                    'details' => $details,
                ];
            })->all();

        return Response::structured(['department' => $department, 'job' => $input['job'], 'records' => $records]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'department' => $schema->string()->enum(self::DEPARTMENTS)->required(),
            'job' => $schema->string()->description('Manufacturing job identifier, such as JOB-1042.')->required(),
        ];
    }
}
