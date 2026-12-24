<?php

namespace App\Auth;

use Closure;

final class OperatorPassword
{
    public static function rules(): array
    {
        return [
            'bail', 'required', 'string', 'min:12',
            function (string $attribute, string $value, Closure $fail): void {
                if (! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
                    $fail('The password must be valid UTF-8 and cannot contain null characters.');
                } elseif (strlen($value) > 72) {
                    $fail('The password must be at most 72 bytes. Some characters use more than one byte.');
                }
            },
            'confirmed',
        ];
    }
}
