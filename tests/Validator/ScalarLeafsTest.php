<?php declare(strict_types=1);

namespace GraphQL\Tests\Validator;

use GraphQL\Error\FormattedError;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\NodeList;
use GraphQL\Language\Parser;
use GraphQL\Language\SourceLocation;
use GraphQL\Language\Visitor;
use GraphQL\Tests\ErrorHelper;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\ScalarLeafs;
use GraphQL\Validator\Rules\ValidationRule;

/**
 * @phpstan-import-type ErrorArray from ErrorHelper
 */
final class ScalarLeafsTest extends ValidatorTestCase
{
    // Validate: Scalar leafs

    /** @see it('valid scalar selection') */
    public function testValidScalarSelection(): void
    {
        $this->expectPassesRule(
            new ScalarLeafs(),
            '
      fragment scalarSelection on Dog {
        barks
      }
        '
        );
    }

    /** @see it('object type missing selection') */
    public function testObjectTypeMissingSelection(): void
    {
        $this->expectFailsRule(
            new ScalarLeafs(),
            '
      query directQueryOnObjectWithoutSubFields {
        human
      }
        ',
            [$this->missingObjSubselection('human', 'Human', 3, 9)]
        );
    }

    /** @phpstan-return ErrorArray */
    private function missingObjSubselection(string $field, string $type, int $line, int $column): array
    {
        return ErrorHelper::create(
            ScalarLeafs::requiredSubselectionMessage($field, $type),
            [new SourceLocation($line, $column)]
        );
    }

    /** @see it('interface type missing selection') */
    public function testInterfaceTypeMissingSelection(): void
    {
        $this->expectFailsRule(
            new ScalarLeafs(),
            '
      {
        human { pets }
      }
        ',
            [$this->missingObjSubselection('pets', '[Pet]', 3, 17)]
        );
    }

    /** @see it('valid scalar selection with args') */
    public function testValidScalarSelectionWithArgs(): void
    {
        $this->expectPassesRule(
            new ScalarLeafs(),
            '
      fragment scalarSelectionWithArgs on Dog {
        doesKnowCommand(dogCommand: SIT)
      }
        '
        );
    }

    /** @see it('scalar selection not allowed on Boolean') */
    public function testScalarSelectionNotAllowedOnBoolean(): void
    {
        $this->expectFailsRule(
            new ScalarLeafs(),
            '
      fragment scalarSelectionsNotAllowedOnBoolean on Dog {
        barks { sinceWhen }
      }
        ',
            [$this->noScalarSubselection('barks', 'Boolean', 3, 15)]
        );
    }

    /** @phpstan-return ErrorArray */
    private function noScalarSubselection(string $field, string $type, int $line, int $column): array
    {
        return ErrorHelper::create(
            ScalarLeafs::noSubselectionAllowedMessage($field, $type),
            [new SourceLocation($line, $column)]
        );
    }

    /** @see it('scalar selection not allowed on Enum') */
    public function testScalarSelectionNotAllowedOnEnum(): void
    {
        $this->expectFailsRule(
            new ScalarLeafs(),
            '
      fragment scalarSelectionsNotAllowedOnEnum on Cat {
        furColor { inHexdec }
      }
        ',
            [$this->noScalarSubselection('furColor', 'FurColor', 3, 18)]
        );
    }

    /** @see it('scalar selection not allowed with args') */
    public function testScalarSelectionNotAllowedWithArgs(): void
    {
        $this->expectFailsRule(
            new ScalarLeafs(),
            '
      fragment scalarSelectionsNotAllowedWithArgs on Dog {
        doesKnowCommand(dogCommand: SIT) { sinceWhen }
      }
        ',
            [$this->noScalarSubselection('doesKnowCommand', 'Boolean', 3, 42)]
        );
    }

    /** @see it('Scalar selection not allowed with directives') */
    public function testScalarSelectionNotAllowedWithDirectives(): void
    {
        $this->expectFailsRule(
            new ScalarLeafs(),
            '
      fragment scalarSelectionsNotAllowedWithDirectives on Dog {
        name @include(if: true) { isAlsoHumanName }
      }
        ',
            [$this->noScalarSubselection('name', 'String', 3, 33)]
        );
    }

    /** @see it('Scalar selection not allowed with directives and args') */
    public function testScalarSelectionNotAllowedWithDirectivesAndArgs(): void
    {
        $this->expectFailsRule(
            new ScalarLeafs(),
            '
      fragment scalarSelectionsNotAllowedWithDirectivesAndArgs on Dog {
        doesKnowCommand(dogCommand: SIT) @include(if: true) { sinceWhen }
      }
        ',
            [$this->noScalarSubselection('doesKnowCommand', 'Boolean', 3, 61)]
        );
    }

    public function testObjectTypeWithEmptySelection(): void
    {
        $document = Parser::parse('
      query directQueryOnObjectWithEmptySubFields {
        human { name }
      }
        ');
        self::emptySelectionSetOfField($document, 'human');

        $this->expectFailsRuleOnDocument(
            new ScalarLeafs(),
            $document,
            [$this->missingObjSubselection('human', 'Human', 3, 9)]
        );
    }

    public function testInterfaceTypeWithEmptySelection(): void
    {
        $document = Parser::parse('
      {
        human { pets { name } }
      }
        ');
        self::emptySelectionSetOfField($document, 'pets');

        $this->expectFailsRuleOnDocument(
            new ScalarLeafs(),
            $document,
            [$this->missingObjSubselection('pets', '[Pet]', 3, 17)]
        );
    }

    public function testScalarSelectionWithEmptySelectionNotAllowedOnBoolean(): void
    {
        $document = Parser::parse('
      {
        dog { barks { sinceWhen } }
      }
        ');
        self::emptySelectionSetOfField($document, 'barks');

        $this->expectFailsRuleOnDocument(
            new ScalarLeafs(),
            $document,
            [$this->noScalarSubselection('barks', 'Boolean', 3, 21)]
        );
    }

    /**
     * Empties the selection set of the first field with the given name.
     *
     * The parser rejects empty selection sets, so they can only occur in programmatically edited ASTs.
     *
     * @throws \Exception
     */
    private static function emptySelectionSetOfField(DocumentNode $document, string $fieldName): void
    {
        $emptied = false;
        Visitor::visit($document, [
            NodeKind::FIELD => static function (FieldNode $node) use ($fieldName, &$emptied): void {
                if ($emptied || $node->name->value !== $fieldName) {
                    return;
                }

                $emptied = true;
                self::assertNotNull($node->selectionSet);
                $node->selectionSet->selections = new NodeList([]);
            },
        ]);

        self::assertTrue($emptied, "Field \"{$fieldName}\" not found");
    }

    /**
     * @param array<int, array<string, mixed>> $expectedErrors
     *
     * @throws \Exception
     * @throws \JsonException
     * @throws \ReflectionException
     */
    private function expectFailsRuleOnDocument(ValidationRule $rule, DocumentNode $document, array $expectedErrors): void
    {
        $errors = DocumentValidator::validate(self::getTestSchema(), $document, [$rule]);

        self::assertNotEmpty($errors, 'GraphQL should not validate');
        self::assertEquals($expectedErrors, array_map([FormattedError::class, 'createFromException'], $errors));
    }
}
