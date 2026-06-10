<?php

namespace App\Support;

class Result
{
    public function __construct(
        private readonly bool $success,
        private readonly mixed $data,
        private readonly ?string $message
    ) {}

    public static function isOk(?string $message = null, mixed $data = null): self
    {
        return new self(true, $data, $message);
    }

    public static function isFail(?string $message = null, mixed $data = null): self
    {
        return new self(false, $data, $message);
    }

    public function getSuccess(): bool
    {
        return $this->success;
    }

    public function getData(): mixed
    {
        return $this->data;
    }

    public function getMessage(): string
    {
        return $this->message;
    }
}
