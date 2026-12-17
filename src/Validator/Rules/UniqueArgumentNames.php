<?php declare(strict_types=1);

namespace GraphQL\Validator\Rules;

use GraphQL\Error\Error;
use GraphQL\Language\AST\ArgumentNode;
use GraphQL\Language\AST\NameNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\Visitor;
use GraphQL\Language\VisitorOperation;
use GraphQL\Validator\QueryValidationContext;
use GraphQL\Validator\SDLValidationContext;
use GraphQL\Validator\ValidationContext;

/**
 * @phpstan-import-type NodeVisitor from Visitor
 * @phpstan-import-type VisitorArray from Visitor
 */
class UniqueArgumentNames extends ValidationRule
{
    /** @var array<string, list<NameNode>> */
    protected array $knownArgNames;

    /** @var array<array<string, list<NameNode>>> */
    protected array $knownArgNamesStack;

    public function getSDLVisitor(SDLValidationContext $context): array
    {
        return $this->getASTVisitor($context);
    }

    public function getVisitor(QueryValidationContext $context): array
    {
        return $this->getASTVisitor($context);
    }

    /** @phpstan-return VisitorArray */
    public function getASTVisitor(ValidationContext $context): array
    {
        $this->knownArgNames = [];
        $this->knownArgNamesStack = [];

        return [
            NodeKind::FIELD => $this->collectAndReportArgNames($context),
            NodeKind::DIRECTIVE => $this->collectAndReportArgNames($context),
            NodeKind::ARGUMENT => function (ArgumentNode $node): VisitorOperation {
                $this->knownArgNames[$node->name->value][] = $node->name;

                return Visitor::skipNode();
            },
        ];
    }

    /**
     * Collects the arguments of a field or directive and reports each duplicated argument name once, with all of its occurrences.
     *
     * @phpstan-return array<string, NodeVisitor>
     */
    protected function collectAndReportArgNames(ValidationContext $context): array
    {
        return [
            'enter' => function (): void {
                $this->knownArgNamesStack[] = $this->knownArgNames;
                $this->knownArgNames = [];
            },
            'leave' => function () use ($context): void {
                foreach ($this->knownArgNames as $argName => $nameNodes) {
                    if (count($nameNodes) > 1) {
                        $context->reportError(new Error(
                            static::duplicateArgMessage($argName),
                            $nameNodes
                        ));
                    }
                }

                $knownArgNames = array_pop($this->knownArgNamesStack);
                assert(is_array($knownArgNames), 'should not happen if the visitor works correctly');

                $this->knownArgNames = $knownArgNames;
            },
        ];
    }

    public static function duplicateArgMessage(string $argName): string
    {
        return "There can be only one argument named \"{$argName}\".";
    }
}
