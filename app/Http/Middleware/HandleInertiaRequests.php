<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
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
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'calendarSettings' => function () use ($request) {
                if (! $request->routeIs('dashboard', 'calendar', 'progress') || ! $request->user()) {
                    return null;
                }

                $preferences = $request->user()->preferences()->first();

                return [
                    'displayName' => $request->user()->sportsProfile()->value('display_name'),
                    'timezone' => $preferences?->getAttribute('timezone'),
                    'firstDay' => $preferences?->getAttribute('week_starts_on') ?? 1,
                ];
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
