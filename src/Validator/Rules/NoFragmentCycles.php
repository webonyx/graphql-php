<?php declare(strict_types=1);

namespace GraphQL\Validator\Rules;

use GraphQL\Error\Error;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\Visitor;
use GraphQL\Language\VisitorOperation;
use GraphQL\Validator\QueryValidationContext;
use GraphQL\Validator\ValidationAborted;

class NoFragmentCycles extends ValidationRule
{
    protected const MAX_CYCLE_DETAIL_LENGTH = 1000;

    /** @var array<string, bool> */
    protected array $visitedFrags;

    /** @var array<int, FragmentSpreadNode> */
    protected array $spreadPath;

    /** @var array<string, int|null> */
    protected array $spreadPathIndexByName;

    public function getVisitor(QueryValidationContext $context): array
    {
        // Tracks already visited fragments to maintain O(N) and to ensure that cycles are not redundantly reported.
        $this->visitedFrags = [];

        // Array of AST nodes used to produce meaningful errors
        $this->spreadPath = [];

        // Position in the spread path
        $this->spreadPathIndexByName = [];

        return [
            NodeKind::OPERATION_DEFINITION => static fn (): VisitorOperation => Visitor::skipNode(),
            NodeKind::FRAGMENT_DEFINITION => function (FragmentDefinitionNode $node) use ($context): VisitorOperation {
                $this->detectCycles($node, $context);

                return Visitor::skipNode();
            },
        ];
    }

    /** @throws ValidationAborted */
    protected function detectCycles(FragmentDefinitionNode $fragment, QueryValidationContext $context): void
    {
        $spreadNodes = $this->enterFragment($fragment, $context);
        if ($spreadNodes === null) {
            return;
        }

        try {
            $stack = [[$fragment->name->value, $spreadNodes, 0]];
            while ($stack !== []) {
                $top = count($stack) - 1;
                [$fragmentName, $spreadNodes, $spreadIndex] = $stack[$top];

                if (! isset($spreadNodes[$spreadIndex])) {
                    array_pop($stack);
                    if ($stack !== []) {
                        array_pop($this->spreadPath);
                    }

                    $this->spreadPathIndexByName[$fragmentName] = null;
                    continue;
                }

                $stack[$top] = [$fragmentName, $spreadNodes, $spreadIndex + 1];
                $spreadNode = $spreadNodes[$spreadIndex];
                $spreadName = $spreadNode->name->value;
                $cycleIndex = $this->spreadPathIndexByName[$spreadName] ?? null;

                $this->spreadPath[] = $spreadNode;
                if ($cycleIndex === null) {
                    $spreadFragment = $context->getFragment($spreadName);
                    $spreadFragmentSpreads = $spreadFragment === null
                        ? null
                        : $this->enterFragment($spreadFragment, $context);
                    if ($spreadFragmentSpreads !== null) {
                        $stack[] = [$spreadName, $spreadFragmentSpreads, 0];
                        continue;
                    }
                } else {
                    $this->reportCycle($spreadName, $cycleIndex, $context);
                }

                array_pop($this->spreadPath);
            }
        } finally {
            $this->spreadPath = [];
            $this->spreadPathIndexByName = [];
        }
    }

    /**
     * @throws ValidationAborted
     *
     * @return list<FragmentSpreadNode>|null
     */
    protected function enterFragment(FragmentDefinitionNode $fragment, QueryValidationContext $context): ?array
    {
        $fragmentName = $fragment->name->value;
        if (isset($this->visitedFrags[$fragmentName])) {
            return null;
        }

        $this->visitedFrags[$fragmentName] = true;

        $spreadNodes = $context->getFragmentSpreads($fragment);
        $context->spendFragmentWork(count($spreadNodes));
        if ($spreadNodes === []) {
            return null;
        }

        $this->spreadPathIndexByName[$fragmentName] = count($this->spreadPath);

        return array_values($spreadNodes);
    }

    /** @throws ValidationAborted */
    protected function reportCycle(string $spreadName, int $cycleIndex, QueryValidationContext $context): void
    {
        $context->spendFragmentWork(count($this->spreadPath) - $cycleIndex);

        $cyclePath = array_slice($this->spreadPath, $cycleIndex);
        $fragmentNames = [];
        foreach (array_slice($cyclePath, 0, -1) as $frag) {
            $fragmentNames[] = $frag->name->value;
        }

        $context->reportError(new Error(
            static::cycleErrorMessage($spreadName, $fragmentNames),
            $cyclePath
        ));
    }

    /** @param array<string> $spreadNames */
    public static function cycleErrorMessage(string $fragName, array $spreadNames = []): string
    {
        $abbreviatedFragName = static::abbreviate($fragName);
        $via = $spreadNames === []
            ? ''
            : ' via ' . static::abbreviate(implode(', ', $spreadNames));

        return "Cannot spread fragment \"{$abbreviatedFragName}\" within itself{$via}.";
    }

    protected static function abbreviate(string $text): string
    {
        return strlen($text) > static::MAX_CYCLE_DETAIL_LENGTH
            ? substr($text, 0, static::MAX_CYCLE_DETAIL_LENGTH) . '...'
            : $text;
    }
}
