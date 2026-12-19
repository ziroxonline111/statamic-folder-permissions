<?php

namespace KareliaLabs\FolderPermissions\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use KareliaLabs\FolderPermissions\Rules;

/**
 * Checked when the rules are saved: every rule can be read back the way the
 * rules are loaded, is for at least one role or user group, has one of the
 * three access levels, and its folder is a plain path. A rule that could not
 * be read back would close every folder; the others would be saved and then
 * never match anyone or anything.
 */
class CompleteRules implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === []) {
            return;
        }

        if (! is_array($value) || ! array_is_list($value)) {
            $fail(__('The rules are not a list. To have no rules, delete the file or write rules: []'));

            return;
        }

        foreach ($value as $i => $rule) {
            $number = $i + 1;

            // An empty container is reported by the container field itself,
            // so only a container that is there but cannot be read is
            // reported here.
            if (is_array($rule) && ! array_is_list($rule) && $this->isEmpty($rule['container'] ?? null)) {
                $rule['container'] = 'reported-by-the-field';
            }

            if ($fault = Rules::fault($rule, $number)) {
                $fail($fault);

                continue;
            }

            if (! $this->handles($rule['roles'] ?? null) && ! $this->handles($rule['groups'] ?? null)) {
                $fail(__('Rule :number needs at least one role or user group.', ['number' => $number]));
            }

            $access = $rule['access'] ?? null;

            if (! $this->isEmpty($access) && (! is_string($access) || ! array_key_exists($access, Rules::LEVELS))) {
                $fail(__('Rule :number: choose Full access, View only or Hidden.', ['number' => $number]));
            }

            $folder = str_replace('\\', '/', (string) ($rule['folder'] ?? ''));

            if (array_intersect(array_map('trim', explode('/', $folder)), ['.', '..'])) {
                $fail(__('Rule :number: a folder cannot be called "." or "..".', ['number' => $number]));
            }

            // Statamic would read {{ }} as a template when it loads the settings.
            if (str_contains($folder, '{{') || str_contains($folder, '}}')) {
                $fail(__('Rule :number: a folder cannot contain {{ or }}.', ['number' => $number]));
            }
        }
    }

    private function handles($value): bool
    {
        return (bool) array_filter((array) $value, fn ($handle) => is_string($handle) && trim($handle) !== '');
    }

    private function isEmpty($value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
