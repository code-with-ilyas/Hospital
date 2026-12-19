<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use Illuminate\Support\Carbon;

/**
 * Generates bookable slots for a doctor on a date from their weekly
 * schedules, minus approved leave days and already-booked active slots.
 */
class SlotService
{
    /**
     * @return array<int, array{start:string,end:string,label:string,available:bool}>
     */
    public function slotsFor(Doctor $doctor, $date): array
    {
        $date = Carbon::parse($date)->startOfDay();

        if (! $doctor->is_active || $doctor->isOnApprovedLeave($date)) {
            return [];
        }

        $schedules = $doctor->schedules()
            ->where('is_active', true)
            ->where('day_of_week', $date->dayOfWeek)
            ->orderBy('start_time')
            ->get();

        if ($schedules->isEmpty()) {
            return [];
        }

        $booked = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->whereDate('date', $date->toDateString())
            ->active()
            ->pluck('slot_start')
            ->map(fn ($t) => Carbon::parse($t)->format('H:i:s'))
            ->all();

        $slots = [];
        foreach ($schedules as $schedule) {
            $cursor = Carbon::parse($date->toDateString().' '.$schedule->start_time);
            $end = Carbon::parse($date->toDateString().' '.$schedule->end_time);
            $duration = max(5, (int) $schedule->slot_duration_minutes);

            while ($cursor->copy()->addMinutes($duration)->lte($end)) {
                $slotEnd = $cursor->copy()->addMinutes($duration);
                $startKey = $cursor->format('H:i:s');
                $isPast = $date->isToday() && $cursor->lt(now());
                $slots[] = [
                    'start' => $cursor->format('H:i'),
                    'end' => $slotEnd->format('H:i'),
                    'label' => $cursor->format('g:i A'),
                    'available' => ! $isPast && ! in_array($startKey, $booked, true),
                    'booked' => in_array($startKey, $booked, true),
                ];
                $cursor = $slotEnd;
            }
        }

        return $slots;
    }

    /** First available slot on/after a date (searches up to 30 days). */
    public function firstAvailable(Doctor $doctor, $fromDate): ?array
    {
        $date = Carbon::parse($fromDate)->startOfDay();
        for ($i = 0; $i < 30; $i++) {
            foreach ($this->slotsFor($doctor, $date) as $slot) {
                if ($slot['available']) {
                    return ['date' => $date->toDateString(), ...$slot];
                }
            }
            $date->addDay();
        }

        return null;
    }

    /** Is this exact slot bookable right now? (schedule window + not booked + not leave) */
    public function isSlotAvailable(Doctor $doctor, $date, string $slotStart): bool
    {
        $start = Carbon::parse($slotStart)->format('H:i');
        foreach ($this->slotsFor($doctor, $date) as $slot) {
            if ($slot['start'] === $start) {
                return $slot['available'];
            }
        }

        return false;
    }
}
