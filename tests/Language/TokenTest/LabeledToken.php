<?php declare(strict_types=1);

namespace GraphQL\Tests\Language\TokenTest;

use GraphQL\Language\Token;

final class LabeledToken extends Token
{
    public string $label = '';

    private string $secret;

    public function setSecret(string $secret): void
    {
        $this->secret = $secret;
    }

    public function getSecret(): string
    {
        return $this->secret;
    }
}
