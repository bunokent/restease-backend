<?php

namespace App\Support;

class Result
{
    public function __construct(
        private readonly bool $success,
        private readonly mixed $data,
        private readonly string $message
    ) {}

    public static function isOk(mixed $data, string $message): self
    {
        return new self(true, $data, $message);
    }

    public static function isFail(string $message, mixed $data = null): self
    {
        return new self(false, $data, $message);
    }
}
