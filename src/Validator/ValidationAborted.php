<?php declare(strict_types=1);

namespace GraphQL\Validator;

/**
 * Thrown by QueryValidationContext once validation exceeds its error or fragment work limit.
 */
class ValidationAborted extends \Exception {}
