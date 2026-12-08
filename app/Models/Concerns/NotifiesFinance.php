<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Notifications\ApprovalNotification;
use Illuminate\Support\Facades\Log;

/** In-app notices about procurement steps that are not approval steps. */
trait NotifiesFinance
{
    protected function notifyFinance(string $title, string $body, string $link, int $documentId): void
    {
        $this->notifyRole('Accountant', $title, $body, $link, $documentId);
    }

    protected function notifyRole(string $role, string $title, string $body, string $link, int $documentId): void
    {
        foreach (User::whereHas('roles', fn ($q) => $q->where('name', $role))->get() as $user) {
            try {
                $user->notify(new ApprovalNotification([
                    'staff_id' => $user->id,
                    'title' => $title,
                    'body' => $body,
                    'link' => $link,
                    'document_id' => (string) $documentId,
                    'document_type_id' => '0',
                ]));
            } catch (\Throwable $e) {
                // A mail failure must not undo the action that triggered the notice
                Log::warning("{$role} notification failed for user {$user->id}: " . $e->getMessage());
            }
        }
    }
}
