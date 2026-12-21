<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class RoutineLifecycle
{
    private function owned(int $owner): Builder
    {
        return DB::table('routines')->where('user_id', $owner)->whereNull('deleted_at');
    }

    public function transition(User $user, int $id, string $action): void
    {
        DB::transaction(function () use ($user, $id, $action) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $target = $this->owned($user->id)->where('id', $id);
            $plan = $target->first();
            abort_if(! $plan, 404);
            if ($action === 'activate') {
                $today = now($user->preferences->timezone ?? 'UTC')->toDateString();
                if (! $this->canActivate($plan, $today)) {
                    throw ValidationException::withMessages(['action' => 'Revisa las fechas y completa todas las sesiones con ejercicios y variantes disponibles antes de activar.']);
                }
                $this->activate($user->id, $id, $today);

                return;
            }
            if ($action === 'archive') {
                $changes = ['status' => 'archived', 'is_main' => false, 'archived_at' => now()];
            } else {
                abort_unless($plan->status === 'archived', 409);
                $changes = ['status' => 'draft', 'archived_at' => null, 'activated_at' => null];
            }
            $target->update($changes + ['auto_activate' => false, 'updated_at' => now()]);
        });
    }

    public function synchronize(): void
    {
        DB::table('users')->whereExists(fn ($query) => $query->selectRaw('1')->from('routines')
            ->whereColumn('routines.user_id', 'users.id')->whereNull('routines.deleted_at')
            ->where(fn ($query) => $query->where(fn ($current) => $current->where('status', 'active')->whereNotNull('ends_on'))
                ->orWhere(fn ($draft) => $draft->where('status', 'draft')->where('auto_activate', true))))
            ->select('id')->chunkById(200, function ($users) {
                foreach ($users as $user) {
                    DB::transaction(function () use ($user) {
                        if (! DB::table('users')->where('id', $user->id)->lockForUpdate()->first()) {
                            return;
                        }
                        $zone = DB::table('user_preferences')->where('user_id', $user->id)->value('timezone') ?? 'UTC';
                        $today = now($zone)->toDateString();
                        $this->owned($user->id)->where('status', 'active')->where('ends_on', '<', $today)
                            ->update(['status' => 'ended', 'is_main' => false, 'updated_at' => now()]);
                        $due = $this->owned($user->id)->where('status', 'draft')->where('auto_activate', true)
                            ->where('starts_on', '<=', $today)->orderByDesc('starts_on')->orderByDesc('id')->get();
                        foreach ($due as $plan) {
                            if ($this->canActivate($plan, $today)) {
                                $this->activate($user->id, $plan->id, $today);
                                break;
                            }
                        }
                    });
                }
            });
    }

    private function activate(int $owner, int $id, string $today): void
    {
        $this->owned($owner)->where('is_main', true)->update(['is_main' => false, 'status' => 'ended', 'updated_at' => now()]);
        $this->owned($owner)->where('id', $id)->update([
            'status' => 'active', 'is_main' => true, 'auto_activate' => false, 'activated_at' => now(), 'updated_at' => now(),
        ]);
        // Once a new main routine is chosen, older queued starts must not replace it on the next run.
        $this->owned($owner)->where('status', 'draft')->where('auto_activate', true)->where('starts_on', '<=', $today)
            ->update(['auto_activate' => false, 'updated_at' => now()]);
    }

    private function canActivate(stdClass $plan, string $today): bool
    {
        if ($plan->status !== 'draft' || ($plan->starts_on && $plan->starts_on > $today) || ($plan->ends_on && $plan->ends_on < $today)) {
            return false;
        }
        $version = DB::table('routine_versions')->where('routine_id', $plan->id)->where('status', 'published')->whereNull('deleted_at')->value('id');
        if (! $version) {
            return false;
        }
        $templates = DB::table('session_templates')->where('routine_version_id', $version)->where('is_archived', false)->whereNull('deleted_at');
        if (! $templates->exists() || (clone $templates)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('template_exercises')
            ->whereColumn('session_template_id', 'session_templates.id')->whereNull('deleted_at'))->exists()) {
            return false;
        }

        return ! DB::table('template_exercises as t')->join('session_templates as s', 's.id', '=', 't.session_template_id')
            ->join('exercises as e', 'e.id', '=', 't.exercise_id')->leftJoin('exercise_variants as v', 'v.id', '=', 't.exercise_variant_id')
            ->where('s.routine_version_id', $version)->where('s.is_archived', false)->whereNull('s.deleted_at')->whereNull('t.deleted_at')
            ->where(fn ($q) => $q->where('e.is_archived', true)->orWhereNotNull('e.deleted_at')->orWhereNotNull('v.deleted_at'))->exists();
    }
}
