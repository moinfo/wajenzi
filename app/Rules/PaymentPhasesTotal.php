<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The payment phases of a labor contract must cover exactly the whole amount. */
class PaymentPhasesTotal implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $total = collect($value)->sum(fn ($phase) => (float) ($phase['percentage'] ?? 0));

        if (abs($total - 100) > 0.01) {
            $fail('Payment phases must total 100%. They currently total ' . round($total, 2) . '%.');
        }
    }
}
