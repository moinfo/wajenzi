<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\ProjectClient;
use App\Models\Supplier;
use App\Models\User;
use App\Services\MoSmsContactSync;
use App\Services\MoSmsService;
use Illuminate\Console\Command;

class SyncMoSmsContacts extends Command
{
    protected $signature = 'mosms:sync-contacts {--apply : Actually write to MoSMS (default is a dry run)}';

    protected $description = 'Sync clients, leads, staff and suppliers into MoSMS contacts and groups';

    public function handle(MoSmsService $mosms): int
    {
        if (!$mosms->configured()) {
            $this->error('MOSMS_TOKEN is not set.');
            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'APPLY mode: writing to MoSMS' : 'DRY RUN: nothing will be written (use --apply)');

        $existing = $mosms->allContacts();
        $this->line('MoSMS contacts today: ' . count($existing));

        // Collect every Wajenzi phone, de-duplicated; first source wins for the name.
        $wanted = [];
        $invalid = [];
        foreach ([ProjectClient::class, Lead::class, User::class, Supplier::class] as $class) {
            foreach ($class::query()->cursor() as $model) {
                if ($class === User::class && ($model->status ?? null) !== 'ACTIVE') {
                    continue;
                }
                $label = class_basename($class) . '#' . $model->getKey();
                $p = MoSmsContactSync::payload($model);
                if (!$p) {
                    $raw = $model->phone_number ?? $model->phone ?? null;
                    if ($raw) {
                        $invalid[] = [$label, $raw];
                    }
                    continue;
                }
                if (!isset($wanted[$p['phone']])) {
                    $wanted[$p['phone']] = $p + ['groups' => [], 'source' => $label];
                }
                $wanted[$p['phone']]['groups'][$p['group']] = true;
                $wanted[$p['phone']]['birth_date'] ??= $p['birth_date'];
            }
        }

        $missing = array_filter($wanted, fn ($w, $phone) => !isset($existing[$phone]), ARRAY_FILTER_USE_BOTH);
        $this->table(['Metric', 'Count'], [
            ['Unique valid Wajenzi numbers', count($wanted)],
            ['Already in MoSMS', count($wanted) - count($missing)],
            ['To create', count($missing)],
            ['Invalid / skipped', count($invalid)],
        ]);

        if ($invalid) {
            $this->warn('Invalid numbers (fix in Wajenzi):');
            $this->table(['Record', 'Phone'], $invalid);
        }

        if (!$apply) {
            return self::SUCCESS;
        }

        $ids = $existing;
        $created = $failed = 0;
        foreach ($missing as $phone => $w) {
            $r = $mosms->createContact($w['name'], $phone, $w['email'], $w['birth_date']);
            if ($r['status'] === 'failed') {
                $failed++;
                $this->error("{$w['source']} {$phone}: {$r['message']}");
                continue;
            }
            $created++;
            if ($r['id']) {
                $ids[$phone] = $r['id'];
            }
        }
        $this->info("Created {$created}, failed {$failed}");

        // Refresh ids for contacts created without an id in the response.
        if (count(array_filter(array_keys($wanted), fn ($p) => !isset($ids[$p])))) {
            $ids = $mosms->allContacts();
        }

        $byGroup = [];
        foreach ($wanted as $phone => $w) {
            if (!isset($ids[$phone])) {
                continue;
            }
            foreach (array_keys($w['groups']) as $g) {
                $byGroup[$g][] = $ids[$phone];
            }
        }
        foreach ($byGroup as $group => $contactIds) {
            $gid = $mosms->ensureGroup($group);
            if (!$gid) {
                $this->error("Could not create group {$group}");
                continue;
            }
            foreach (array_chunk($contactIds, 100) as $chunk) {
                $mosms->addToGroup($gid, $chunk);
            }
            $this->info("Group {$group}: " . count($contactIds) . ' contacts');
        }

        return self::SUCCESS;
    }
}
