<?php

namespace App\Http\Controllers;

use App\Classes\Utility;
use App\Models\LaborRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Artisan selection on an approved labor request: Procurement collects quotes
 * and recommends one, the MD approves an artisan or returns the list.
 */
class LaborQuoteController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:Prepare Artisan Quotes')->only(['store', 'destroy', 'send']);
        $this->middleware('can:Approve Artisan Selection')->only('decide');
    }

    public function store(Request $request, $id)
    {
        $laborRequest = $this->openForQuotes($id);

        $request->merge(['amount' => Utility::strip_commas($request->amount)]);
        $data = $request->validate([
            'artisan_id' => [
                'required',
                Rule::exists('suppliers', 'id')->where('is_artisan', 1),
                Rule::unique('labor_request_quotes', 'artisan_id')->where('labor_request_id', $laborRequest->id),
            ],
            'amount' => 'required|numeric|min:1',
            'attachment' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:4096',
            'notes' => 'nullable|string|max:500',
        ], [
            'artisan_id.unique' => 'This artisan already has a quote on this request.',
        ]);

        $data['attachment'] = '/storage/' . $request->file('attachment')->store('uploads/labor_quotes', 'public');
        $laborRequest->quotes()->create($data + ['created_by' => auth()->id()]);

        $this->notify('Artisan quote added', 'Success', 'success');

        return back();
    }

    public function destroy($id, $quoteId)
    {
        $this->openForQuotes($id)->quotes()->findOrFail($quoteId)->delete();
        $this->notify('Artisan quote removed', 'Success', 'success');

        return back();
    }

    public function send(Request $request, $id)
    {
        $laborRequest = $this->openForQuotes($id);

        if ($laborRequest->quotes()->count() < LaborRequest::MIN_QUOTES) {
            return back()->withErrors(['quotes' => 'Add at least ' . LaborRequest::MIN_QUOTES . ' artisan quotes before sending to the MD.']);
        }

        $data = $request->validate([
            'recommended_quote' => ['required', Rule::exists('labor_request_quotes', 'id')->where('labor_request_id', $laborRequest->id)],
            'comment' => 'required|string|max:1000',
        ], [
            'recommended_quote.required' => 'Select the artisan you recommend.',
            'comment.required' => 'Write why you recommend this artisan.',
        ]);

        $artisan = $laborRequest->quotes()->find($data['recommended_quote'])?->artisan?->name;

        DB::transaction(function () use ($request, $laborRequest, $data, $artisan) {
            $laborRequest->comments()->create([
                'user_id' => auth()->id(),
                'stage' => 'Recommended ' . ($artisan ?? 'artisan'),
                'comment' => $data['comment'],
            ]);
            $laborRequest->quotes()->update(['is_recommended' => false]);
            $laborRequest->quotes()->whereKey($request->recommended_quote)->update(['is_recommended' => true]);
            $laborRequest->update([
                'selection_status' => 'pending',
                'selection_sent_by' => auth()->id(),
                'selection_sent_at' => now(),
                'selection_decided_by' => null,
                'selection_decided_at' => null,
            ]);
        });

        $laborRequest->notifyUsers(
            User::whereHas('roles', fn ($q) => $q->where('name', 'Managing Director'))->get(),
            'Artisan Selection Waiting for Approval',
            "Procurement has sent artisan quotes for {$laborRequest->request_number} and recommends {$artisan}: {$data['comment']}"
        );

        $this->notify('Quotes sent to the MD', 'Success', 'success');

        return back();
    }

    public function decide(Request $request, $id)
    {
        $laborRequest = LaborRequest::findOrFail($id);
        abort_unless($laborRequest->selection_status === 'pending', 403, 'No artisan selection is waiting for approval.');

        $data = $request->validate([
            'decision' => 'required|in:approve,return',
            'quote_id' => ['required_if:decision,approve', Rule::exists('labor_request_quotes', 'id')->where('labor_request_id', $laborRequest->id)],
            'comment' => 'required_if:decision,return|nullable|string|max:1000',
        ], [
            'comment.required_if' => 'Write a comment explaining why the quotes are returned.',
        ]);

        $changes = [
            'selection_status' => 'returned',
            'selection_decided_by' => auth()->id(),
            'selection_decided_at' => now(),
            'selection_comment' => $data['comment'] ?? null,
        ];

        if ($data['decision'] === 'approve') {
            $quote = $laborRequest->quotes()->findOrFail($data['quote_id']);
            $changes = array_merge($changes, [
                'selection_status' => 'approved',
                'artisan_id' => $quote->artisan_id,
                'approved_amount' => $quote->amount,
            ]);
        }

        $outcome = $data['decision'] === 'approve' ? 'approved' : 'returned';

        DB::transaction(function () use ($laborRequest, $changes, $data, $outcome) {
            $laborRequest->update($changes);
            if (filled($data['comment'] ?? null)) {
                $laborRequest->comments()->create([
                    'user_id' => auth()->id(),
                    'stage' => $outcome === 'approved'
                        ? 'Approved ' . ($laborRequest->fresh()->artisan?->name ?? 'artisan')
                        : 'Returned to Procurement',
                    'comment' => $data['comment'],
                ]);
            }
        });

        $comment = filled($data['comment'] ?? null) ? " Comment: {$data['comment']}" : '';
        $laborRequest->notifyUsers(
            User::whereKey($laborRequest->selection_sent_by)->get(),
            "Artisan Selection " . ucfirst($outcome),
            "The artisan selection for {$laborRequest->request_number} has been {$outcome}.{$comment}"
        );

        $this->notify("Artisan selection {$outcome}", 'Success', 'success');

        return back();
    }

    private function openForQuotes($id): LaborRequest
    {
        $laborRequest = LaborRequest::findOrFail($id);
        abort_unless($laborRequest->isCollectingQuotes(), 403, 'Quotes cannot be changed on this request.');

        return $laborRequest;
    }
}
