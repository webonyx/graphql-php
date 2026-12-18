<?php declare(strict_types=1);

namespace GraphQL\Utils;

use GraphQL\Error\ClientAware;
use GraphQL\Error\CoercionError;
use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\InputType;
use GraphQL\Type\Definition\ListOfType;
use GraphQL\Type\Definition\NonNull;
use GraphQL\Type\Definition\ScalarType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;

/**
 * @phpstan-type CoercedValue array{errors: null, value: mixed}
 * @phpstan-type CoercedErrors array{errors: array<int, CoercionError>, value: null}
 *
 * @phpstan-import-type InputPath from CoercionError
 */
class Value
{
    /**
     * Coerce the given value to match the given GraphQL Input Type.
     *
     * Returns either a value which is valid for the provided type, or a list of encountered coercion errors.
     * Coercion stops once it has encountered $maxErrors errors.
     * $maxErrors must be positive.
     * With $hideSuggestions, errors omit their "Did you mean ...?" suggestions.
     *
     * @param mixed $value
     * @param InputType&Type $type
     *
     * @phpstan-param InputPath|null $path
     *
     * @throws InvariantViolation
     *
     * @phpstan-return CoercedValue|CoercedErrors
     */
    public static function coerceInputValue($value, InputType $type, ?array $path, ?Schema $schema, int $maxErrors, bool $hideSuggestions = DocumentValidator::DEFAULT_HIDE_SUGGESTIONS): array
    {
        if ($type instanceof NonNull) {
            if ($value === null) {
                return self::ofErrors([
                    CoercionError::make("Expected non-nullable type \"{$type}\" not to be null.", $path, $value),
                ]);
            }

            // @phpstan-ignore-next-line wrapped type is known to be input type after schema validation
            return self::coerceInputValue($value, $type->getWrappedType(), $path, $schema, $maxErrors, $hideSuggestions);
        }

        if ($value === null) {
            // Explicitly return the value null.
            return self::ofValue(null);
        }

        // Account for type loader returning a different scalar instance than the built-in singleton used in field definitions.
        // Resolve the actual type from the schema to ensure the correct parseValue() is called.
        if ($schema !== null && Type::isBuiltInScalar($type)) {
            $schemaType = $schema->getType($type->name);
            assert($schemaType instanceof ScalarType, "Schema must provide a ScalarType for built-in scalar \"{$type->name}\".");
            $type = $schemaType;
        }

        if ($type instanceof ScalarType) {
            try {
                return self::ofValue($type->parseValue($value));
            } catch (\Throwable $error) {
                return static::ofParseValueError($error, $type->name, $path, $value);
            }
        }

        if ($type instanceof EnumType) {
            try {
                return self::ofValue($type->parseValue($value, $hideSuggestions));
            } catch (\Throwable $error) {
                return static::ofParseValueError($error, $type->name, $path, $value);
            }
        }

        if ($type instanceof ListOfType) {
            $itemType = $type->getWrappedType();
            assert($itemType instanceof InputType, 'known through schema validation');

            // An array with string keys is an input object, so it is coerced as a list of one below.
            if (
                is_array($value)
                    ? ! is_string(array_key_first($value))
                    : $value instanceof \Traversable
            ) {
                $errors = [];
                $coercedValue = [];
                foreach ($value as $index => $itemValue) {
                    $coercedItem = self::coerceInputValue(
                        $itemValue,
                        $itemType,
                        [...$path ?? [], $index],
                        $schema,
                        $maxErrors - count($errors),
                        $hideSuggestions,
                    );

                    if (isset($coercedItem['errors'])) {
                        $errors = self::add($errors, $coercedItem['errors']);
                        if (count($errors) >= $maxErrors) {
                            break;
                        }
                    } else {
                        $coercedValue[] = $coercedItem['value'];
                    }
                }

                return $errors === []
                    ? self::ofValue($coercedValue)
                    : self::ofErrors($errors);
            }

            // Lists accept a non-list value as a list of one.
            $coercedItem = self::coerceInputValue($value, $itemType, $path, $schema, $maxErrors, $hideSuggestions);

            return isset($coercedItem['errors'])
                ? $coercedItem
                : self::ofValue([$coercedItem['value']]);
        }

        assert($type instanceof InputObjectType, 'we handled all other cases at this point');

        if ($value instanceof \stdClass) {
            // Cast objects to associative array before checking the fields.
            // Note that the coerced value will be an array.
            $value = (array) $value;
        } elseif (! is_array($value) || static::isNonEmptyList($value)) {
            return self::ofErrors([
                CoercionError::make("Expected type \"{$type->name}\" to be an object.", $path, $value),
            ]);
        }

        $errors = [];
        $coercedValue = [];
        $fields = $type->getFields();
        foreach ($fields as $fieldName => $field) {
            if (count($errors) >= $maxErrors) {
                return self::ofErrors($errors);
            }

            if (array_key_exists($fieldName, $value)) {
                $fieldValue = $value[$fieldName];
                $coercedField = self::coerceInputValue(
                    $fieldValue,
                    $field->getType(),
                    [...$path ?? [], $fieldName],
                    $schema,
                    $maxErrors - count($errors),
                    $hideSuggestions,
                );

                if (isset($coercedField['errors'])) {
                    $errors = self::add($errors, $coercedField['errors']);
                } else {
                    $coercedValue[$fieldName] = $coercedField['value'];
                }
            } elseif ($field->defaultValueExists()) {
                $coercedValue[$fieldName] = $field->defaultValue;
            } elseif ($field->getType() instanceof NonNull) {
                $errors = self::add(
                    $errors,
                    CoercionError::make("Field \"{$fieldName}\" of required type \"{$field->getType()->toString()}\" was not provided.", $path, $value)
                );
            }
        }

        // Ensure every provided field is defined.
        foreach ($value as $fieldName => $field) {
            if (count($errors) >= $maxErrors) {
                return self::ofErrors($errors);
            }

            if (array_key_exists($fieldName, $fields)) {
                continue;
            }

            $suggestions = $hideSuggestions
                ? []
                : Utils::suggestionList(
                    (string) $fieldName,
                    array_keys($fields)
                );
            $message = "Field \"{$fieldName}\" is not defined by type \"{$type->name}\"."
                . ($suggestions === []
                    ? ''
                    : ' Did you mean ' . Utils::quotedOrList($suggestions) . '?');

            $errors = self::add(
                $errors,
                CoercionError::make($message, $path, $value)
            );
        }

        // Validate OneOf constraints if this is a OneOf input type
        if ($type->isOneOf() && count($errors) < $maxErrors) {
            $providedFieldCount = count($coercedValue);
            $nullFieldName = null;

            if ($providedFieldCount !== 1) {
                $errors = self::add(
                    $errors,
                    CoercionError::make("OneOf input object \"{$type->name}\" must specify exactly one field.", $path, $value)
                );
            } else {
                foreach ($coercedValue as $fieldName => $fieldValue) {
                    if ($fieldValue === null) {
                        $nullFieldName = $fieldName;
                    }
                }

                if ($nullFieldName !== null) {
                    $errors = self::add(
                        $errors,
                        CoercionError::make("OneOf input object \"{$type->name}\" field \"{$nullFieldName}\" must be non-null.", $path, $value)
                    );
                }
            }
        }

        if ($errors !== []) {
            return self::ofErrors($errors);
        }

        try {
            return self::ofValue($type->parseValue($coercedValue));
        } catch (\Throwable $error) {
            return static::ofParseValueError($error, $type->name, $path, $value);
        }
    }

