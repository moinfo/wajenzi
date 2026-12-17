<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Support\Collection;
use RingleSoft\LaravelProcessApproval\Models\ProcessApprovalFlowStep;

/**
 * Requests raised by site supervisors and engineers go to their Team Leader
 * before the normal approval steps. For anyone else the Team Leader step is
 * left out of the request's approval steps.
 */
class TeamLeaderApproval
{
    public const ROLE = 'Team Leader';
    public const REQUESTER_ROLES = ['Site Supervisor', 'Civil Engineer', 'Service Engineer'];

    public static function steps(string $approvableType, ?int $requesterId): Collection
    {
        $steps = ProcessApprovalFlowStep::query()
            ->join('process_approval_flows', 'process_approval_flows.id', 'process_approval_flow_steps.process_approval_flow_id')
            ->where('process_approval_flows.approvable_type', $approvableType)
            ->select('process_approval_flow_steps.*')
            ->orderBy('order', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        if (self::needsTeamLeader($requesterId)) {
            return $steps;
        }

        return $steps->reject(fn ($step) => $step->role?->name === self::ROLE)->values();
    }

    public static function needsTeamLeader(?int $requesterId): bool
    {
        $roles = User::find($requesterId)?->roles->pluck('name');
        if (!$roles) {
            return false;
        }

        // A Team Leader's own requests have nobody above them in this step
        return $roles->intersect(self::REQUESTER_ROLES)->isNotEmpty() && !$roles->contains(self::ROLE);
    }
}
