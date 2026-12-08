<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Notifications\ApprovalNotification;
use Illuminate\Support\Facades\Log;

/** Tells the finance team (Accountant role) about labor payments. */
trait NotifiesFinance
{
    protected function notifyFinance(string $title, string $body, string $link, int $documentId): void
    {
        foreach (User::whereHas('roles', fn ($q) => $q->where('name', 'Accountant'))->get() as $user) {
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
                // A mail failure must not undo the signing or approval
                Log::warning("Finance notification failed for user {$user->id}: " . $e->getMessage());
            }
        }
    }
}
