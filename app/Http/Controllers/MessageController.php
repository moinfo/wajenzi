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
        $messages = Message::latest()->get();

        $smsBalance = $this->getSmsBalance();
        $totalMessages = Message::count();
        $todayMessages = Message::whereDate('created_at', today())->count();
        $thisWeekMessages = Message::whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count();
        $thisMonthMessages = Message::whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)->count();

        $data = [
            'messages' => $messages,
            'smsBalance' => $smsBalance,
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

        $message = $request->input('message');
        $department_id = $request->input('department_id');

        $users = \App\Models\User::select('phone_number', 'name')
            ->where('status', 'ACTIVE')
            ->whereNotNull('phone_number')
            ->when($department_id != 0, fn ($q) => $q->where('department_id', $department_id))
            ->get();

        $recipients = [];
        foreach ($users as $user) {
            $phone = \App\Services\MoSmsService::normalizePhone($user->phone_number);
            if ($phone) {
                $recipients[$phone] = $user;
            }
        }

        if (!$recipients) {
            return back()->with('error', 'No valid phone numbers found for the selected recipients.');
        }

        $result = app(\App\Services\MoSmsService::class)->sendBulk(
            array_map(fn ($phone) => ['to' => $phone, 'text' => $message], array_keys($recipients))
        );

        if (!$result['ok']) {
            return back()->with('error', 'SMS sending failed: ' . ($result['data']['message'] ?? 'gateway error'));
        }

        foreach ($recipients as $user) {
            \App\Models\Message::insert([
                'name' => $user->name,
                'phone' => $user->phone_number,
                'message' => $message,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return Redirect::back();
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
