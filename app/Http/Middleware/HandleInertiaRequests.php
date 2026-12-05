<?php

namespace App\Http\Middleware;

use App\Actions\ManageOllamaModels;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'canManageOllama' => Gate::allows('manage-ollama'),
                'canManagePermissions' => Gate::allows('manage-factory-permissions'),
                'canRegister' => config()->boolean('fortify.public_registration'),
            ],
            'activeOllamaModel' => fn (): ?string => $user instanceof User
                ? app(ManageOllamaModels::class)->modelFor($user)
                : null,
            'factoryNavigation' => fn (): array => $request->user() === null ? [] : DB::table('factory_agents')
                ->orderBy('name')
                ->get(['slug', 'name', 'manager_only'])
                ->filter(fn (object $agent): bool => Gate::allows('view-factory-agent', (bool) $agent->manager_only))
                ->map(fn (object $agent): array => ['slug' => $agent->slug, 'name' => $agent->name])
                ->values()
                ->all(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
