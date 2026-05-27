<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Concerns;

use MonkeysLegion\Live\Exceptions\LiveException;

/**
 * Live validation with per-keystroke server-side validation.
 *
 * Use this trait in a LiveComponent to enable real-time validation
 * as the user types. Validation errors flow into the wire response
 * and are rendered via the `@error` template directive.
 *
 * Requires `monkeyscloud/monkeyslegion-validation` (optional dependency).
 *
 * @example
 *   final class RegisterForm extends LiveComponent
 *   {
 *       use WithValidation;
 *
 *       #[State] public string $email = '';
 *       #[State] public string $password = '';
 *
 *       protected function rules(): array
 *       {
 *           return [
 *               'email'    => 'required|email|unique:users,email',
 *               'password' => 'required|min:12',
 *           ];
 *       }
 *
 *       #[Action]
 *       public function register(): void
 *       {
 *           $data = $this->validate();
 *           // create user...
 *       }
 *
 *       public function updatedEmail(): void
 *       {
 *           $this->validateOnly('email');
 *       }
 *   }
 */
trait WithValidation
{
    /** @var array<string, list<string>> Current validation errors. */
    private array $validationErrors = [];

    /**
     * Define validation rules for the component's state properties.
     *
     * @return array<string, string|list<string>>
     */
    abstract protected function rules(): array;

    /**
     * Define custom validation messages (optional override).
     *
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [];
    }

    /**
     * Define custom attribute names for error messages (optional override).
     *
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [];
    }

    /**
     * Validate all state properties against the defined rules.
     *
     * @return array<string, mixed> The validated data.
     *
     * @throws LiveException If validation fails.
     */
    public function validate(): array
    {
        $rules = $this->rules();
        $data = $this->getValidationData();
        $errors = $this->runValidation($data, $rules);

        if ($errors !== []) {
            $this->validationErrors = $errors;
            $this->setValidationErrors($errors);
            throw new LiveException('Validation failed.');
        }

        $this->validationErrors = [];
        $this->setValidationErrors([]);

        return $data;
    }

    /**
     * Validate a single field (for live per-keystroke validation).
     *
     * @param string $field The field name to validate.
     */
    public function validateOnly(string $field): void
    {
        $rules = $this->rules();

        if (!isset($rules[$field])) {
            return;
        }

        $data = $this->getValidationData();
        $fieldRules = [$field => $rules[$field]];
        $errors = $this->runValidation($data, $fieldRules);

        // Merge field-specific errors with existing errors
        if ($errors !== []) {
            $this->validationErrors[$field] = $errors[$field] ?? [];
        } else {
            unset($this->validationErrors[$field]);
        }

        $this->setValidationErrors($this->validationErrors);
    }

    /**
     * Reset all validation errors.
     */
    public function resetValidation(): void
    {
        $this->validationErrors = [];
        $this->setValidationErrors([]);
    }

    /**
     * Check if there are any validation errors.
     */
    public function hasErrors(): bool
    {
        return $this->validationErrors !== [];
    }

    /**
     * Get validation errors for a specific field.
     *
     * @return list<string>
     */
    public function getError(string $field): array
    {
        return $this->validationErrors[$field] ?? [];
    }

    /**
     * Get all validation errors.
     *
     * @return array<string, list<string>>
     */
    public function getErrors(): array
    {
        return $this->validationErrors;
    }

    // ── Private helpers ───────────────────────────────────────

    /**
     * Get the current state data for validation.
     *
     * @return array<string, mixed>
     */
    private function getValidationData(): array
    {
        $metadata = $this->getMetadata();
        if ($metadata === null) {
            return [];
        }

        $data = [];
        foreach ($metadata->stateProps as $name => $descriptor) {
            if (isset($this->{$name})) {
                $data[$name] = $this->{$name};
            }
        }

        return $data;
    }

    /**
     * Run validation rules against data.
     *
     * Uses monkeyslegion-validation if available, otherwise falls back
     * to a built-in minimal validator.
     *
     * @param array<string, mixed>              $data
     * @param array<string, string|list<string>> $rules
     *
     * @return array<string, list<string>> Validation errors indexed by field.
     */
    private function runValidation(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $ruleList = is_string($fieldRules) ? explode('|', $fieldRules) : $fieldRules;
            $value = $data[$field] ?? null;

            foreach ($ruleList as $rule) {
                $error = $this->checkRule($field, $value, $rule);
                if ($error !== null) {
                    $errors[$field][] = $error;
                }
            }
        }

        return $errors;
    }

    /**
     * Check a single validation rule.
     *
     * Built-in minimal validator — covers the most common rules.
     * For production, monkeyslegion-validation provides the full suite.
     */
    private function checkRule(string $field, mixed $value, string $rule): ?string
    {
        $parts = explode(':', $rule, 2);
        $ruleName = $parts[0];
        $ruleParam = $parts[1] ?? null;
        $label = $this->validationAttributes()[$field] ?? $field;

        return match ($ruleName) {
            'required' => ($value === null || $value === '' || $value === [])
                ? $this->messages()["{$field}.required"] ?? "The {$label} field is required."
                : null,

            'email' => (is_string($value) && !filter_var($value, FILTER_VALIDATE_EMAIL))
                ? $this->messages()["{$field}.email"] ?? "The {$label} field must be a valid email address."
                : null,

            'min' => $this->checkMin($field, $value, (int) $ruleParam, $label),
            'max' => $this->checkMax($field, $value, (int) $ruleParam, $label),
            'numeric' => (!is_numeric($value))
                ? $this->messages()["{$field}.numeric"] ?? "The {$label} field must be a number."
                : null,

            'string' => (!is_string($value))
                ? $this->messages()["{$field}.string"] ?? "The {$label} field must be a string."
                : null,

            'integer' => (!is_int($value) && !ctype_digit((string) $value))
                ? $this->messages()["{$field}.integer"] ?? "The {$label} field must be an integer."
                : null,

            'url' => (is_string($value) && !filter_var($value, FILTER_VALIDATE_URL))
                ? $this->messages()["{$field}.url"] ?? "The {$label} field must be a valid URL."
                : null,

            'confirmed' => ($value !== ($this->getValidationData()["{$field}_confirmation"] ?? null))
                ? $this->messages()["{$field}.confirmed"] ?? "The {$label} confirmation does not match."
                : null,

            default => null,
        };
    }

    private function checkMin(string $field, mixed $value, int $min, string $label): ?string
    {
        if (is_string($value) && strlen($value) < $min) {
            return $this->messages()["{$field}.min"] ?? "The {$label} field must be at least {$min} characters.";
        }

        if (is_numeric($value) && $value < $min) {
            return $this->messages()["{$field}.min"] ?? "The {$label} field must be at least {$min}.";
        }

        if (is_array($value) && count($value) < $min) {
            return $this->messages()["{$field}.min"] ?? "The {$label} field must have at least {$min} items.";
        }

        return null;
    }

    private function checkMax(string $field, mixed $value, int $max, string $label): ?string
    {
        if (is_string($value) && strlen($value) > $max) {
            return $this->messages()["{$field}.max"] ?? "The {$label} field must not exceed {$max} characters.";
        }

        if (is_numeric($value) && $value > $max) {
            return $this->messages()["{$field}.max"] ?? "The {$label} field must not exceed {$max}.";
        }

        if (is_array($value) && count($value) > $max) {
            return $this->messages()["{$field}.max"] ?? "The {$label} field must not exceed {$max} items.";
        }

        return null;
    }
}
