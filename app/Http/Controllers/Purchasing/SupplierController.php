<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreateSupplierRequest;
use App\Http\Requests\Purchasing\UpdateSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class SupplierController extends ApiController
{
    public function index(): JsonResponse
    {
        $supplier = Supplier::withCount('itemDetails')->orderBy('name', 'asc')->get();

        return $this->ok('Supplier fetched successfully', SupplierResource::collection($supplier));
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid ID format');
        }

        $supplier = Supplier::find($id);

        if (! $supplier) {
            return $this->notFound('Supplier not found');
        }

        return $this->ok('Supplier fetched successfully', new SupplierResource($supplier));
    }

    public function create(CreateSupplierRequest $request): JsonResponse
    {
        $data = $request->validated();

        $phone = phone(trim($data['contact_number']), 'PH');

        $supplier = Supplier::create([
            'name' => trim($data['name']),
            'email' => trim(strtolower($data['email'])),
            'contact_person' => trim($data['contact_person']),
            'contact_number' => $phone->formatNational(),
            'address' => trim($data['address']),
            'since' => $data['since'],
        ]);

        $supplier->refresh();

        return $this->created('Supplier created successfully', new SupplierResource($supplier));
    }

    public function update(UpdateSupplierRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid id format');
        }

        $supplier = Supplier::find($id);

        if (! $supplier) {
            return $this->notFound('Supplier not found');
        }

        if (Supplier::where('name', $data['name'])->whereNot('id', $supplier->id)->exists()) {
            return $this->unprocessableEntity([
                'errors' => [
                    'name' => ['Name already exists.'],
                ],
            ]);
        }

        $email = strtolower(trim($data['email']));
        if (Supplier::where('email', $email)->whereNot('id', $supplier->id)->exists()) {
            return $this->unprocessableEntity([
                'errors' => [
                    'email' => ['Email already exists.'],
                ],
            ]);
        }

        $phone = phone(trim($data['contact_number']), 'PH');

        $queryUpdate = [
            'name' => trim($data['name']) ?? $supplier->name,
            'contact_person' => trim($data['contact_person']) ?? $supplier->contact_person,
            'contact_number' => $phone->formatNational() ?? $supplier->contact_number->formatNational(),
            'address' => trim($data['address']) ?? $supplier->address,
            'status' => $data['status'] ?? $supplier->status,
            'since' => $data['since'] ?? $supplier->since,
        ];

        if ($supplier->email !== $email) {
            $queryUpdate['email'] = $email;
        }

        $supplier->update($queryUpdate);
        $supplier->refresh();

        return $this->ok('Supplier updated successfully', new SupplierResource($supplier));
    }

    public function destroy(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid id format');
        }

        $supplier = Supplier::find($id);

        if (! $supplier) {
            return $this->notFound('Supplier does not exists.');
        }

        $supplier->delete();

        return $this->ok('Supplier deleted successfully');
    }
}
