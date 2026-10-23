<?php

namespace App\Actions;

use App\Models\Employee;

class GenerateEmployeeCode
{
    public function execute(): string
    {
        do {
            $code = 'EMP-' . str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (Employee::where('code', $code)->exists());

        return $code;
    }
}
