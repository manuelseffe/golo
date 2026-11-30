<?php

declare(strict_types=1);

namespace Golo;

class Validator
{
    protected array $groups = [];
    protected array $errors = [];

    public function __construct(array $config = [])
    {
        $this->groups = $config;
    }

    public function validateGroup(string $groupName, array $data): bool
    {
        if (!isset($this->groups[$groupName])) {
            throw new \InvalidArgumentException("Validation rule group '{$groupName}' does not exist in config.");
        }

        return $this->validate($data, $this->groups[$groupName]);
    }

    public function validate(array $data, array $rules): bool
    {
        $this->errors = [];

        foreach ($rules as $field => $ruleset) {
            $rulesArray = is_string($ruleset) ? explode('|', $ruleset) : $ruleset;
            $value = $data[$field] ?? null;

            foreach ($rulesArray as $rule) {
                $param = null;
                if (str_contains($rule, ':')) {
                    [$rule, $param] = explode(':', $rule, 2);
                }

                $isEmpty = ($value === null || trim((string) $value) === '');

                if ($isEmpty && $rule !== 'required') {
                    break;
                }

                if ($rule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->errors[$field] = 'Please provide a valid email address.';
                    break;
                }

                if ($rule === 'matches' && $value !== ($data[$param] ?? null)) {
                    $this->errors[$field] = 'Your ' . str_replace('_', ' ', (string) $field) . ' do not match. Please verify.';
                    break;
                }

                if ($rule === 'min' && strlen((string) $value) < (int) $param) {
                    $this->errors[$field] = 'The ' . ucfirst(str_replace('_', ' ', (string) $field)) . " must be at least {$param} characters.";
                    break;
                }

                if ($rule === 'required' && $isEmpty) {
                    $this->errors[$field] = 'The ' . ucfirst(str_replace('_', ' ', (string) $field)) . ' field is required.';
                    break;
                }
            }
        }

        return empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }
}