    /**
     * @param mixed $value
     *
     * @phpstan-param InputPath|null $path
     *
     * @phpstan-return CoercedErrors
     */
    protected static function ofParseValueError(\Throwable $error, string $typeName, ?array $path, $value): array
    {
        $message = $error instanceof Error || ($error instanceof ClientAware && $error->isClientSafe())
            ? $error->getMessage()
            : "Expected type \"{$typeName}\".";

        return self::ofErrors([
            CoercionError::make($message, $path, $value, $error),
        ]);
    }

    /**
     * @param array<int, CoercionError> $errors
     *
     * @phpstan-return CoercedErrors
     */
    protected static function ofErrors(array $errors): array
    {
        return ['errors' => $errors, 'value' => null];
    }

    /**
     * @param mixed $value any value
     *
     * @phpstan-return CoercedValue
     */
    protected static function ofValue($value): array
    {
        return ['errors' => null, 'value' => $value];
    }

    /**
     * @param array<int, CoercionError> $errors
     * @param CoercionError|array<int, CoercionError> $errorOrErrors
     *
     * @return array<int, CoercionError>
     */
    protected static function add(array $errors, $errorOrErrors): array
    {
        $moreErrors = is_array($errorOrErrors)
            ? $errorOrErrors
            : [$errorOrErrors];

        return array_merge($errors, $moreErrors);
    }

    /**
     * Check if the given array is a non-empty list.
     *
     * Empty arrays are accepted as empty objects because json_decode() with associative arrays decodes {} as [].
     *
     * @param array<mixed> $value
     */
    protected static function isNonEmptyList(array $value): bool
    {
        if (array_key_first($value) !== 0) {
            return false;
        }

        $expectedKey = 0;
        foreach ($value as $key => $_) {
            if ($key !== $expectedKey) {
                return false;
            }
            ++$expectedKey;
        }

        return true;
    }
}
