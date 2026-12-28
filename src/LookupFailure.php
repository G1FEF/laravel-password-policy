<?php

namespace G1FEF\PasswordPolicy;

/** @internal Only carry safe diagnostics, never a request, response body or exception. */
final readonly class LookupFailure
{
    public function __construct(public string $reason, public ?int $httpStatus = null) {}
}
