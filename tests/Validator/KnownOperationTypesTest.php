<?php declare(strict_types=1);

namespace GraphQL\Tests\Validator;

use GraphQL\Type\Schema;
use GraphQL\Utils\BuildSchema;
use GraphQL\Validator\Rules\KnownOperationTypes;

final class KnownOperationTypesTest extends ValidatorTestCase
{
    /** @see it('mixture of known and unknown operations') */
    public function testMixtureOfKnownAndUnknownOperations(): void
    {
        $this->expectInvalid(
            BuildSchema::build('type Query { field: String }'),
            null,
            <<<'GRAPHQL'
            query Read { field }
            mutation Write { field }
            subscription Watch { field }
            GRAPHQL,
            [
                [
                    'message' => 'The mutation operation is not supported by the schema.',
                    'locations' => [['line' => 2, 'column' => 1]],
                ],
                [
                    'message' => 'The subscription operation is not supported by the schema.',
                    'locations' => [['line' => 3, 'column' => 1]],
                ],
            ]
        );
    }

    public function testMissingQueryRoot(): void
    {
        $this->expectFailsRuleWithSchema(
            new Schema(['assumeValid' => true]),
            new KnownOperationTypes(),
            '{ field }',
            [[
                'message' => 'The query operation is not supported by the schema.',
                'locations' => [['line' => 1, 'column' => 1]],
            ]]
        );
    }

    public function testSupportedMutationsAndSubscriptions(): void
    {
        $this->expectPassesRuleWithSchema(
            BuildSchema::build('type Query { field: String } type Mutation { field: String } type Subscription { field: String }'),
            new KnownOperationTypes(),
            'mutation Write { field } subscription Watch { field }'
        );
    }
}
