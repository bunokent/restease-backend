<?php

namespace App\Exceptions;

use Exception;

class CustomValidationException extends Exception
{
    public function __construct(protected $field, protected $errorMessage, $message = 'The given data was invalid.')
    {
        parent::__construct($message);
    }

    public function getField()
    {
        return $this->field;
    }

    public function getErrorMessage()
    {
        return $this->errorMessage;
    }
}
