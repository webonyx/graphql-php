<?php declare(strict_types=1);

namespace GraphQL\Utils;

use GraphQL\Error\InvariantViolation;
use GraphQL\Error\SyntaxError;
use GraphQL\Language\AST\ArgumentCoordinateNode;
use GraphQL\Language\AST\DirectiveArgumentCoordinateNode;
use GraphQL\Language\AST\DirectiveCoordinateNode;
use GraphQL\Language\AST\MemberCoordinateNode;
use GraphQL\Language\AST\SchemaCoordinateNode;
use GraphQL\Language\AST\TypeCoordinateNode;
use GraphQL\Language\Parser;
use GraphQL\Language\Source;
use GraphQL\Type\Definition\Argument;
use GraphQL\Type\Definition\Directive;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\EnumValueDefinition;
use GraphQL\Type\Definition\FieldDefinition;
use GraphQL\Type\Definition\HasFieldsType;
use GraphQL\Type\Definition\InputObjectField;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;

/**
 * Finds the element of a schema that a schema coordinate refers to.
 *
 * Schema coordinates are a standard notation for tools, docs and logs to refer to the elements of a schema:
 *
 * | Coordinate              | Resolves to                                                                                       |
 * | ----------------------- | ------------------------------------------------------------------------------------------------- |
 * | `Type`                  | GraphQL\Type\Definition\Type                                                                      |
 * | `Type.field`            | GraphQL\Type\Definition\FieldDefinition, or GraphQL\Type\Definition\InputObjectField of an input |
 * | `Enum.VALUE`            | GraphQL\Type\Definition\EnumValueDefinition                                                       |
 * | `Type.field(argument:)` | GraphQL\Type\Definition\Argument                                                                  |
 * | `@directive`            | GraphQL\Type\Definition\Directive                                                                 |
 * | `@directive(argument:)` | GraphQL\Type\Definition\Argument                                                                  |
 *
 * ```php
 * $field = GraphQL\Utils\SchemaCoordinateResolver::resolve($schema, 'User.name');
 * ```
 *
 * @see https://spec.graphql.org/September2025/#sec-Schema-Coordinates
 * @see \GraphQL\Tests\Utils\SchemaCoordinateResolverTest
 */
class SchemaCoordinateResolver
{
    /**
     * Resolves a schema coordinate such as `Type.field(argument:)`.
     *
     * Returns `null` if the element itself does not exist.
     * Throws if an element that contains it does not exist or can not contain it.
     *
     * @param Source|string $coordinate
     *
     * @throws \JsonException
     * @throws InvariantViolation
     * @throws SyntaxError
     *
     * @return (Type&\GraphQL\Type\Definition\NamedType)|FieldDefinition|InputObjectField|EnumValueDefinition|Argument|Directive|null
     *
     * @api
     */
    public static function resolve(Schema $schema, $coordinate): ?object
    {
        return static::resolveAST($schema, Parser::parseSchemaCoordinate($coordinate));
    }

    /**
     * Resolves a schema coordinate parsed with `GraphQL\Language\Parser::parseSchemaCoordinate()`.
     *
     * Returns `null` if the element itself does not exist.
     * Throws if an element that contains it does not exist or can not contain it.
     *
     * @throws InvariantViolation
     *
     * @return (Type&\GraphQL\Type\Definition\NamedType)|FieldDefinition|InputObjectField|EnumValueDefinition|Argument|Directive|null
     *
     * @api
     */
    public static function resolveAST(Schema $schema, SchemaCoordinateNode $coordinate): ?object
    {
        switch (true) {
            case $coordinate instanceof TypeCoordinateNode:
                return $schema->getType($coordinate->name->value);

            case $coordinate instanceof MemberCoordinateNode:
                return static::resolveMember($schema, $coordinate);

            case $coordinate instanceof ArgumentCoordinateNode:
                return static::resolveFieldArgument($schema, $coordinate);

            case $coordinate instanceof DirectiveCoordinateNode:
                return $schema->getDirective($coordinate->name->value);

            case $coordinate instanceof DirectiveArgumentCoordinateNode:
                return static::resolveDirectiveArgument($schema, $coordinate);
        }

        $coordinateClass = get_class($coordinate);
        throw new InvariantViolation("Unexpected schema coordinate: {$coordinateClass}.");
    }

    /**
     * @throws InvariantViolation
     *
     * @return FieldDefinition|InputObjectField|EnumValueDefinition|null
     */
    protected static function resolveMember(Schema $schema, MemberCoordinateNode $coordinate): ?object
    {
        $typeName = $coordinate->name->value;
        $type = static::getContainingType($schema, $typeName);
        $memberName = $coordinate->memberName->value;

        if ($type instanceof EnumType) {
            return $type->getValue($memberName);
        }

        if ($type instanceof InputObjectType || $type instanceof HasFieldsType) {
            return $type->findField($memberName);
        }

        throw new InvariantViolation("Expected \"{$typeName}\" to be an Enum, Input Object, Object or Interface type.");
    }

    /** @throws InvariantViolation */
    protected static function resolveFieldArgument(Schema $schema, ArgumentCoordinateNode $coordinate): ?Argument
    {
        $typeName = $coordinate->name->value;
        $type = static::getContainingType($schema, $typeName);
        if (! $type instanceof HasFieldsType) {
            throw new InvariantViolation("Expected \"{$typeName}\" to be an Object or Interface type.");
        }

        $fieldName = $coordinate->fieldName->value;
        $field = $type->findField($fieldName);
        if ($field === null) {
            throw new InvariantViolation("Expected \"{$fieldName}\" to exist as a field of type \"{$typeName}\" in the schema.");
        }

        return $field->getArg($coordinate->argumentName->value);
    }

    /** @throws InvariantViolation */
    protected static function resolveDirectiveArgument(Schema $schema, DirectiveArgumentCoordinateNode $coordinate): ?Argument
    {
        $directiveName = $coordinate->name->value;
        $directive = $schema->getDirective($directiveName);
        if ($directive === null) {
            throw new InvariantViolation("Expected \"{$directiveName}\" to be defined as a directive in the schema.");
        }

        foreach ($directive->args as $argument) {
            if ($argument->name === $coordinate->argumentName->value) {
                return $argument;
            }
        }

        return null;
    }

    /** @throws InvariantViolation */
    protected static function getContainingType(Schema $schema, string $typeName): Type
    {
        $type = $schema->getType($typeName);
        if ($type === null) {
            throw new InvariantViolation("Expected \"{$typeName}\" to be defined as a type in the schema.");
        }

        return $type;
    }
}
