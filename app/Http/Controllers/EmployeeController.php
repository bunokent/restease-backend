<?php

namespace App\Http\Controllers;

use App\Http\Requests\EmployeeRequests\CreateEmployeeRequest;
use App\Services\EmployeeService;
use Illuminate\Http\JsonResponse;

class EmployeeController extends ApiController
{
    public function __construct(
        private readonly EmployeeService $empService
    ) {}

    public function createEmployee(CreateEmployeeRequest $request): JsonResponse
    {
        $employeeData = $request->validated();

        $response = $this->empService->register($employeeData);

        return $this->created($response->getMessage(), $response->getData());
    }
}
