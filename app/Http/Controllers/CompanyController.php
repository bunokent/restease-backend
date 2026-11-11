<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class CompanyController extends ApiController
{
    /**
     * Public endpoint — fetch company info for landing page.
     * No authentication required.
     */
    public function show()
    {
        $company = Company::first();

        if (! $company) {
            return response()->json([
                'message' => 'Company information not configured.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'data' => $company,
        ]);
    }

    /**
     * Admin/frontdesk-only update company info.
     */
    public function update(Request $request)
    {
        $company = Company::first();

        if (! $company) {
            return response()->json([
                'message' => 'Company record not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        $validator = Validator::make($request->all(), [
            'company_name' => ['sometimes', 'string', 'max:255'],
            'logo_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'vision' => ['sometimes', 'string', 'max:1000'],
            'mission' => ['sometimes', 'string', 'max:1000'],
            'address' => ['sometimes', 'string', 'max:255'],
            'phone_number' => ['sometimes', 'string', 'max:50'],
            'email' => ['sometimes', 'email', 'max:255', 'unique:company,email,'.$company->id],
            'office_hours' => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergency_support_number' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $company->update($validator->validated());

        return response()->json([
            'message' => 'Company information updated successfully.',
            'data' => $company->fresh(),
        ]);
    }
}
