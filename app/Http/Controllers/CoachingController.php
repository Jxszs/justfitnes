<?php

namespace App\Http\Controllers;

use App\Actions\CoachingLinks;
use App\Actions\CoachingProposals;
use App\Models\User;
use App\Queries\CoachingOverview;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class CoachingController extends Controller
{
    public function index(Request $request, CoachingOverview $overview): Response
    {
        $user = $this->account($request);

        return $this->page($request, 'Coaching', [
            'code' => $user->coaching_code,
            'invitations' => $overview->invitations($user->id, $user->hasVerifiedEmail() ? Str::lower($user->email) : null),
            'sent' => $overview->sent($user->id), 'coaches' => $overview->coaches($user->id),
            'proposals' => $overview->inbox($user->id),
        ]);
    }

    public function athlete(Request $request, int $link, CoachingLinks $links, CoachingOverview $overview): Response
    {
        $user = $this->account($request);
        $relationship = $links->forCoach($user->id, $link);
        $athlete = User::query()->whereKey($relationship->athlete_id)->firstOrFail();
        $data = $request->validate(['date' => 'sometimes|required|date_format:Y-m-d', 'history_page' => 'sometimes|required|integer|min:1|max:10000']);
        $today = CarbonImmutable::today($athlete->preferences->timezone ?? 'UTC')->toDateString();
        $date = CarbonImmutable::parse($data['date'] ?? $today, 'UTC');
        $offset = ($date->dayOfWeekIso - ($athlete->preferences->week_starts_on ?? 1) + 7) % 7;
        $start = $date->subDays($offset);

        return $this->page($request, 'CoachingAthlete', [
            'linkId' => $relationship->id, 'name' => $athlete->name,
            'permissions' => ['calendar' => (bool) $relationship->view_calendar, 'history' => (bool) $relationship->view_history, 'propose' => (bool) $relationship->propose_plans],
            'date' => $date->toDateString(), 'start' => $start->toDateString(), 'end' => $start->addDays(6)->toDateString(),
            'agenda' => $relationship->view_calendar ? $overview->agenda($athlete->id, $start, $today) : [],
            'history' => $relationship->view_history ? $overview->history($athlete->id, (int) ($data['history_page'] ?? 1)) : null,
            'routines' => $relationship->propose_plans ? DB::table('routine_versions as v')->join('routines as r', 'r.id', '=', 'v.routine_id')
                ->where('v.user_id', $user->id)->where('r.user_id', $user->id)->where('v.status', 'published')->whereIn('r.status', ['draft', 'active'])
                ->whereNull('r.deleted_at')->whereNull('v.deleted_at')->orderBy('r.name')->get(['v.id', 'r.name']) : [],
            'sent' => $relationship->propose_plans ? DB::table('coaching_proposals')->where('coaching_link_id', $relationship->id)
                ->when(! $relationship->view_calendar, fn ($query) => $query->where('kind', 'routine'))
                ->orderByDesc('id')->limit(25)->get(['id', 'title', 'kind', 'status']) : [],
        ]);
    }

    public function invite(Request $request, CoachingLinks $links): RedirectResponse
    {
        $user = $this->account($request);
        $data = $request->validate([
            'code' => ['nullable', 'required_without:email', 'prohibits:email', 'ulid'],
            'email' => ['nullable', 'required_without:code', 'prohibits:code', 'email:rfc', 'max:254'],
        ]);
        $links->invite($user, $data['code'] ?? null, $data['email'] ?? null);

        return back();
    }

    public function consent(Request $request, int $link, CoachingLinks $links): RedirectResponse
    {
        $user = $this->account($request);
        $data = $request->validate([
            'action' => 'required|in:accept,decline,permissions',
            'view_calendar' => 'required_unless:action,decline|boolean',
            'view_history' => 'required_unless:action,decline|boolean',
            'propose_plans' => 'required_unless:action,decline|boolean',
        ]);
        $permissions = [
            'view_calendar' => $request->boolean('view_calendar'),
            'view_history' => $request->boolean('view_history'),
            'propose_plans' => $request->boolean('propose_plans'),
        ];
        if ($data['action'] !== 'decline' && ! in_array(true, $permissions, true)) {
            throw ValidationException::withMessages(['permissions' => 'Concede al menos un permiso o rechaza o revoca el vínculo.']);
        }
        $links->consent($user, $link, $data['action'], $permissions);

        return back();
    }

    public function revoke(Request $request, int $link, CoachingLinks $links): RedirectResponse
    {
        $links->revoke($this->account($request), $link);

        return to_route('coaching.index');
    }

    public function propose(Request $request, int $link, CoachingProposals $proposals): RedirectResponse
    {
        $coach = $this->account($request);
        $data = $request->validate([
            'kind' => 'required|in:routine,move', 'note' => 'nullable|string|max:500',
            'version' => 'required_if:kind,routine|integer|min:1',
            'source' => 'required_if:kind,move|integer|min:1', 'date' => 'required_if:kind,move|date_format:Y-m-d',
        ]);
        $proposals->propose($coach, $link, $data);

        return back();
    }

    public function decide(Request $request, int $link, int $proposal, CoachingProposals $proposals): RedirectResponse
    {
        $athlete = $this->account($request);
        $data = $request->validate(['action' => 'required|in:accept,decline']);
        $proposals->decide($athlete, $link, $proposal, $data['action'] === 'accept');

        return back();
    }

    private function account(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** @param array<string, mixed> $props */
    private function page(Request $request, string $name, array $props): Response
    {
        Inertia::encryptHistory();
        $response = Inertia::render($name, $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
