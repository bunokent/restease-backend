<?php

namespace App\Http\Controllers;

use App\Http\Requests\EmployeeRequests\CreateEmployeeRequest;
use App\Services\HRService;
use Illuminate\Http\JsonResponse;

class HRController extends ApiController
{
    public function __construct(
        private readonly HRService $hrService
    ) {}

    /**
     * Create Employee
     */
    public function createEmployee(CreateEmployeeRequest $request): JsonResponse
    {
        $employeeData = $request->validated();

        $response = $this->hrService->register($employeeData);

        return $this->created($response->getMessage(), $response->getData());
    }
}
