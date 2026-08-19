<?php

declare(strict_types=1);

namespace App\Http\Controllers\PlanManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\PlanRequests\CreateClientRequest;
use App\Http\Requests\PlanRequests\CreateInclusionRequest;
use App\Http\Requests\PlanRequests\CreatePaymentInvoiceRequest;
use App\Http\Requests\PlanRequests\CreateServicePackageRequest;
use App\Http\Requests\PlanRequests\UpdateClientRequest;
use App\Http\Requests\PlanRequests\UpdateInclusionRequest;
use App\Http\Requests\PlanRequests\UpdateServicePackageRequest;
use App\Http\Resources\ClientResource;
use App\Http\Resources\InclusionResource;
use App\Http\Resources\PaymentInvoiceResource;
use App\Http\Resources\ServicePackageResource;
use App\Models\Beneficiary;
use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\Inclusion;
use App\Models\PaymentInvoice;
use App\Models\ServicePackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class PlanController extends ApiController
{
    /**
     * ======== SERVICE PACKAGE MANAGEMENT =======
     * */
    public function index(): JsonResponse
    {
        $servicePackages = ServicePackage::all();

        return $this->ok('Service packages fetched successfully',
            ServicePackageResource::collection($servicePackages)
        );
    }

    // Create Service Package
    public function createServicePackage(CreateServicePackageRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $result = DB::transaction(function () use ($data) {
                $servicePackageData = collect($data)
                    ->except('inclusions')
                    ->toArray();

                $servicePackage = ServicePackage::create($servicePackageData);

                $inclusions = [];

                foreach ($data['inclusions'] as $inclusion) {
                    $inclusions[] = Inclusion::create([
                        ...$inclusion,
                        'service_package_id' => $servicePackage->id,
                    ]);
                }

                return [
                    'servicePackage' => $servicePackage,
                    'inclusions' => $inclusions,
                ];
            });

        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }

        return $this->created('Service Package created successfully', [
            'service_package' => new ServicePackageResource($result['servicePackage']),
            'inclusions' => InclusionResource::collection($result['inclusions']),
        ]);
    }

    // Update Service Package
    public function updateServicePackage(int $id, UpdateServicePackageRequest $request): JsonResponse
    {
        $servicePackageData = $request->validated();

        $servicePackage = ServicePackage::find($id);

        if (! $servicePackage) {
            return $this->notFound('Service Package not found');
        }

        $servicePackage->fill([
            'name' => $servicePackageData['name'] ?? $servicePackage->name,
            'description' => $servicePackageData['description'] ?? $servicePackage->description,
            'terms' => $servicePackageData['terms'] ?? $servicePackage->terms,
            'payment_frequency' => $servicePackageData['payment_frequency'] ?? $servicePackage->payment_frequency,
            'price' => $servicePackageData['price'] ?? $servicePackage->price,
            'base_price' => $servicePackageData['base_price'] ?? $servicePackage->base_price,
        ]);

        $servicePackage->save();

        return $this->ok('Service Package updated successfully');
    }

    // Update Service Package Status
    public function updateServicePackageStatus(int $id, string $status): JsonResponse
    {
        $servicePackage = ServicePackage::find($id);

        if (! $servicePackage) {
            return $this->notFound('Service Package not found');
        }

        $servicePackage->status = $status;
        $servicePackage->save();

        return $this->ok('Service Package status updated successfully');
    }

    // Update Service Package Inclusions
    public function updateInclusion(int $id, UpdateInclusionRequest $request): JsonResponse
    {
        $inclusionData = $request->validated();

        $inclusion = Inclusion::find($id);

        if (! $inclusion) {
            return $this->notFound('Inclusion not found');
        }

        $inclusion->fill([
            'name' => $inclusionData['name'] ?? $inclusion->name,
            'description' => $inclusionData['description'] ?? $inclusion->description,
        ]);

        $inclusion->save();

        return $this->ok('Inclusion updated successfully');
    }

    // Add additional Inclusion to a Service Package
    public function addInclusion(int $servicePackageId, CreateInclusionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $servicePackage = ServicePackage::find($servicePackageId);

        if (! $servicePackage) {
            return $this->notFound('Service Package not found');
        }

        $inclusion = $servicePackage->inclusions()->create($data);

        return $this->created(
            'Inclusion added successfully',
            new InclusionResource($inclusion)
        );
    }

    /**
     * ===== CLIENT DATA MANAGEMENT =====
     **/

    // Get All Clients
    public function getClients(Request $request): JsonResponse
    {
        $clients = Client::with([
            'clientPackageDetails.clientPackage.servicePackage.inclusions',
            'clientPackageDetails.beneficiaries',
        ])->get();

        return $this->ok('Clients data successfully fetched',
            ClientResource::collection($clients)
        );
    }

    // Get Client by ID
    public function getClient(int $id, Request $request): JsonResponse
    {
        $client = Client::with([
            'clientPackageDetails.clientPackage.servicePackage.inclusions',
            'clientPackageDetails.beneficiaries',
        ])->find($id);

        if (! $client) {
            return $this->notFound('Client not found');
        }

        return $this->ok('Client data successfully fetched',
            new ClientResource($client)
        );
    }

    // Get Client by Status
    public function getClientsByStatus(string $status, Request $request): JsonResponse
    {
        $clients = Client::with([
            'clientPackageDetails.clientPackage.servicePackage',
            'clientPackageDetails.beneficiaries',
        ])->where('status', $status)->get();

        return $this->ok('Clients data successfully fetched',
            ClientResource::collection($clients)
        );
    }

    // Create Client Data
    public function createClient(CreateClientRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {

            DB::beginTransaction();

            // Create client
            $client = Client::create([
                'f_name' => $data['f_name'],
                'l_name' => $data['l_name'],
                'm_name' => $data['m_name'] ?? null,
                'sex' => $data['sex'],
                'dob' => $data['dob'],
                'address' => $data['address'],
                'contact_number' => $data['contact_number'],
                'civil_status' => $data['civil_status'],
                'status' => $data['status'],
            ]);

            // Create package
            $clientPackage = ClientPackage::create([
                'service_package_id' => $data['service_package_id'],
                'quantity' => $data['quantity'],
                'status' => 'active',
            ]);

            // Create package detail
            $clientPackageDetail = ClientPackageDetail::create([
                'client_package_id' => $clientPackage->id,
                'client_id' => $client->id,
                'mode_of_payment' => $data['mode_of_payment'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
            ]);

            // Create beneficiaries
            foreach ($data['beneficiaries'] as $beneficiaryData) {

                Beneficiary::create([
                    'client_package_detail_id' => $clientPackageDetail->id,
                    'name' => $beneficiaryData['name'],
                    'beneficiary_birthdate' => $beneficiaryData['beneficiary_birthdate'],
                    'beneficiary_relationship' => $beneficiaryData['beneficiary_relationship'],
                ]);
            }

            return $this->created('Client created successfully', [
                'client' => new ClientResource(
                    $client->load([
                        'clientPackageDetails.clientPackage.servicePackage',
                        'clientPackageDetails.beneficiaries',
                    ])
                ),
            ]);

        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    // Update Client Data
    public function updateClient(int $id, UpdateClientRequest $request): JsonResponse
    {
        $clientData = $request->validated();

        $client = Client::find($id);

        if (! $client) {
            return $this->notFound('Client not found');
        }

        try {
            DB::beginTransaction();

            // Update client basic info
            $client->fill([
                'f_name' => $clientData['f_name'] ?? $client->f_name,
                'l_name' => $clientData['l_name'] ?? $client->l_name,
                'm_name' => $clientData['m_name'] ?? $client->m_name,
                'sex' => $clientData['sex'] ?? $client->sex,
                'dob' => $clientData['dob'] ?? $client->dob,
                'address' => $clientData['address'] ?? $client->address,
                'contact_number' => $clientData['contact_number'] ?? $client->contact_number,
                'civil_status' => $clientData['civil_status'] ?? $client->civil_status,
                'status' => $clientData['status'] ?? $client->status,
            ]);

            $client->save();

            // Update package if provided
            if (isset($clientData['service_package_id']) || isset($clientData['quantity']) ||
                isset($clientData['mode_of_payment']) || isset($clientData['start_date']) ||
                isset($clientData['end_date'])) {

                // Get the first active package detail or create new one
                $packageDetail = $client->clientPackageDetails()->first();

                if ($packageDetail) {
                    // Update existing package detail
                    if (isset($clientData['mode_of_payment'])) {
                        $packageDetail->mode_of_payment = $clientData['mode_of_payment'];
                    }
                    if (isset($clientData['start_date'])) {
                        $packageDetail->start_date = $clientData['start_date'];
                    }
                    if (isset($clientData['end_date'])) {
                        $packageDetail->end_date = $clientData['end_date'];
                    }
                    $packageDetail->save();

                    // Update client package
                    $clientPackage = $packageDetail->clientPackage;
                    if ($clientPackage) {
                        if (isset($clientData['service_package_id'])) {
                            $clientPackage->service_package_id = $clientData['service_package_id'];
                        }
                        if (isset($clientData['quantity'])) {
                            $clientPackage->quantity = $clientData['quantity'];
                        }
                        $clientPackage->save();
                    }
                } else {
                    // Create new package if none exists
                    $clientPackage = ClientPackage::create([
                        'service_package_id' => $clientData['service_package_id'] ?? 1,
                        'quantity' => $clientData['quantity'] ?? 1,
                        'status' => 'active',
                    ]);

                    $packageDetail = ClientPackageDetail::create([
                        'client_package_id' => $clientPackage->id,
                        'client_id' => $client->id,
                        'mode_of_payment' => $clientData['mode_of_payment'] ?? 'monthly',
                        'start_date' => $clientData['start_date'] ?? now(),
                        'end_date' => $clientData['end_date'] ?? null,
                    ]);
                }
            }

            // Update beneficiaries if provided
            if (! empty($clientData['beneficiaries'])) {
                // Get the first package detail
                $packageDetail = $client->clientPackageDetails()->first();

                if ($packageDetail) {
                    foreach ($clientData['beneficiaries'] as $beneficiaryData) {
                        if (isset($beneficiaryData['id'])) {
                            // Update existing beneficiary
                            $beneficiary = Beneficiary::find($beneficiaryData['id']);
                            if ($beneficiary && $beneficiary->client_package_detail_id === $packageDetail->id) {
                                $beneficiary->update([
                                    'name' => $beneficiaryData['name'],
                                    'beneficiary_birthdate' => $beneficiaryData['beneficiary_birthdate'],
                                    'beneficiary_relationship' => $beneficiaryData['beneficiary_relationship'],
                                ]);
                            }
                        } else {
                            // Create new beneficiary
                            Beneficiary::create([
                                'client_package_detail_id' => $packageDetail->id,
                                'name' => $beneficiaryData['name'],
                                'beneficiary_birthdate' => $beneficiaryData['beneficiary_birthdate'],
                                'beneficiary_relationship' => $beneficiaryData['beneficiary_relationship'],
                            ]);
                        }
                    }
                }
            }

            DB::commit();

            return $this->ok('Client updated successfully',
                new ClientResource(
                    $client->load([
                        'clientPackageDetails.clientPackage.servicePackage',
                        'clientPackageDetails.beneficiaries',
                    ])
                )
            );

        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    // app/Http/Controllers/PlanController.php

    public function updateClientStatus(int $id, string $status): JsonResponse
    {
        $client = Client::find($id);

        if (! $client) {
            return $this->notFound('Client not found');
        }

        // Validate status
        if (! in_array($status, ['active', 'inactive'])) {
            return $this->error('Invalid status value. Must be "active" or "inactive"');
        }

        $client->update(['status' => $status]);

        // Reload with relationships
        $client->load([
            'clientPackageDetails.clientPackage.servicePackage',
            'clientPackageDetails.beneficiaries',
        ]);

        return $this->ok('Client status updated successfully', $client);
    }

    // Delete a beneficiary
    public function deleteBeneficiary(int $id): JsonResponse
    {
        $beneficiary = Beneficiary::find($id);

        if (! $beneficiary) {
            return $this->notFound('Beneficiary not found');
        }

        $beneficiary->delete();

        return $this->ok('Beneficiary deleted successfully');
    }

    /**
     * ===== CLIENT PACKAGE MANAGEMENT =====
     **/
    public function createPaymentInvoice(int $id, CreatePaymentInvoiceRequest $request): JsonResponse
    {
        $data = $request->validated();

        $clientPackage = ClientPackage::find($id);

        if (! $clientPackage) {
            return $this->notFound('Client package not found');
        }

        $paymentInvoice = PaymentInvoice::create([
            'client_package_id' => $clientPackage->id,
            'inv_number' => 'INV-'.now()->format('YmdHis'),
            'inv_date' => $data['inv_date'],
            'due_date' => $data['due_date'] ?? null,
            'status' => $data['status'] ?? 'pending',
            'sub_total' => $data['sub_total'],
            'tax_amount' => $data['tax_amount'],
            'total_amount' => $data['total_amount'],
            'payment_method' => $data['payment_method'],
        ]);

        return $this->created('Payment invoice created successfully', [
            'payment_invoice' => new PaymentInvoiceResource($paymentInvoice),
        ]);
    }
}
