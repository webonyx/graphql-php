<?php declare(strict_types=1);

namespace GraphQL\Tests\Language\TokenTest;

use GraphQL\Language\Token;

final class ThrowOnceToken extends Token
{
    public static bool $throw = true;

    /** @throws \RuntimeException */
    public function __serialize(): array
    {
        $data = parent::__serialize();

        if (self::$throw) {
            self::$throw = false;
            throw new \RuntimeException('Interrupted');
        }

        return $data;
    }
}
