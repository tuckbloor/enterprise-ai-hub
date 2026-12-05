<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class FactoryPermissionsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('FactoryPermissions', [
            'users' => User::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'email', 'factory_role']),
            'departments' => DB::table('factory_agents')->orderBy('name')->get(['slug', 'name', 'manager_only'])
                ->map(static fn (stdClass $agent): array => [
                    'slug' => $agent->slug,
                    'name' => $agent->name,
                    'manager_only' => (bool) $agent->manager_only,
                ]),
        ]);
    }

    public function updateUser(Request $request, User $user): JsonResponse
    {
        $role = $request->validate(['role' => ['required', 'in:operator,manager']])['role'];
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        DB::transaction(function () use ($actor, $user, $role): void {
            $accounts = User::query()
                ->where(fn ($query) => $query->whereKey([$actor->id, $user->id])->orWhere('factory_role', 'manager'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $currentActor = $accounts->get($actor->id);
            abort_if($currentActor === null, 403);
            Gate::forUser($currentActor)->authorize('manage-factory-permissions');

            $target = $accounts->get($user->id);
            abort_if($target === null, 404);

            if ($role === 'operator' && $target->factory_role === 'manager' && $accounts->where('factory_role', 'manager')->count() === 1) {
                throw ValidationException::withMessages(['role' => 'Keep at least one Manager. Promote another user before changing this role.']);
            }

            $target->factory_role = $role;
            $target->save();
        }, attempts: 3);

        return response()->json(['message' => 'Account role updated.']);
    }

    public function updateDepartment(Request $request, string $department): JsonResponse
    {
        $access = $request->validate(['manager_only' => ['required', 'boolean']])['manager_only'];
        $agent = DB::table('factory_agents')->where('slug', $department);
        abort_unless($agent->exists(), 404);

        $agent->update(['manager_only' => (bool) $access]);

        return response()->json(['message' => 'Department access updated.']);
    }
}
