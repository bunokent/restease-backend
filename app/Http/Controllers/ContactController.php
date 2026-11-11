<?php

namespace App\Http\Controllers;

use App\Mail\ContactMail;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class ContactController extends ApiController
{
    /**
     * Public contact form submission — no authentication required.
     *
     * Expects: name, email, phone (optional), message
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'message' => ['required', 'string', 'max:4000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $company = Company::first();

        if (! $company) {
            return response()->json([
                'message' => 'Company contact information is not configured.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        try {
            Mail::to($company->email)->send(new ContactMail(
                name: $request->name,
                email: $request->email,
                phone: $request->phone,
                messageText: $request->message,
                companyName: $company->company_name,
            ));
        } catch (\Throwable $e) {
            Log::error('Contact form mail failed: '.$e->getMessage());

            return response()->json([
                'message' => 'Failed to send message: '.$e->getMessage(),
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'message' => 'Message sent successfully. We will get back to you soon.',
        ], Response::HTTP_CREATED);
    }
}
