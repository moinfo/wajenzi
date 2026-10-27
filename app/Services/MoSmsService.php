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

    public function request(string $method, string $path, array $body = [], int $timeout = 15): array
    {
        if (!$this->configured()) {
            return ['ok' => false, 'status' => 0, 'data' => ['message' => 'MoSMS token is not configured.']];
        }

        try {
            $res = Http::withToken(config('services.mosms.token'))
                ->acceptJson()
                ->timeout($timeout)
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
            $res = $this->request('GET', '/balance', [], 5);

            return $res['ok'] ? (int) ($res['data']['sms_balance'] ?? 0) : null;
        });
    }

    /** Total contacts in the MoSMS tenant (cached 5 minutes), null when unavailable. */
    public function contactsCount(): ?int
    {
        return Cache::remember('mosms_contacts_count', 300, function () {
            $res = $this->request('GET', '/contacts', ['per_page' => 1], 5);

            return $res['ok'] ? (int) ($res['data']['meta']['total'] ?? 0) : null;
        });
    }

    /** One page of MoSMS contacts (20 per page), optionally filtered by name/phone. */
    public function contacts(int $page = 1, ?string $search = null): array
    {
        $query = array_filter(['page' => $page, 'search' => $search], fn ($v) => $v !== null && $v !== '');
        $res = $this->request('GET', '/contacts', $query);

        return [
            'ok' => $res['ok'],
            'data' => $res['data']['data'] ?? [],
            'meta' => $res['data']['meta'] ?? ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 0],
        ];
    }

    /** SMS segments (credits) a text consumes: GSM-7 160/153 chars, Unicode 70/67. */
    public static function countSegments(string $text): int
    {
        $length = mb_strlen($text);
        if ($length === 0) {
            return 1;
        }

        $gsm = "@£\$¥èéùìòÇ\nØøÅåΔ_ΦΓΛΩΠΨΣΘΞ ÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZ"
            . "ÄÖÑܧ¿abcdefghijklmnopqrstuvwxyzäöñüà\r^{}\\[~]|€";
        $unicode = false;
        foreach (mb_str_split($text) as $char) {
            if (mb_strpos($gsm, $char) === false) {
                $unicode = true;
                break;
            }
        }

        if ($unicode) {
            return $length <= 70 ? 1 : (int) ceil($length / 67);
        }

        return $length <= 160 ? 1 : (int) ceil($length / 153);
    }

    /** Every MoSMS group with its contact count (id, name, contacts_count). */
    public function groupList(): array
    {
        $out = [];
        $page = 1;
        do {
            $res = $this->request('GET', '/groups', ['page' => $page]);
            foreach ($res['data']['data'] ?? [] as $g) {
                $out[] = ['id' => $g['id'], 'name' => $g['name'], 'contacts_count' => $g['contacts_count'] ?? 0];
            }
            $last = $res['data']['meta']['last_page'] ?? 1;
            $page++;
        } while ($res['ok'] && $page <= $last);

        return $out;
    }

    /** Tanzanian numbers start with 255; anything else is treated as international and is not messaged. */
    public static function isTanzanian(string $phone): bool
    {
        return str_starts_with($phone, '255');
    }

    /**
     * Every contact row (with groups) under a list endpoint. Page 1 tells us how many
     * pages exist; the rest are fetched concurrently.
     */
    private function fetchAllContacts(string $path): array
    {
        $first = $this->request('GET', $path, ['page' => 1]);
        if (!$first['ok']) {
            throw new \RuntimeException('Could not load contacts from MoSMS.');
        }

        $rows = $first['data']['data'] ?? [];
        $last = (int) ($first['data']['meta']['last_page'] ?? 1);
        $base = rtrim(config('services.mosms.base_url'), '/') . $path;
        $token = config('services.mosms.token');

        if ($last >= 2) {
            foreach (array_chunk(range(2, $last), 20) as $pages) {
                $responses = Http::pool(fn ($pool) => array_map(
                    fn ($page) => $pool->as((string) $page)->withToken($token)->acceptJson()->timeout(20)->get($base, ['page' => $page]),
                    $pages
                ));
                foreach ($responses as $res) {
                    if ($res instanceof \Throwable || !$res->successful()) {
                        throw new \RuntimeException('Could not load all contacts from MoSMS.');
                    }
                    array_push($rows, ...($res->json('data') ?? []));
                }
            }
        }

        return $rows;
    }

    /**
     * Unique Tanzanian recipients [phone => name] for all contacts, or for one group.
     * International numbers are excluded because they will not be delivered.
     */
    public function recipients(?int $groupId = null): array
    {
        $out = [];
        foreach ($this->fetchAllContacts($groupId ? "/groups/{$groupId}/contacts" : '/contacts') as $c) {
            if (!empty($c['phone']) && self::isTanzanian($c['phone'])) {
                $out[$c['phone']] = $c['name'] ?? null;
            }
        }

        return $out;
    }

    /** Every contact (with groups), cached 5 minutes, newest first. Throws when MoSMS is unreachable. */
    public function contactRows(): array
    {
        return Cache::remember('mosms_contact_rows', 300, function () {
            $rows = $this->fetchAllContacts('/contacts');
            usort($rows, fn ($a, $b) => ($b['id'] ?? 0) <=> ($a['id'] ?? 0));

            return $rows;
        });
    }

    /**
     * Totals split into Tanzanian / international, overall and per group (cached 5 minutes).
     * @return array{total:int,tanzanian:int,international:int,groups:array<int,array{name:string,tanzanian:int,international:int}>}|null
     */
    public function contactStats(): ?array
    {
        return Cache::remember('mosms_contact_stats', 300, function () {
            try {
                $stats = ['total' => 0, 'tanzanian' => 0, 'international' => 0, 'groups' => []];
                foreach ($this->contactRows() as $c) {
                    $tz = self::isTanzanian((string) ($c['phone'] ?? ''));
                    $key = $tz ? 'tanzanian' : 'international';
                    $stats['total']++;
                    $stats[$key]++;
                    foreach ($c['groups'] ?? [] as $g) {
                        $stats['groups'][$g['id']] ??= ['name' => $g['name'], 'tanzanian' => 0, 'international' => 0];
                        $stats['groups'][$g['id']][$key]++;
                    }
                }

                return $stats;
            } catch (\Throwable $e) {
                Log::warning('MoSMS contact stats failed: ' . $e->getMessage());

                return null;
            }
        });
    }

    public function send(string $phone, string $text): array
    {
        $res = $this->request('POST', '/sms/send', ['to' => $phone, 'text' => $text]);
        Cache::forget('mosms_balance');

        return $res;
    }

    /**
     * Bulk send in small batches. MoSMS forwards each request to the gateway as ONE call, and a
     * single request of several thousand messages exceeds the gateway timeout (it then records
     * every message as failed even though the gateway may have accepted them), so we keep each
     * request small.
     *
     * @param array<int,array{to:string,text:string}> $messages
     * @return array{ok:bool,status:int,data:array,sent:array<int,string>,failed:array<int,string>}
     */
    public function sendBulk(array $messages, int $batchSize = 100): array
    {
        $sent = [];
        $failed = [];
        $error = null;
        $status = 200;

        foreach (array_chunk(array_values($messages), $batchSize) as $batch) {
            $res = $this->request('POST', '/sms/send-bulk', ['messages' => $batch]);
            $phones = array_column($batch, 'to');
            if ($res['ok']) {
                array_push($sent, ...$phones);
                continue;
            }

            array_push($failed, ...$phones);
            $error ??= $res['data']['message'] ?? 'gateway error';
            $status = $res['status'];
            // Stop early on conditions that will not fix themselves for the next batch
            // (no balance, bad credentials, MoSMS unreachable).
            if (in_array($status, [0, 401, 403, 422], true)) {
                break;
            }
        }

        Cache::forget('mosms_balance');

        return [
            'ok' => $sent !== [] && $failed === [],
            'status' => $status,
            'data' => $error ? ['message' => $error] : ['message' => 'queued'],
            'sent' => $sent,
            'failed' => $failed,
        ];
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
