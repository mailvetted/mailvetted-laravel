<?php

declare(strict_types=1);

namespace Mailvetted\Laravel\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Mailvetted\Laravel\EmailChecker;

/**
 * Rejects addresses that don't exist, plus whatever you turn on:
 *     'email' => ['required', 'email', new Deliverable(role: true)]
 */
final class Deliverable implements ValidationRule
{
    public function __construct(
        public ?bool $disposable = null,
        public ?bool $role = null,
        public ?bool $risky = null,
        public ?bool $catchAll = null,
        public ?bool $unknown = null,
    ) {
    }

    /** From the string rule: mailvetted:role,catch_all (turn on) or mailvetted:!disposable (turn off). */
    public static function fromParameters(array $parameters): self
    {
        $rule = new self();
        $map = ['disposable' => 'disposable', 'role' => 'role', 'risky' => 'risky', 'catch_all' => 'catchAll', 'unknown' => 'unknown'];
        foreach ($parameters as $p) {
            $p = strtolower(trim((string) $p));
            $off = str_starts_with($p, '!');
            $name = ltrim($p, '!');
            if ($name === 'strict') {
                foreach ($map as $prop) {
                    $rule->{$prop} = true;
                }
                continue;
            }
            if (isset($map[$name])) {
                $rule->{$map[$name]} = !$off;
            }
        }
        return $rule;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || trim($value) === '') {
            return; // leave empty values to "required"
        }
        $result = app(EmailChecker::class)->check($value);
        if ($result === null) {
            return; // API unavailable and fail_open: accept
        }
        $reason = $this->rejection($result);
        if ($reason === null) {
            return;
        }
        $suggestion = $result['did_you_mean'] ?? null;
        $key = $suggestion ? 'mailvetted::validation.suggestion' : "mailvetted::validation.$reason";
        // :attribute is filled in by the validator.
        $fail((string) trans($key, ['suggestion' => (string) $suggestion]));
    }

    /** Which reason (if any) rejects this result, using the rule's settings over the config. */
    public function rejection(array $r): ?string
    {
        $cfg = (array) config('mailvetted.reject', []);
        $on = fn (?bool $own, string $key) => $own ?? (bool) ($cfg[$key] ?? false);
        $state = $r['state'] ?? 'unknown';
        $reason = $r['reason'] ?? '';
        // The API reports disposable and role addresses as "undeliverable" without asking the mail server,
        // so they follow their own options instead of being treated as non-existent.
        if (!empty($r['disposable']) || $reason === 'disposable') {
            return $on($this->disposable, 'disposable') ? 'disposable' : null;
        }
        if (!empty($r['role']) || $reason === 'role_based') {
            return $on($this->role, 'role') ? 'role' : null;
        }
        if ($state === 'undeliverable') {
            return in_array($r['category'] ?? '', ['do_not_mail', 'spam_trap', 'abuse'], true) ? 'blocked' : 'undeliverable';
        }
        if ((!empty($r['accept_all']) || ($r['category'] ?? '') === 'catch_all') && $on($this->catchAll, 'catch_all')) {
            return 'catch_all';
        }
        if ($state === 'risky' && $on($this->risky, 'risky')) {
            return 'risky';
        }
        if ($state === 'unknown' && $on($this->unknown, 'unknown')) {
            return 'unknown';
        }
        return null;
    }
}
