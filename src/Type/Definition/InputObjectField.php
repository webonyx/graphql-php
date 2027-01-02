<?php declare(strict_types=1);

namespace GraphQL\Type\Definition;

use GraphQL\Error\InvariantViolation;
use GraphQL\Language\AST\DirectiveNode;
use GraphQL\Language\AST\InputValueDefinitionNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\ValueNode;
use GraphQL\Type\Schema;
use GraphQL\Utils\AST;
use GraphQL\Utils\Utils;

/**
 * @phpstan-type ArgumentType (Type&InputType)|callable(): (Type&InputType)
 * @phpstan-type InputObjectFieldConfig array{
 *   name: string,
 *   type: ArgumentType,
 *   defaultValue?: mixed,
 *   defaultValueNode?: ValueNode&Node,
 *   description?: string|null,
 *   deprecationReason?: string|null,
 *   directives?: array<DirectiveNode>|null,
 *   astNode?: InputValueDefinitionNode|null
 * }
 * @phpstan-type UnnamedInputObjectFieldConfig array{
 *   name?: string,
 *   type: ArgumentType,
 *   defaultValue?: mixed,
 *   defaultValueNode?: ValueNode&Node,
 *   description?: string|null,
 *   deprecationReason?: string|null,
 *   directives?: array<DirectiveNode>|null,
 *   astNode?: InputValueDefinitionNode|null
 * }
 *
 * The option `defaultValueNode` is internal.
 */
class InputObjectField
{
    public string $name;

    /** @var mixed */
    public $defaultValue;

    public ?string $description;

    public ?string $deprecationReason;

    /** @var Type&InputType */
    protected Type $type;

    public ?InputValueDefinitionNode $astNode;

    /** @phpstan-var InputObjectFieldConfig */
    public array $config;

    /** @phpstan-param InputObjectFieldConfig $config */
    public function __construct(array $config)
    {
        $this->name = $config['name'];
        $this->defaultValue = $config['defaultValue'] ?? null;
        $this->description = $config['description'] ?? null;
        $this->deprecationReason = $config['deprecationReason'] ?? null;
        // Do nothing for type, it is lazy loaded in getType()
        $this->astNode = $config['astNode'] ?? null;

        $this->config = $config;

        if ($this->defaultValue instanceof UnresolvedDefaultValue) {
            $this->defaultValue = null;
        }
    }

    /** @return Type&InputType */
    public function getType(): Type
    {
        return $this->type ??= Schema::resolveType($this->config['type']);
    }

    public function defaultValueExists(): bool
    {
        if (isset($this->config['defaultValue']) && $this->config['defaultValue'] instanceof UnresolvedDefaultValue) {
            $this->resolveDefaultValue($this->config['defaultValue']);
        }

        return array_key_exists('defaultValue', $this->config);
    }

    protected function resolveDefaultValue(UnresolvedDefaultValue $unresolvedDefaultValue): void
    {
        // Must happen before the evaluation, because an invalid default value may reference this field again
        unset($this->config['defaultValue']);

        try {
            $defaultValue = AST::valueFromAST($unresolvedDefaultValue->valueNode, $this->getType());
        } catch (\Throwable $error) {
            $this->config['defaultValue'] = $unresolvedDefaultValue;

            throw $error;
        }

        $this->config['defaultValueNode'] = $unresolvedDefaultValue->valueNode;
        if ($defaultValue !== Utils::undefined()) {
            $this->defaultValue = $defaultValue;
            $this->config['defaultValue'] = $defaultValue;
        }
    }

    public function isRequired(): bool
    {
        return $this->getType() instanceof NonNull
            && ! $this->defaultValueExists();
    }

    public function isDeprecated(): bool
    {
        return (bool) $this->deprecationReason;
    }

    /**
     * @param Type&NamedType $parentType
     *
     * @throws InvariantViolation
     */
    public function assertValid(Type $parentType): void
    {
        $error = Utils::isValidNameError($this->name);
        if ($error !== null) {
            throw new InvariantViolation("{$parentType->name}.{$this->name}: {$error->getMessage()}");
        }

        $type = Type::getNamedType($this->getType());

        if (! $type instanceof InputType) {
            $notInputType = Utils::printSafe($this->type);
            throw new InvariantViolation("{$parentType->name}.{$this->name} field type must be Input Type but got: {$notInputType}");
        }

        // @phpstan-ignore-next-line should not happen if used properly
        if (array_key_exists('resolve', $this->config)) {
            throw new InvariantViolation("{$parentType->name}.{$this->name} field has a resolve property, but Input Types cannot define resolvers.");
        }

        if ($this->isRequired() && $this->isDeprecated()) {
            throw new InvariantViolation("Required input field {$parentType->name}.{$this->name} cannot be deprecated.");
        }
    }
}
