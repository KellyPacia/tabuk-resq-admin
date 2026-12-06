<?php

namespace App\Jobs;

use App\Models\Incident;
use App\Support\Push\IncidentNotifier;
use App\Support\Push\PushDispatcher;
use App\Support\Push\PushMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Re-rings the new-incident alarm every 30 seconds until a responder accepts,
 * the incident is cancelled, or the repeat limit is reached.
 */
class RepeatIncidentAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $incidentId, public int $repeat = 1) {}

    public function handle(PushMessenger $messenger): void
    {
        $incident = Incident::query()->find($this->incidentId);

        // Assigned or no longer waiting: somebody took it, closed it, or it
        // never existed. Either way the alarm must stop.
        if (! $incident || $incident->assigned_user_id !== null) {
            return;
        }

        if (! in_array($incident->status, ['new', 'verified'], true)) {
            return;
        }

        $waiting = max(
            0,
            (int) Carbon::parse($incident->reported_at)
                ->diffInSeconds(now(), false),
        );
        $escalated = $waiting >= IncidentNotifier::ESCALATION_AFTER_SECONDS;

        IncidentNotifier::repeatAlert($incident, $this->repeat, $escalated);

        if ($this->repeat >= IncidentNotifier::REPEAT_LIMIT) {
            return;
        }

        // Without a real queue the next repeat cannot be delayed, so the chain
        // stops here instead of looping inside the current request.
        if (PushDispatcher::shouldRunInline()) {
            return;
        }

        $delay = $escalated
            ? IncidentNotifier::ESCALATION_INTERVAL_SECONDS
            : IncidentNotifier::REPEAT_INTERVAL_SECONDS;

        dispatch(new self($this->incidentId, $this->repeat + 1))
            ->delay(now()->addSeconds($delay));
    }
}
