<?php

namespace App\Http\Controllers;

use App\Classes\Utility;
use App\Models\FinancialCharge;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redirect;
use App\Models\User;
use Carbon\Carbon;

class MessageController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if($this->handleCrud($request, 'Message')) {
            $balance = Utility::getSmsBalance();
            if ($balance === null || $balance <= 0) {
                return back()->with('error', 'Cannot send SMS. Insufficient SMS balance.');
            }
            $phone = $request->input('phone');
            $message = $request->input('message');
            if ($phone[0] == 0){
                $phone_number = '255'.substr("$phone", 1);
            }elseif ($phone[0] == 2){
                $phone_number = $phone;
            }else{
                $phone_number = '255'.$phone;
            }
            Utility::sendSingleDestination("$phone_number","$message");
            return back();
        }
        // Server-side paging: the history holds thousands of rows, so never load them all.
        $search = trim((string) $request->query('search', ''));
        $perPage = (int) $request->query('per_page', 20);
        $perPage = in_array($perPage, [10, 20, 50, 100], true) ? $perPage : 20;

        $messages = Message::query()
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . addcslashes($search, '\\%_') . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('message', 'like', $like);
                });
            })
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $smsBalance = $this->getSmsBalance();
        $contactsCount = app(\App\Services\MoSmsService::class)->contactsCount();
        $totalMessages = Message::count();
        $todayMessages = Message::whereDate('created_at', today())->count();
        $thisWeekMessages = Message::whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count();
        $thisMonthMessages = Message::whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)->count();

        $data = [
            'messages' => $messages,
            'search' => $search,
            'perPage' => $perPage,
            'smsBalance' => $smsBalance,
            'contactsCount' => $contactsCount,
            'totalMessages' => $totalMessages,
            'todayMessages' => $todayMessages,
            'thisWeekMessages' => $thisWeekMessages,
            'thisMonthMessages' => $thisMonthMessages,
        ];
        return view('pages.messages.messages_index')->with($data);
    }
    public function bulk_sms(Request $request)
    {
        $balance = Utility::getSmsBalance();
        if ($balance === null || $balance <= 0) {
            return back()->with('error', 'Cannot send SMS. Insufficient SMS balance.');
        }

        $message = (string) $request->input('message');
        if (trim($message) === '') {
            return back()->with('error', 'Message cannot be empty.');
        }
        $mosms = app(\App\Services\MoSmsService::class);

        // Build [phone => name]
        $recipients = [];
        if ($request->input('audience') === 'single') {
            $phone = \App\Services\MoSmsService::normalizePhone((string) $request->input('single_phone'));
            if (!$phone || !\App\Services\MoSmsService::isTanzanian($phone)) {
                return back()->with('error', 'Enter a valid Tanzanian mobile number (e.g. 0712 345 678 or 255712345678).');
            }
            $recipients[$phone] = null;
        } elseif ($request->input('audience') === 'mosms') {
            try {
                $groupId = (int) $request->input('group_id', 0);
                $recipients = $mosms->recipients($groupId > 0 ? $groupId : null);
            } catch (\Throwable $e) {
                return back()->with('error', $e->getMessage());
            }
        } else {
            $department_id = $request->input('department_id');
            $users = \App\Models\User::select('phone_number', 'name')
                ->where('status', 'ACTIVE')
                ->whereNotNull('phone_number')
                ->when($department_id != 0, fn ($q) => $q->where('department_id', $department_id))
                ->get();
            foreach ($users as $user) {
                $phone = \App\Services\MoSmsService::normalizePhone($user->phone_number);
                if ($phone && \App\Services\MoSmsService::isTanzanian($phone)) {
                    $recipients[$phone] = $user->name;
                }
            }
        }

        if (!$recipients) {
            return back()->with('error', 'No valid phone numbers found for the selected recipients.');
        }

        $required = \App\Services\MoSmsService::countSegments($message) * count($recipients);
        if ($balance < $required) {
            return back()->with('error', "Insufficient SMS balance. This message needs {$required} SMS credit(s) for "
                . count($recipients) . " recipient(s), but only {$balance} remain.");
        }

        $result = $mosms->sendBulk(
            array_map(fn ($name, $phone) => ['to' => (string) $phone, 'text' => $message], $recipients, array_keys($recipients))
        );

        if (!$result['sent']) {
            return back()->with('error', 'SMS sending failed: ' . ($result['data']['message'] ?? 'gateway error'));
        }

        $sentRecipients = array_intersect_key($recipients, array_flip(array_map('strval', $result['sent'])));
        $now = now();
        foreach (array_chunk(array_map(
            fn ($phone, $name) => [
                'name' => $name,
                'phone' => $phone,
                'message' => $message,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            array_keys($sentRecipients),
            $sentRecipients
        ), 500) as $chunk) {
            \App\Models\Message::insert($chunk);
        }

        if ($result['failed']) {
            return back()->with('error', count($sentRecipients) . ' SMS queued, but ' . count($result['failed'])
                . ' could not be sent: ' . ($result['data']['message'] ?? 'gateway error'));
        }

        return back()->with('success', count($sentRecipients) . " SMS queued ({$required} credit(s)).");
    }

    /** Audience options and pricing for the bulk SMS form (JSON). */
    public function audience()
    {
        $mosms = app(\App\Services\MoSmsService::class);

        $stats = $mosms->contactStats();
        $groups = [];
        foreach ($mosms->groupList() as $g) {
            $groups[] = [
                'id' => $g['id'],
                'name' => $g['name'],
                'contacts_count' => $stats ? ($stats['groups'][$g['id']]['tanzanian'] ?? 0) : null,
            ];
        }

        // Active staff with a valid phone, per department (id 0 = everyone).
        $staff = ['0' => 0];
        foreach (\App\Models\User::select('phone_number', 'department_id')->where('status', 'ACTIVE')->whereNotNull('phone_number')->get() as $u) {
            $p = \App\Services\MoSmsService::normalizePhone($u->phone_number);
            if ($p && \App\Services\MoSmsService::isTanzanian($p)) {
                $staff['0']++;
                $staff[(string) $u->department_id] = ($staff[(string) $u->department_id] ?? 0) + 1;
            }
        }

        return response()->json([
            'staff' => $staff,
            // Counts are Tanzanian numbers only: international numbers are never messaged.
            'groups' => $groups,
            'total_contacts' => $stats['tanzanian'] ?? null,
            'international_excluded' => $stats['international'] ?? null,
            'balance' => $mosms->balance(),
            'price' => (float) config('services.mosms.sms_price'),
        ]);
    }

    public function contacts(Request $request)
    {
        $mosms = app(\App\Services\MoSmsService::class);
        $search = trim((string) $request->query('search', ''));
        $type = $request->query('type');
        $type = in_array($type, ['tanzanian', 'international'], true) ? $type : null;
        $page = max(1, (int) $request->query('page', 1));
        $query = array_filter(['search' => $search, 'type' => $type]);
        $error = null;

        if ($type) {
            // Filtered by number type: work from the cached full list.
            try {
                $needle = mb_strtolower($search);
                $rows = array_values(array_filter($mosms->contactRows(), function ($c) use ($type, $needle) {
                    if (\App\Services\MoSmsService::isTanzanian((string) ($c['phone'] ?? '')) !== ($type === 'tanzanian')) {
                        return false;
                    }

                    return $needle === ''
                        || str_contains(mb_strtolower((string) ($c['name'] ?? '')), $needle)
                        || str_contains((string) ($c['phone'] ?? ''), $needle);
                }));
            } catch (\Throwable $e) {
                $rows = [];
                $error = 'Could not load contacts from MoSMS. Please try again.';
            }

            $perPage = 20;
            $contacts = new \Illuminate\Pagination\LengthAwarePaginator(
                array_slice($rows, ($page - 1) * $perPage, $perPage),
                count($rows),
                $perPage,
                $page,
                ['path' => route('eSMS.contacts'), 'query' => $query]
            );
            $total = count($rows);
        } else {
            $result = $mosms->contacts($page, $search);
            $total = $result['meta']['total'] ?? 0;
            $contacts = new \Illuminate\Pagination\LengthAwarePaginator(
                $result['data'],
                $total,
                $result['meta']['per_page'] ?? 20,
                $result['meta']['current_page'] ?? 1,
                ['path' => route('eSMS.contacts'), 'query' => $query]
            );
            $error = $result['ok'] ? null : 'Could not load contacts from MoSMS. Please try again.';
        }

        return view('pages.messages.contacts_index', [
            'contacts' => $contacts,
            'search' => $search,
            'type' => $type,
            'total' => $total,
            'stats' => $mosms->contactStats(),
            'error' => $error,
        ]);
    }

    public function birthdays()
    {
        $today = Carbon::today();

        $users = User::where('status', 'ACTIVE')
            ->whereNotNull('dob')
            ->get();

        $results = $users->map(function ($user) use ($today) {
            $dob = Carbon::parse($user->dob);
            $birthday = $dob->copy()->year($today->year);
            if ($birthday->lt($today)) {
                $birthday->addYear();
            }
            $daysUntil = $today->diffInDays($birthday, false);

            return [
                'name' => $user->name,
                'phone_number' => $user->phone_number,
                'dob_formatted' => $dob->format('d M'),
                'is_today' => $daysUntil === 0,
                'days_until' => $daysUntil,
            ];
        })->sortBy('days_until')->values();

        return response()->json($results);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Message  $message
     * @return \Illuminate\Http\Response
     */
    public function show(Message $message)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Message  $message
     * @return \Illuminate\Http\Response
     */
    public function edit(Message $message)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Message  $message
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Message $message)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Message  $message
     * @return \Illuminate\Http\Response
     */
    public function destroy(Message $message)
    {
        //
    }

    private function getSmsBalance(): ?int
    {
        return Utility::getSmsBalance();
    }
}
