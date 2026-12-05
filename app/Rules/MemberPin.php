<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MemberPin implements ValidationRule
{
    public function __construct(private readonly ?string $memberNo = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^\d{6}$/D', $value)) {
            $fail('The PIN must contain exactly six digits.');

            return;
        }

        $digits = str_split($value);
        $repeated = count(array_unique($digits)) === 1;
        $sequence = false;
        foreach (['0123456789', '9876543210'] as $digitsInOrder) {
            for ($start = 0; $start <= 4; $start++) {
                if (substr($digitsInOrder, $start, 6) === $value) {
                    $sequence = true;
                }
            }
        }
        $commonPattern = in_array($value, ['121212', '123123', '112233', '654321'], true);
        $matchesMemberNumber = $this->memberNo !== null
            && str_contains(preg_replace('/\D/', '', $this->memberNo) ?? '', $value);

        if ($repeated || $sequence || $commonPattern || $matchesMemberNumber) {
            $fail('Choose a less predictable PIN that is not repeated, sequential, or part of your member number.');
        }
    }
}
