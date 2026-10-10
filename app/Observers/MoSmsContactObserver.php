<?php

namespace App\Observers;

use App\Services\MoSmsContactSync;
use App\Services\MoSmsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Pushes a new/updated client, lead, staff member or supplier to MoSMS as a contact.
 * Runs after the HTTP response so a MoSMS outage never slows or breaks a save.
 */
class MoSmsContactObserver
{
    private const WATCHED_FIELDS = ['phone', 'phone_number', 'mobile_number', 'name', 'first_name', 'last_name', 'email', 'dob'];

    public function created(Model $model): void
    {
        $this->push($model);
    }

    public function updated(Model $model): void
    {
        if ($model->wasChanged(self::WATCHED_FIELDS)) {
            $this->push($model);
        }
    }

    private function push(Model $model): void
    {
        if (!config('services.mosms.token') || !config('services.mosms.sync_enabled')) {
            return;
        }

        $payload = MoSmsContactSync::payload($model);
        if (!$payload) {
            return;
        }

        dispatch(function () use ($payload) {
            try {
                $mosms = app(MoSmsService::class);
                $r = $mosms->createContact($payload['name'], $payload['phone'], $payload['email'], $payload['birth_date']);
                if ($r['status'] === 'failed') {
                    Log::warning('MoSMS contact sync failed', ['phone' => $payload['phone'], 'error' => $r['message'] ?? null]);
                    return;
                }
                if ($r['id'] && ($gid = $mosms->ensureGroup($payload['group']))) {
                    $mosms->addToGroup($gid, [$r['id']]);
                }
            } catch (\Throwable $e) {
                Log::warning('MoSMS contact sync error: ' . $e->getMessage());
            }
        })->afterResponse();
    }
}
