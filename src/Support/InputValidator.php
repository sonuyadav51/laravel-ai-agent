<?php

namespace SonuYadav\AiAgent\Support;

/**
 * Checks tool input against the tool's JSON Schema (the common subset: required, type, enum,
 * minimum, maximum, minLength, maxLength, nested objects and arrays). Messages are written for
 * the model, so it can correct the call and try again.
 */
final class InputValidator
{
    /** @return list<string> problems, empty when the input is valid */
    public static function validate(array $schema, mixed $input, string $path = 'input'): array
    {
        $errors = [];
        $type = $schema['type'] ?? null;

        if ($type !== null && ! self::matchesType($type, $input)) {
            return ["{$path} must be ".(is_array($type) ? implode(' or ', $type) : $type).', got '.get_debug_type($input).'.'];
        }
        if (isset($schema['enum']) && ! in_array($input, $schema['enum'], true)) {
            $errors[] = "{$path} must be one of: ".implode(', ', array_map(fn ($v) => json_encode($v), $schema['enum'])).'.';
        }
        if (is_int($input) || is_float($input)) {
            if (isset($schema['minimum']) && $input < $schema['minimum']) $errors[] = "{$path} must be at least {$schema['minimum']}.";
            if (isset($schema['maximum']) && $input > $schema['maximum']) $errors[] = "{$path} must be at most {$schema['maximum']}.";
        }
        if (is_string($input)) {
            $len = mb_strlen($input);
            if (isset($schema['minLength']) && $len < $schema['minLength']) $errors[] = "{$path} must be at least {$schema['minLength']} characters.";
            if (isset($schema['maxLength']) && $len > $schema['maxLength']) $errors[] = "{$path} must be at most {$schema['maxLength']} characters.";
        }
        if ($type === 'object' && is_array($input)) {
            foreach ($schema['required'] ?? [] as $field) {
                if (! array_key_exists($field, $input)) $errors[] = "{$path}.{$field} is required.";
            }
            foreach ($schema['properties'] ?? [] as $field => $sub) {
                if (array_key_exists($field, $input)) {
                    array_push($errors, ...self::validate($sub, $input[$field], "{$path}.{$field}"));
                }
            }
            if (($schema['additionalProperties'] ?? true) === false) {
                foreach (array_diff(array_keys($input), array_keys($schema['properties'] ?? [])) as $extra) {
                    $errors[] = "{$path}.{$extra} is not allowed.";
                }
            }
        }
        if ($type === 'array' && is_array($input) && isset($schema['items'])) {
            foreach (array_values($input) as $i => $item) {
                array_push($errors, ...self::validate($schema['items'], $item, "{$path}[{$i}]"));
            }
        }

        return $errors;
    }

    private static function matchesType(string|array $type, mixed $value): bool
    {
        foreach ((array) $type as $t) {
            $ok = match ($t) {
                'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
                'array' => is_array($value) && array_is_list($value),
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'null' => $value === null,
                default => true,
            };
            if ($ok) return true;
        }

        return false;
    }
}
