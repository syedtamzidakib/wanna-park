<?php
/**
 * Tiny validator. Usage:
 *   $v = new Validator($_POST);
 *   $v->required('email')->email('email')->min('password', 8);
 *   if ($v->fails()) { ... $v->errors() ... }
 */
declare(strict_types=1);

final class Validator
{
    private array $data;
    private array $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function value(string $field): string
    {
        $v = $this->data[$field] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    private function add(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }

    public function required(string $field, ?string $label = null): self
    {
        if ($this->value($field) === '') {
            $this->add($field, ($label ?? label($field)) . ' is required.');
        }
        return $this;
    }

    public function email(string $field): self
    {
        $v = $this->value($field);
        if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $this->add($field, 'Enter a valid email address.');
        }
        return $this;
    }

    /** Bangladeshi mobile number: 01XXXXXXXXX (11 digits), optional +88 prefix. */
    public function phone(string $field): self
    {
        $v = preg_replace('/[\s-]/', '', $this->value($field));
        if ($v !== '' && !preg_match('/^(\+?88)?01[3-9]\d{8}$/', $v)) {
            $this->add($field, 'Enter a valid Bangladeshi mobile number (e.g. 01712345678).');
        }
        return $this;
    }

    public function min(string $field, int $len, ?string $label = null): self
    {
        $v = $this->value($field);
        if ($v !== '' && mb_strlen($v) < $len) {
            $this->add($field, ($label ?? label($field)) . " must be at least {$len} characters.");
        }
        return $this;
    }

    public function max(string $field, int $len, ?string $label = null): self
    {
        if (mb_strlen($this->value($field)) > $len) {
            $this->add($field, ($label ?? label($field)) . " must be at most {$len} characters.");
        }
        return $this;
    }

    public function in(string $field, array $allowed, ?string $label = null): self
    {
        $v = $this->value($field);
        if ($v !== '' && !in_array($v, $allowed, true)) {
            $this->add($field, 'Choose a valid ' . strtolower($label ?? label($field)) . '.');
        }
        return $this;
    }

    public function numeric(string $field, ?float $min = null, ?float $max = null, ?string $label = null): self
    {
        $v = $this->value($field);
        if ($v === '') {
            return $this;
        }
        if (!is_numeric($v)) {
            $this->add($field, ($label ?? label($field)) . ' must be a number.');
        } elseif (($min !== null && (float) $v < $min) || ($max !== null && (float) $v > $max)) {
            $this->add($field, ($label ?? label($field)) . " must be between {$min} and {$max}.");
        }
        return $this;
    }

    public function matches(string $field, string $other, string $message): self
    {
        if ($this->value($field) !== $this->value($other)) {
            $this->add($field, $message);
        }
        return $this;
    }

    public function strongPassword(string $field): self
    {
        $v = $this->value($field);
        if ($v !== '' && (mb_strlen($v) < 8 || !preg_match('/[A-Za-z]/', $v) || !preg_match('/\d/', $v))) {
            $this->add($field, 'Password must be at least 8 characters and contain letters and numbers.');
        }
        return $this;
    }

    public function time(string $field): self
    {
        $v = $this->value($field);
        if ($v !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v)) {
            $this->add($field, 'Enter a valid time.');
        }
        return $this;
    }

    public function date(string $field): self
    {
        $v = $this->value($field);
        if ($v !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $this->add($field, 'Enter a valid date.');
        }
        return $this;
    }

    public function custom(bool $ok, string $field, string $message): self
    {
        if (!$ok) {
            $this->add($field, $message);
        }
        return $this;
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function first(): string
    {
        return (string) (array_values($this->errors)[0] ?? '');
    }
}

function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<p class="field-error">' . e($errors[$field]) . '</p>' : '';
}
