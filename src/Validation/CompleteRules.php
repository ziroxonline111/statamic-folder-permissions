<?php

namespace KareliaLabs\FolderPermissions\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Checked when the rules are saved: every rule is for at least one role or
 * user group, and its folder is a plain path. Either mistake would otherwise
 * be saved and then never match anyone or anything.
 */
class CompleteRules implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (array_values(is_array($value) ? $value : []) as $i => $rule) {
            if (! is_array($rule)) {
                continue;
            }

            if (! $this->handles($rule['roles'] ?? null) && ! $this->handles($rule['groups'] ?? null)) {
                $fail(__('Rule :number needs at least one role or user group.', ['number' => $i + 1]));
            }

            $folder = is_string($rule['folder'] ?? null) ? str_replace('\\', '/', $rule['folder']) : '';

            if (array_intersect(array_map('trim', explode('/', $folder)), ['.', '..'])) {
                $fail(__('Rule :number: a folder cannot be called "." or "..".', ['number' => $i + 1]));
            }
        }
    }

    private function handles($value): bool
    {
        return (bool) array_filter((array) $value, fn ($handle) => is_string($handle) && trim($handle) !== '');
    }
}
