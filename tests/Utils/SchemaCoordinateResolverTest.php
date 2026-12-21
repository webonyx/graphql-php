<?php declare(strict_types=1);

namespace GraphQL\Tests\Utils;

use GraphQL\Error\InvariantViolation;
use GraphQL\Error\SyntaxError;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Schema;
use GraphQL\Utils\BuildSchema;
use GraphQL\Utils\SchemaCoordinateResolver;
use PHPUnit\Framework\TestCase;

/**
 * @see describe('resolveSchemaCoordinate', () => {
 */
final class SchemaCoordinateResolverTest extends TestCase
{
    private Schema $schema;

    protected function setUp(): void
    {
        $this->schema = BuildSchema::build(
            <<<'GRAPHQL'
            type Query {
              searchBusiness(criteria: SearchCriteria!): [Business]
            }

            input SearchCriteria {
              name: String
              filter: SearchFilter
            }

            enum SearchFilter {
              OPEN_NOW
              DELIVERS_TAKEOUT
              VEGETARIAN_MENU
            }

            interface Node {
              id(global: Boolean): ID
            }

            type Business implements Node {
              id(global: Boolean): ID
              name: String
              email: String @private(scope: "loggedIn")
            }

            union SearchResult = Business

            directive @private(scope: String!) on FIELD_DEFINITION
            GRAPHQL
        );
    }

    /** @see it('resolves a Named Type') */
    public function testResolvesANamedType(): void
    {
        self::assertSame($this->schema->getType('Business'), $this->resolve('Business'));
        self::assertSame($this->schema->getType('String'), $this->resolve('String'));
        self::assertSame($this->schema->getType('__Type'), $this->resolve('__Type'));

        self::assertNull($this->resolve('private'));
        self::assertNull($this->resolve('Unknown'));
    }

    /** @see it('resolves a Type Field') */
    public function testResolvesATypeField(): void
    {
        $business = $this->schema->getType('Business');
        self::assertInstanceOf(ObjectType::class, $business);
        self::assertSame($business->getField('name'), $this->resolve('Business.name'));

        $node = $this->schema->getType('Node');
        self::assertInstanceOf(InterfaceType::class, $node);
        self::assertSame($node->getField('id'), $this->resolve('Node.id'));

        self::assertNull($this->resolve('Business.unknown'));

        $this->assertDoesNotResolve('Unknown.field', 'Expected "Unknown" to be defined as a type in the schema.');
        $this->assertDoesNotResolve('String.field', 'Expected "String" to be an Enum, Input Object, Object or Interface type.');
        $this->assertDoesNotResolve('SearchResult.name', 'Expected "SearchResult" to be an Enum, Input Object, Object or Interface type.');
    }

    /** @see it('resolves a Input Field') */
    public function testResolvesAnInputField(): void
    {
        $searchCriteria = $this->schema->getType('SearchCriteria');
        self::assertInstanceOf(InputObjectType::class, $searchCriteria);
        self::assertSame($searchCriteria->getField('filter'), $this->resolve('SearchCriteria.filter'));

        self::assertNull($this->resolve('SearchCriteria.unknown'));
    }

    /** @see it('resolves a Enum Value') */
    public function testResolvesAnEnumValue(): void
    {
        $searchFilter = $this->schema->getType('SearchFilter');
        self::assertInstanceOf(EnumType::class, $searchFilter);
        self::assertSame($searchFilter->getValue('OPEN_NOW'), $this->resolve('SearchFilter.OPEN_NOW'));

        self::assertNull($this->resolve('SearchFilter.UNKNOWN'));
    }

    /** @see it('resolves a Field Argument') */
    public function testResolvesAFieldArgument(): void
    {
        $query = $this->schema->getType('Query');
        self::assertInstanceOf(ObjectType::class, $query);
        self::assertSame($query->getField('searchBusiness')->getArg('criteria'), $this->resolve('Query.searchBusiness(criteria:)'));

        $node = $this->schema->getType('Node');
        self::assertInstanceOf(InterfaceType::class, $node);
        self::assertSame($node->getField('id')->getArg('global'), $this->resolve('Node.id(global:)'));

        self::assertNull($this->resolve('Business.name(unknown:)'));

        $this->assertDoesNotResolve('Unknown.field(arg:)', 'Expected "Unknown" to be defined as a type in the schema.');
        $this->assertDoesNotResolve('Business.unknown(arg:)', 'Expected "unknown" to exist as a field of type "Business" in the schema.');
        $this->assertDoesNotResolve('SearchCriteria.name(arg:)', 'Expected "SearchCriteria" to be an Object or Interface type.');
    }

    /** @see it('resolves a Directive') */
    public function testResolvesADirective(): void
    {
        self::assertSame($this->schema->getDirective('private'), $this->resolve('@private'));
        self::assertSame($this->schema->getDirective('deprecated'), $this->resolve('@deprecated'));

        self::assertNull($this->resolve('@unknown'));
        self::assertNull($this->resolve('@Business'));
    }

    /** @see it('resolves a Directive Argument') */
    public function testResolvesADirectiveArgument(): void
    {
        $private = $this->schema->getDirective('private');
        self::assertNotNull($private);
        self::assertSame($private->args[0], $this->resolve('@private(scope:)'));

        self::assertNull($this->resolve('@private(unknown:)'));

        $this->assertDoesNotResolve('@unknown(arg:)', 'Expected "unknown" to be defined as a directive in the schema.');
    }

    /**
     * @throws \JsonException
     * @throws InvariantViolation
     * @throws SyntaxError
     */
    private function resolve(string $coordinate): ?object
    {
        return SchemaCoordinateResolver::resolve($this->schema, $coordinate);
    }

    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    private function assertDoesNotResolve(string $coordinate, string $message): void
    {
        try {
            $this->resolve($coordinate);
            self::fail('Expected an invariant violation.');
        } catch (InvariantViolation $error) {
            self::assertSame($message, $error->getMessage());
        }
    }
}
