<?php declare(strict_types=1);

namespace GraphQL\Validator;

/**
 * Thrown by QueryValidationContext::reportError() once validation exceeds its error limit.
 */
class ValidationAborted extends \Exception {}
