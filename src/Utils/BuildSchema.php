<?php declare(strict_types=1);

namespace GraphQL\Utils;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Error\SyntaxError;
use GraphQL\Language\AST\DirectiveDefinitionNode;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\SchemaDefinitionNode;
use GraphQL\Language\AST\SchemaExtensionNode;
use GraphQL\Language\AST\TypeDefinitionNode;
use GraphQL\Language\AST\TypeExtensionNode;
use GraphQL\Language\Parser;
use GraphQL\Language\Source;
use GraphQL\Type\Definition\Directive;
use GraphQL\Type\Definition\NamedType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Type\SchemaConfig;
use GraphQL\Validator\DocumentValidator;

/**
 * Build instance of @see \GraphQL\Type\Schema out of schema language definition (string or parsed AST).
 *
 * See [schema definition language docs](schema-definition-language.md) for details.
 *
 * @phpstan-import-type TypeConfigDecorator from ASTDefinitionBuilder
 * @phpstan-import-type FieldConfigDecorator from ASTDefinitionBuilder
 *
 * @phpstan-type BuildSchemaOptions array{
 *   assumeValid?: bool,
 *   assumeValidSDL?: bool
 * }
 *
 * - assumeValid:
 *   When building a schema from a GraphQL service's introspection result, it might be safe to assume the schema is valid.
 *   Set to true to assume the produced schema is valid.
 *   Default: false
 *
 * - assumeValidSDL:
 *   Set to true to assume the SDL is valid.
 *   Default: false
 *
 * @see \GraphQL\Tests\Utils\BuildSchemaTest
 */
class BuildSchema
{
    protected DocumentNode $ast;

    /**
     * @var callable|null
     *
     * @phpstan-var TypeConfigDecorator|null
     */
    protected $typeConfigDecorator;

    /**
     * @var callable|null
     *
     * @phpstan-var FieldConfigDecorator|null
     */
    protected $fieldConfigDecorator;

    /**
     * @var array<string, bool>
     *
     * @phpstan-var BuildSchemaOptions
     */
    protected array $options;

    /** @var iterable<Type&NamedType> */
    protected iterable $types;

    /**
     * @param array<string, bool> $options
     * @param iterable<Type&NamedType> $types
     *
     * @phpstan-param TypeConfigDecorator|null $typeConfigDecorator
     * @phpstan-param BuildSchemaOptions $options
     */
    public function __construct(
        DocumentNode $ast,
        ?callable $typeConfigDecorator = null,
        array $options = [],
        ?callable $fieldConfigDecorator = null,
        iterable $types = []
    ) {
        $this->ast = $ast;
        $this->typeConfigDecorator = $typeConfigDecorator;
        $this->options = $options;
        $this->fieldConfigDecorator = $fieldConfigDecorator;
        $this->types = $types;
    }

    /**
     * A helper function to build a GraphQLSchema directly from a source document.
     *
     * @param DocumentNode|Source|string $source
     * @param array<string, bool> $options
     * @param iterable<Type&NamedType> $types
     *
     * @phpstan-param TypeConfigDecorator|null $typeConfigDecorator
     * @phpstan-param FieldConfigDecorator|null $fieldConfigDecorator
     * @phpstan-param BuildSchemaOptions $options
     *
     * @api
     *
     * @throws \Exception
     * @throws \ReflectionException
     * @throws Error
     * @throws InvariantViolation
     * @throws SyntaxError
     */
    public static function build(
        $source,
        ?callable $typeConfigDecorator = null,
        array $options = [],
        ?callable $fieldConfigDecorator = null,
        iterable $types = []
    ): Schema {
        $doc = $source instanceof DocumentNode
            ? $source
            : Parser::parse($source);

        return self::buildAST($doc, $typeConfigDecorator, $options, $fieldConfigDecorator, $types);
    }

    /**
     * This takes the AST of a schema from @see \GraphQL\Language\Parser::parse().
     *
     * If no schema definition is provided, then it will look for types named Query and Mutation.
     *
     * Given that AST it constructs a @see \GraphQL\Type\Schema.
     * The resulting schema has no resolve methods, so execution will use default resolvers.
     *
     * @param array<string, bool> $options
     * @param iterable<Type&NamedType> $types
     *
     * @phpstan-param TypeConfigDecorator|null $typeConfigDecorator
     * @phpstan-param FieldConfigDecorator|null $fieldConfigDecorator
     * @phpstan-param BuildSchemaOptions $options
     *
     * @api
     *
     * @throws \Exception
     * @throws \ReflectionException
     * @throws Error
     * @throws InvariantViolation
     */
    public static function buildAST(
        DocumentNode $ast,
        ?callable $typeConfigDecorator = null,
        array $options = [],
        ?callable $fieldConfigDecorator = null,
        iterable $types = []
    ): Schema {
        return (new self($ast, $typeConfigDecorator, $options, $fieldConfigDecorator, $types))->buildSchema();
    }

