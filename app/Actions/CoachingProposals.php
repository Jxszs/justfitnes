<?php

namespace App\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CoachingProposals
{
    public function __construct(
        private CoachingLinks $links,
        private CoachingRoutine $routines,
        private RescheduleSession $agenda,
    ) {}

    /** @param array<string, mixed> $data */
    public function propose(User $coach, int $id, array $data): void
    {
        DB::transaction(function () use ($coach, $id, $data) {
            $link = $this->links->forCoach($coach->id, $id, lock: true);
            abort_unless($link->propose_plans, 403);
            $athlete = User::query()->whereKey($link->athlete_id)->firstOrFail();
            $kind = $data['kind'];
            if ($kind === 'routine') {
                $payload = $this->routines->snapshot($coach->id, (int) $data['version']);
                $title = $payload['routine']['name'];
            } else {
                abort_unless($link->view_calendar, 403);
                $today = CarbonImmutable::today($athlete->preferences->timezone ?? 'UTC')->toDateString();
                $slot = DB::table('scheduled_sessions as s')->join('weekly_plans as w', 'w.id', '=', 's.weekly_plan_id')
                    ->where('s.id', $data['source'])->where('s.user_id', $athlete->id)->where('w.user_id', $athlete->id)
                    ->whereNull('s.deleted_at')->whereNull('w.deleted_at')->whereNull('s.completed_at')
                    ->whereIn('s.planning_status', ['planned', 'rescheduled'])->where('s.is_recovery_slot', false)
                    ->first(['s.id', 's.scheduled_date', 's.snapshot', 'w.id as week', 'w.revision', 'w.week_start_date', 'w.week_end_date', 'w.is_locked']);
                abort_if(! $slot, 404);
                $date = $data['date'];
                if ($slot->is_locked || $slot->scheduled_date < $today || $date < $today || $date === $slot->scheduled_date
                    || $date < $slot->week_start_date || $date > $slot->week_end_date) {
                    throw ValidationException::withMessages(['date' => 'Elige un día libre vigente de la misma semana.']);
                }
                $this->ensureFree($athlete->id, $slot->week, $date);
                $title = json_decode($slot->snapshot, true, 512, JSON_THROW_ON_ERROR)['name'];
                $payload = ['action' => 'move', 'source' => $slot->id, 'week' => $slot->week, 'revision' => $slot->revision, 'from' => $slot->scheduled_date, 'date' => $date];
            }
            DB::table('coaching_proposals')->insert([
                'coaching_link_id' => $link->id, 'kind' => $kind, 'title' => $title, 'note' => $data['note'] ?? null,
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function decide(User $athlete, int $linkId, int $proposal, bool $accept): void
    {
        DB::transaction(function () use ($athlete, $linkId, $proposal, $accept) {
            $link = DB::table('coaching_links')->where('id', $linkId)->where('athlete_id', $athlete->id)
                ->where('status', 'active')->lockForUpdate()->first();
            abort_if(! $link, 404);
            $item = DB::table('coaching_proposals')->where('coaching_link_id', $linkId)->where('id', $proposal)->lockForUpdate()->first();
            abort_if(! $item, 404);
            abort_if($item->status !== 'pending', 409);
            abort_unless($link->propose_plans && ($item->kind !== 'move' || $link->view_calendar), 403);
            if ($accept) {
                DB::table('users')->where('id', $athlete->id)->lockForUpdate()->first();
                $today = CarbonImmutable::today($athlete->preferences->timezone ?? 'UTC')->toDateString();
                $payload = json_decode($item->payload, true, 512, JSON_THROW_ON_ERROR);
                if ($item->kind === 'routine') {
                    $this->routines->accept($athlete->id, $payload, $today);
                } else {
                    $this->ensureFree($athlete->id, $payload['week'], $payload['date']);
                    $this->agenda->handle($athlete->id, $today, $payload);
                }
            }
            DB::table('coaching_proposals')->where('id', $proposal)->update([
                'status' => $accept ? 'accepted' : 'declined', 'decided_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    private function ensureFree(int $athlete, int $week, string $date): void
    {
        if (DB::table('scheduled_sessions')->where('user_id', $athlete)->where('weekly_plan_id', $week)
            ->where('scheduled_date', $date)->whereNull('deleted_at')->exists()) {
            throw ValidationException::withMessages(['date' => 'Ese día ya tiene una sesión. Pide una propuesta con otro destino.']);
        }
    }
}
