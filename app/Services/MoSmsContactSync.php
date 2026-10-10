<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\ProjectClient;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Maps Wajenzi records (clients, leads, staff, suppliers) onto MoSMS contacts.
 */
class MoSmsContactSync
{
    public const GROUP_CLIENTS = 'Wateja';
    public const GROUP_LEADS = 'Leads';
    public const GROUP_STAFF = 'Wafanyakazi';
    public const GROUP_SUPPLIERS = 'Wasambazaji';

    /** @return array{name:string,phone:?string,email:?string,birth_date:?string,group:string}|null */
    public static function payload(Model $m): ?array
    {
        if ($m instanceof ProjectClient) {
            $phone = $m->phone_number;
            $name = trim($m->first_name . ' ' . $m->last_name);
            $email = $m->email;
            $dob = null;
            $group = self::GROUP_CLIENTS;
        } elseif ($m instanceof Lead) {
            [$phone, $name, $email, $dob, $group] = [$m->phone, $m->name, $m->email, null, self::GROUP_LEADS];
        } elseif ($m instanceof User) {
            [$phone, $name, $email, $dob, $group] = [$m->phone_number, $m->name, $m->email, $m->dob, self::GROUP_STAFF];
        } elseif ($m instanceof Supplier) {
            [$phone, $name, $email, $dob, $group] = [MoSmsService::normalizePhone($m->phone) ? $m->phone : $m->mobile_number, $m->name, $m->email, null, self::GROUP_SUPPLIERS];
        } else {
            return null;
        }

        $phone = MoSmsService::normalizePhone($phone);
        if (!$phone) {
            return null;
        }

        $birth = null;
        if ($dob) {
            try {
                $d = Carbon::parse($dob);
                $birth = $d->isPast() && !$d->isToday() ? $d->toDateString() : null;
            } catch (\Throwable $e) {
            }
        }

        return [
            'name' => trim((string) $name) !== '' ? trim((string) $name) : $phone,
            'phone' => $phone,
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'birth_date' => $birth,
            'group' => $group,
        ];
    }
}
