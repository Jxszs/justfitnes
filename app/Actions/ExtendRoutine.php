<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExtendRoutine
{
    public function __construct(private PublishRoutine $publish) {}

    public function handle(User $user, int $id, string $end, int $base): void
    {
        DB::transaction(function () use ($user, $id, $end, $base) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $query = DB::table('routines')->where('user_id', $user->id)->where('id', $id)->whereNull('deleted_at');
            $plan = $query->first();
            abort_if(! $plan, 404);
            $today = now($user->preferences->timezone ?? 'UTC')->toDateString();
            if (! in_array($plan->status, ['active', 'ended'], true) || ! $plan->ends_on || $end <= $plan->ends_on || $end < $today) {
                throw ValidationException::withMessages(['ends_on' => 'La nueva fecha debe ser posterior al fin anterior y vigente desde hoy.']);
            }
            $version = DB::table('routine_versions')->where('routine_id', $id)->where('status', 'published')->first();
            abort_if(! $version, 409);
            if ($version->version_number !== $base) {
                throw ValidationException::withMessages(['ends_on' => 'Esta rutina cambió. Recárgala antes de prolongar.']);
            }
            $snapshot = json_decode($version->snapshot, true, 512, JSON_THROW_ON_ERROR);
            $snapshot['ends_on'] = $end;
            $snapshot['auto_activate'] = false;
            if ($plan->status === 'ended') {
                $query->update(['status' => 'draft', 'is_main' => false, 'activated_at' => null]);
            }
            $this->publish->handle($user->id, $id, $snapshot + ['base' => $base], $today);
        });
    }
}
