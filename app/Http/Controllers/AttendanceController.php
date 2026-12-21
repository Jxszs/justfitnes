<?php

namespace App\Http\Controllers;

use App\Actions\Attendance;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function store(Request $request, int $slot, Attendance $attendance): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user, 403);
        $data = $request->validate([
            'action' => 'required|in:present,absent,book,cancel,link', 'date' => 'required|date_format:Y-m-d',
            'zone' => 'required|timezone', 'completion' => 'nullable|in:completed,partial',
            'destination' => 'nullable|required_if:action,book|date_format:Y-m-d',
            'record' => 'nullable|required_if:action,link|integer|min:1',
        ]);
        $zone = $user->preferences->timezone ?? $data['zone'];
        $attendance->change($user->id, $slot, CarbonImmutable::today($zone)->toDateString(), $data);

        return to_route('calendar', ['date' => $data['date'], 'zone' => $zone]);
    }
}
