<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class CoachingLinks
{
    public function invite(User $coach, ?string $code, ?string $email): void
    {
        $target = $code === null ? null : User::query()->where('coaching_code', Str::upper($code))->first();
        if ($code !== null && (! $target || $target->id === $coach->id)) {
            throw ValidationException::withMessages(['code' => 'Comprueba el ID de JustFit del deportista.']);
        }
        $address = $email === null ? null : Str::lower($email);
        if ($address !== null && $address === Str::lower($coach->email)) {
            throw ValidationException::withMessages(['email' => 'Usa el correo del deportista.']);
        }

        DB::transaction(function () use ($coach, $target, $address) {
            DB::table('users')->where('id', $coach->id)->lockForUpdate()->first();
            $alreadyInvited = DB::table('coaching_links')->where('coach_id', $coach->id)
                ->where(fn ($query) => $query->where('status', 'active')
                    ->orWhere(fn ($pending) => $pending->where('status', 'pending')->where('expires_at', '>', now())))
                ->where(function ($query) use ($target, $address) {
                    if ($target) {
                        $query->where('athlete_id', $target->id)->orWhere('invite_email', Str::lower($target->email));
                    } else {
                        $query->where('invite_email', $address)
                            ->orWhereIn('athlete_id', DB::table('users')->select('id')->whereRaw('LOWER(email) = ?', [$address]));
                    }
                })->exists();
            if (! $alreadyInvited) {
                DB::table('coaching_links')->insert([
                    'coach_id' => $coach->id, 'athlete_id' => $target?->id, 'invite_email' => $address, 'expires_at' => now()->addDays(7),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    /** @param array<string, bool> $permissions */
    public function consent(User $athlete, int $id, string $action, array $permissions): void
    {
        DB::transaction(function () use ($athlete, $id, $action, $permissions) {
            $link = DB::table('coaching_links')->where('id', $id)->lockForUpdate()->first();
            abort_if(! $link || $link->coach_id === $athlete->id, 404);
            if ($link->status === 'pending') {
                abort_unless($link->athlete_id === $athlete->id || ($link->athlete_id === null
                    && $athlete->hasVerifiedEmail() && $link->invite_email === Str::lower($athlete->email)), 404);
                abort_if($link->expires_at <= now()->toDateTimeString() || ! in_array($action, ['accept', 'decline'], true), 409);
                if ($action === 'accept') {
                    DB::table('users')->where('id', $athlete->id)->lockForUpdate()->first();
                    $active = DB::table('coaching_links')->where('coach_id', $link->coach_id)
                        ->where('athlete_id', $athlete->id)->where('status', 'active')->exists();
                    abort_if($active, 409);
                }
                $changes = $action === 'accept'
                    ? $permissions + ['athlete_id' => $athlete->id, 'status' => 'active', 'accepted_at' => now()]
                    : ['status' => 'declined', 'ended_at' => now()];
            } else {
                abort_unless($link->status === 'active' && $link->athlete_id === $athlete->id && $action === 'permissions', 404);
                $changes = $permissions;
                if (! $permissions['propose_plans'] || ! $permissions['view_calendar']) {
                    $this->cancelProposals($id, $permissions['propose_plans'] ? 'move' : null);
                }
            }
            DB::table('coaching_links')->where('id', $id)->update($changes + ['updated_at' => now()]);
        });
    }

    public function revoke(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id) {
            $link = DB::table('coaching_links')->where('id', $id)->lockForUpdate()->first();
            abort_if(! $link || ! ($link->coach_id === $user->id || $link->athlete_id === $user->id), 404);
            abort_unless(in_array($link->status, ['pending', 'active'], true), 409);
            DB::table('coaching_links')->where('id', $id)->update(['status' => 'revoked', 'ended_at' => now(), 'updated_at' => now()]);
            $this->cancelProposals($id);
        });
    }

    public function forCoach(int $coach, int $id, bool $lock = false): stdClass
    {
        $link = DB::table('coaching_links')->where('id', $id)->where('coach_id', $coach)
            ->where('status', 'active')->whereNotNull('athlete_id')->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_if(! $link, 404);

        return $link;
    }

    private function cancelProposals(int $id, ?string $kind = null): void
    {
        DB::table('coaching_proposals')->where('coaching_link_id', $id)->where('status', 'pending')
            ->when($kind, fn ($query) => $query->where('kind', $kind))
            ->update(['status' => 'cancelled', 'decided_at' => now(), 'updated_at' => now()]);
    }
}
