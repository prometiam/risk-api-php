<?php

declare(strict_types=1);

// Stand-in for Laravel's interface (Laravel 10+), so the rule can be tested without installing Laravel.

namespace Illuminate\Contracts\Validation;

use Closure;

interface ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void;
}