    /**
     * @throws \Exception
     * @throws \ReflectionException
     * @throws Error
     * @throws InvariantViolation
     */
    public function buildSchema(): Schema
    {
        if (
            ! ($this->options['assumeValid'] ?? false)
            && ! ($this->options['assumeValidSDL'] ?? false)
        ) {
            DocumentValidator::assertValidSDL($this->ast);
        }

        $schemaDef = null;

        /** @var array<int, SchemaExtensionNode> $schemaExtensions */
        $schemaExtensions = [];

        /** @var array<string, Node&TypeDefinitionNode> */
        $typeDefinitionsMap = [];

        /** @var array<string, array<int, Node&TypeExtensionNode>> $typeExtensionsMap */
        $typeExtensionsMap = [];

        /** @var array<int, DirectiveDefinitionNode> $directiveDefs */
        $directiveDefs = [];

        foreach ($this->ast->definitions as $definition) {
            switch (true) {
                case $definition instanceof SchemaDefinitionNode:
                    $schemaDef = $definition;
                    break;
                case $definition instanceof SchemaExtensionNode:
                    $schemaExtensions[] = $definition;
                    break;
                case $definition instanceof TypeDefinitionNode:
                    $name = $definition->getName()->value;
                    $typeDefinitionsMap[$name] = $definition;
                    break;
                case $definition instanceof TypeExtensionNode:
                    $name = $definition->getName()->value;
                    $typeExtensionsMap[$name][] = $definition;
                    break;
                case $definition instanceof DirectiveDefinitionNode:
                    $directiveDefs[] = $definition;
                    break;
            }
        }

        $operationTypes = $this->getOperationTypes(array_filter([$schemaDef, ...$schemaExtensions]));
        if ($schemaDef === null) {
            foreach (['query' => 'Query', 'mutation' => 'Mutation', 'subscription' => 'Subscription'] as $operation => $typeName) {
                if (isset($typeDefinitionsMap[$typeName])) {
                    $operationTypes[$operation] = $typeName;
                }
            }
        }

        /** @var array<string, Type&NamedType> $typeOverrides */
        $typeOverrides = [];
        /** @var array<string, Type&NamedType> $extraTypesMap */
        $extraTypesMap = [];
        foreach ($this->types as $type) {
            // @phpstan-ignore function.alreadyNarrowedType, instanceof.alwaysTrue (unnecessary according to types, but can happen during runtime)
            assert($type instanceof NamedType, 'Types passed to BuildSchema must be named types, got: ' . Utils::printSafe($type) . '.');
            $typeName = $type->name;
            $knownType = $typeOverrides[$typeName] ?? $extraTypesMap[$typeName] ?? $type;
            assert(
                $knownType === $type,
                "Schema must contain unique named types but contains multiple types named \"{$typeName}\" (see https://webonyx.github.io/graphql-php/type-definitions/#type-registry).",
            );

            if (isset($typeDefinitionsMap[$typeName])) {
                $typeOverrides[$typeName] = $type;
            } else {
                $extraTypesMap[$typeName] = $type;
            }
        }

        $definitionBuilder = new ASTDefinitionBuilder(
            $typeDefinitionsMap,
            $typeExtensionsMap,
            static function (string $typeName): Type {
                throw self::unknownType($typeName);
            },
            $this->typeConfigDecorator,
            $this->fieldConfigDecorator,
            $typeOverrides
        );

        $directives = array_map(
            [$definitionBuilder, 'buildDirective'],
            $directiveDefs
        );

        $directivesByName = [];
        foreach ($directives as $directive) {
            $directivesByName[$directive->name][] = $directive;
        }

        // If specified directives were not explicitly declared, add them.
        if (! isset($directivesByName['include'])) {
            $directives[] = Directive::includeDirective();
        }
        if (! isset($directivesByName['skip'])) {
            $directives[] = Directive::skipDirective();
        }
        if (! isset($directivesByName['deprecated'])) {
            $directives[] = Directive::deprecatedDirective();
        }
        if (! isset($directivesByName['specifiedBy'])) {
            $directives[] = Directive::specifiedByDirective();
        }
        if (! isset($directivesByName['oneOf'])) {
            $directives[] = Directive::oneOfDirective();
        }

        // Note: This could make early assertions to get the correctly typed values below.
        // That would throw immediately, while type system validation with validateSchema() will produce more actionable results.
        return new Schema(
            (new SchemaConfig())
                ->setDescription($schemaDef->description->value ?? null)
            // @phpstan-ignore-next-line
                ->setQuery(isset($operationTypes['query'])
                    ? $definitionBuilder->maybeBuildType($operationTypes['query'])
                    : null)
            // @phpstan-ignore-next-line
                ->setMutation(isset($operationTypes['mutation'])
                    ? $definitionBuilder->maybeBuildType($operationTypes['mutation'])
                    : null)
            // @phpstan-ignore-next-line
                ->setSubscription(isset($operationTypes['subscription'])
                    ? $definitionBuilder->maybeBuildType($operationTypes['subscription'])
                    : null)
                ->setTypeLoader(static fn (string $name): ?Type => $definitionBuilder->maybeBuildType($name)
                    ?? ($extraTypesMap[$name] ?? null))
                ->setDirectives($directives)
                ->setAstNode($schemaDef)
                ->setExtensionASTNodes($schemaExtensions)
                ->setTypes(fn (): array => array_merge(
                    array_map(
                        static fn (TypeDefinitionNode $def): Type => $definitionBuilder->buildType($def->getName()->value),
                        $typeDefinitionsMap,
                    ),
                    array_values($extraTypesMap),
                ))
        );
    }

    /**
     * @param array<SchemaDefinitionNode|SchemaExtensionNode> $nodes
     *
     * @return array<string, string>
     */
    protected function getOperationTypes(array $nodes): array
    {
        /** @var array<string, string> $operationTypes */
        $operationTypes = [];
        foreach ($nodes as $node) {
            foreach ($node->operationTypes as $operationType) {
                $operationTypes[$operationType->operation] = $operationType->type->name->value;
            }
        }

        return $operationTypes;
    }

    public static function unknownType(string $typeName): Error
    {
        return new Error("Unknown type: \"{$typeName}\".");
    }
}
