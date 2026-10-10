<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client for the MoSMS platform (https://mosms.co.tz). The tenant's Sanctum
 * token is the only credential and lives in MOSMS_TOKEN.
 */
class MoSmsService
{
    public function configured(): bool
    {
        return (bool) config('services.mosms.token');
    }

    /**
     * Normalize to 255XXXXXXXXX for Tanzanian mobiles. Numbers written with an explicit
     * international prefix (+44…, 00971…) are kept as plain digits. Returns null when invalid.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $raw = trim((string) $phone);
        $digits = preg_replace('/\D/', '', $raw);
        if ($digits === '') {
            return null;
        }

        $international = str_starts_with($raw, '+') || str_starts_with($digits, '00');
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if ($international && !str_starts_with($digits, '255')) {
            return preg_match('/^[1-9]\d{7,14}$/', $digits) ? $digits : null;
        }

        if (str_starts_with($digits, '255')) {
            // already international
        } elseif (str_starts_with($digits, '0')) {
            $digits = '255' . substr($digits, 1);
        } else {
            $digits = '255' . $digits;
        }

        return preg_match('/^255[67]\d{8}$/', $digits) ? $digits : null;
    }

    public function request(string $method, string $path, array $body = []): array
    {
        if (!$this->configured()) {
            return ['ok' => false, 'status' => 0, 'data' => ['message' => 'MoSMS token is not configured.']];
        }

        try {
            $res = Http::withToken(config('services.mosms.token'))
                ->acceptJson()
                ->timeout(15)
                ->send($method, rtrim(config('services.mosms.base_url'), '/') . $path, $method === 'GET' ? ['query' => $body] : ['json' => $body]);

            return ['ok' => $res->successful(), 'status' => $res->status(), 'data' => $res->json() ?? []];
        } catch (\Throwable $e) {
            Log::warning('MoSMS request failed: ' . $e->getMessage(), ['path' => $path]);

            return ['ok' => false, 'status' => 0, 'data' => ['message' => $e->getMessage()]];
        }
    }

    public function balance(): ?int
    {
        return Cache::remember('mosms_balance', 300, function () {
            $res = $this->request('GET', '/balance');

            return $res['ok'] ? (int) ($res['data']['sms_balance'] ?? 0) : null;
        });
    }

    public function send(string $phone, string $text): array
    {
        $res = $this->request('POST', '/sms/send', ['to' => $phone, 'text' => $text]);
        Cache::forget('mosms_balance');

        return $res;
    }

    /** @param array<int,array{to:string,text:string}> $messages */
    public function sendBulk(array $messages): array
    {
        $res = $this->request('POST', '/sms/send-bulk', ['messages' => array_values($messages)]);
        Cache::forget('mosms_balance');

        return $res;
    }

    // ── Contacts / groups ────────────────────────────────────────────────────

    /**
     * Create a contact. A duplicate phone (422) is treated as success.
     * Returns the MoSMS contact id when known, otherwise null.
     */
    public function createContact(string $name, string $phone, ?string $email = null, ?string $birthDate = null): array
    {
        $body = array_filter([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'birth_date' => $birthDate,
        ], fn ($v) => $v !== null && $v !== '');

        $res = $this->request('POST', '/contacts', $body);
        if ($res['ok']) {
            return ['status' => 'created', 'id' => $res['data']['data']['id'] ?? $res['data']['id'] ?? null];
        }
        if ($res['status'] === 422 && isset($res['data']['errors']['phone'])) {
            return ['status' => 'exists', 'id' => null];
        }

        return ['status' => 'failed', 'id' => null, 'message' => $res['data']['message'] ?? 'unknown error'];
    }

    /** phone (255…) => contact id for every contact in the tenant. */
    public function allContacts(): array
    {
        $map = [];
        $page = 1;
        do {
            $res = $this->request('GET', '/contacts', ['page' => $page]);
            if (!$res['ok']) {
                throw new \RuntimeException('Could not list MoSMS contacts: ' . ($res['data']['message'] ?? $res['status']));
            }
            foreach ($res['data']['data'] ?? [] as $c) {
                $map[$c['phone']] = $c['id'];
            }
            $last = $res['data']['meta']['last_page'] ?? 1;
            $page++;
        } while ($page <= $last);

        return $map;
    }

    /** name => group id for every group in the tenant. */
    public function groups(): array
    {
        $map = [];
        $res = $this->request('GET', '/groups');
        foreach ($res['data']['data'] ?? [] as $g) {
            $map[$g['name']] = $g['id'];
        }

        return $map;
    }

    public function ensureGroup(string $name): ?int
    {
        $existing = $this->groups();
        if (isset($existing[$name])) {
            return $existing[$name];
        }
        $res = $this->request('POST', '/groups', ['name' => $name]);

        return $res['ok'] ? ($res['data']['data']['id'] ?? $res['data']['id'] ?? null) : null;
    }

    public function addToGroup(int $groupId, array $contactIds): bool
    {
        if (!$contactIds) {
            return true;
        }

        return $this->request('POST', "/groups/{$groupId}/contacts", ['contact_ids' => array_values($contactIds)])['ok'];
    }
}
