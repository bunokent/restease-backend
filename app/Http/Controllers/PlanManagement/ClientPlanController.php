<?php

declare(strict_types=1);

namespace App\Http\Controllers\PlanManagement;

use App\Actions\GenerateToken;
use App\Actions\SendVerificationEmail;
use App\Enums\RoleName;
use App\Enums\TokenType;
use App\Http\Controllers\ApiController;
use App\Http\Requests\PlanRequests\AddPackageRequest;
use App\Http\Requests\PlanRequests\CreateClientRequest;
use App\Http\Requests\PlanRequests\CreatePaymentInvoiceRequest;
use App\Http\Requests\PlanRequests\ProcessPaymentRequest;
use App\Http\Requests\PlanRequests\UpdateClientPackageRequest;
use App\Http\Requests\PlanRequests\UpdateClientRequest;
use App\Http\Resources\ClientResource;
use App\Http\Resources\PaymentInvoiceResource;
use App\Http\Resources\ServicePackageResource;
use App\Models\Beneficiary;
use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\PaymentInvoice;
use App\Models\Role;
use App\Models\ServicePackage;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class ClientPlanController extends ApiController
{
    /**
     * ======== SERVICE PACKAGE MANAGEMENT ========
     */
    //    public function index(): JsonResponse   ## moved at ServicePackageController
    //    {
    //        try {
    //            $servicePackages = ServicePackage::with(['casket', 'inclusions'])->get();
    //
    //            return $this->ok('Service packages fetched successfully',
    //                ServicePackageResource::collection($servicePackages)
    //            );
    //        } catch (Throwable $e) {
    //            return $this->dump('Failed to fetch service packages: '.$e->getMessage());
    //        }
    //    }
    //
    //    /**
    //     * ===== CLIENT DATA MANAGEMENT =====
    //     **/

    // Get All Clients
    public function getClients(Request $request): JsonResponse
    {
        try {
            $clients = Client::with([
                'clientPackages.servicePackage.inclusions',
                'clientPackages.clientPackageDetails.beneficiaries',
                'clientPackages.clientPackageDetails.paymentInvoices',
            ])->get();

            return $this->ok('Clients data successfully fetched',
                ClientResource::collection($clients)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch clients: '.$e->getMessage());
        }
    }

    public function getClientData(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();

            if (! $user) {
                return $this->unauthorized('User not authenticated');
            }

            // Find the client associated with this user
            $client = Client::with([
                'clientPackages' => function ($query) {
                    $query->latest();
                },
                'clientPackages.servicePackage.inclusions',
                'clientPackages.clientPackageDetails.beneficiaries',
                'clientPackages.clientPackageDetails.paymentInvoices',
            ])->where('user_id', $user->id)->first();

            if (! $client) {
                return $this->notFound('Client profile not found for this user');
            }

            return $this->ok('Client data successfully fetched',
                new ClientResource($client)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch client data: '.$e->getMessage());
        }
    }

    // Get Client by ID
    public function getClient(string $id, Request $request): JsonResponse
    {
        try {
            $client = Client::with([
                'clientPackages' => function ($query) {
                    $query->latest();
                },
                'clientPackages.servicePackage.inclusions',
                'clientPackages.servicePackage.casket',
                'clientPackages.clientPackageDetails.beneficiaries',
                'clientPackages.clientPackageDetails.paymentInvoices',
            ])->find($id);

            if (! $client) {
                return $this->notFound('Client not found');
            }

            return $this->ok('Client data successfully fetched',
                new ClientResource($client)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch client: '.$e->getMessage());
        }
    }

    public function createClient(
        CreateClientRequest $request,
        GenerateToken $generateToken,
        SendVerificationEmail $sendVerificationEmail
    ): JsonResponse {
        $data = $request->validated();
        $user = null;

        try {
            $client = DB::transaction(function () use ($data, &$user) {
                // Create user account for client portal (if email provided)
                if (! empty($data['email'])) {
                    $tmpPass = Str::random(64);

                    $user = User::create([
                        'email' => $data['email'],
                        'password' => Hash::make($tmpPass),
                    ]);

                    // Attach the "client" role
                    $clientRole = Role::where('name', RoleName::Client->value)->first();

                    if ($clientRole) {
                        $user->roles()->attach($clientRole->id);
                    }
                }
                // Create client
                $client = Client::create([
                    'user_id' => $user->id ?? null,
                    'f_name' => $data['f_name'],
                    'l_name' => $data['l_name'],
                    'm_name' => $data['m_name'] ?? null,
                    'sex' => $data['sex'],
                    'dob' => $data['dob'],
                    'address' => $data['address'],
                    'contact_number' => $data['contact_number'],
                    'email' => $data['email'] ?? null,
                    'civil_status' => $data['civil_status'],
                    'status' => 'active',
                ]);

                // Create client package
                $clientPackage = ClientPackage::create([
                    'client_id' => $client->id,
                    'service_package_id' => $data['service_package_id'],
                    'quantity' => $data['quantity'],
                    'status' => 'active',
                ]);

                // Get service package details for pricing
                $servicePackage = ServicePackage::find($data['service_package_id']);
                $totalAmount = $servicePackage->price * $data['quantity'];

                $paymentAmount = $this->calculateAmountPerPayment(
                    $totalAmount,
                    $data['payment_frequency'],
                    $data['installment_term'] ?? null
                );

                $paymentEndDate = $this->calculatePaymentEndDate(
                    $data['payment_start_date'],
                    $data['payment_frequency'],
                    $data['installment_term'] ?? null
                );

                // Create client package detail
                $clientPackageDetail = ClientPackageDetail::create([
                    'client_package_id' => $clientPackage->id,
                    'installment_term' => $data['installment_term'] ?? null,
                    'total_amount' => $totalAmount,
                    'payment_amount' => $paymentAmount,
                    'payment_frequency' => $data['payment_frequency'],
                    'payment_status' => 'pending',
                    'service_status' => 'pending',
                    'service_start_date' => $data['service_start_date'] ?? null,
                    'service_end_date' => $data['service_end_date'] ?? null,
                    'payment_start_date' => $data['payment_start_date'],
                    'payment_end_date' => $paymentEndDate,
                ]);

                // Create beneficiaries if provided
                if (! empty($data['beneficiaries'])) {
                    foreach ($data['beneficiaries'] as $beneficiaryData) {
                        Beneficiary::create([
                            'client_package_detail_id' => $clientPackageDetail->id,
                            'name' => $beneficiaryData['name'],
                            'beneficiary_birthdate' => $beneficiaryData['beneficiary_birthdate'],
                            'beneficiary_relationship' => $beneficiaryData['beneficiary_relationship'],
                        ]);
                    }
                }

                return $client;
            });

            // Load relationships after transaction
            $client->load([
                'clientPackages.servicePackage.inclusions',
                'clientPackages.clientPackageDetails.beneficiaries',
                'clientPackages.clientPackageDetails.paymentInvoices',
            ]);

            // Send setup/verification email to client
            if ($user) {
                $token = $generateToken->execute($user, TokenType::Setup->value);
                $sendVerificationEmail->execute(
                    $user,
                    $token,
                    [RoleName::Client->value],
                    $client->f_name
                );
            }

            return $this->created('Client created successfully', [
                'client' => new ClientResource($client),
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to create client: '.$e->getMessage());
        }
    }

    // Update Client Data

    /**
     * Calculate amount per installment
     */
    private function calculateAmountPerPayment(float $totalAmount, string $modeOfPayment, ?int $installmentTerm): ?float
    {
        // If one_time_payment, returns $totalAmount
        if ($modeOfPayment === 'one_time_payment') {
            return $totalAmount;
        }

        // If no installment term provided, default to 1
        $term = $installmentTerm ?? 1;

        // Calculate total number of installments
        $totalInstallments = $this->calculateTotalInstallments($modeOfPayment, $term);

        // Calculate amount per installment (rounded to 2 decimal places)
        return round($totalAmount / $totalInstallments, 2);
    }

    // Update Client Status

    /**
     * Calculate total installments based on payment mode and term
     */
    private function calculateTotalInstallments(string $modeOfPayment, int $termInYears): int
    {
        return match ($modeOfPayment) {
            'monthly' => $termInYears * 12,
            'quarterly' => $termInYears * 4,
            'annually' => $termInYears,
            'one_time_payment' => 1,
            default => 1,
        };
    }

    /**
     * Calculate payment end date based on payment start date and payment terms
     */
    private function calculatePaymentEndDate(string $paymentStartDate, string $modeOfPayment, ?int $installmentTerm): string
    {
        $startDate = Carbon::parse($paymentStartDate);

        // If one_time_payment, payment ends after 1 month
        if ($modeOfPayment === 'one_time_payment') {
            return $startDate->toDateString();
        }

        // For installment payments, calculate based on term
        $term = $installmentTerm ?? 1;
        $termInMonths = match ($modeOfPayment) {
            'monthly' => $term * 12,
            'quarterly' => $term * 12,
            'annually' => $term * 12,
            default => 12,
        };

        return $startDate->addMonths($termInMonths)->toDateString();
    }

    // Update client package and beneficiaries

    public function updateClient(string $id,
        UpdateClientRequest $request,
        GenerateToken $generateToken,
        SendVerificationEmail $sendVerificationEmail
    ): JsonResponse {
        $clientData = $request->validated();
        $user = null;

        try {
            $client = DB::transaction(function () use ($id, $clientData, &$user) {
                $client = Client::find($id);

                if (! $client) {
                    throw new \Exception('Client not found');
                }

                // Case 1: Client has no user yet, but an email is now provided → create user
                if (empty($client->user_id) && ! empty($clientData['email'])) {
                    $user = User::create([
                        'email' => $clientData['email'],
                        'password' => Hash::make(Str::random(64)),
                    ]);

                    $clientRole = Role::where('name', RoleName::Client->value)->first();
                    if ($clientRole) {
                        $user->roles()->attach($clientRole->id);
                    }

                    $client->user_id = $user->id;
                }

                // Case 2: Client already has a user, and email changed → update user's email
                if (! empty($client->user_id) && ! empty($clientData['email']) && $clientData['email'] !== $client->email) {
                    $existingUser = User::find($client->user_id);
                    if ($existingUser) {
                        $existingUser->email = $clientData['email'];
                        $existingUser->save();
                    }
                }

                // Update client info
                $client->fill([
                    'f_name' => $clientData['f_name'] ?? $client->f_name,
                    'l_name' => $clientData['l_name'] ?? $client->l_name,
                    'm_name' => $clientData['m_name'] ?? $client->m_name,
                    'sex' => $clientData['sex'] ?? $client->sex,
                    'dob' => $clientData['dob'] ?? $client->dob,
                    'address' => $clientData['address'] ?? $client->address,
                    'contact_number' => $clientData['contact_number'] ?? $client->contact_number,
                    'email' => $clientData['email'] ?? $client->email,
                    'civil_status' => $clientData['civil_status'] ?? $client->civil_status,
                    'status' => $clientData['status'] ?? $client->status,
                ]);
                $client->save();

                return $client;
            });

            $client->load([
                'clientPackages.servicePackage.inclusions',
                'clientPackages.clientPackageDetails.beneficiaries',
                'clientPackages.clientPackageDetails.paymentInvoices',
            ]);

            // Send setup/verification email to client
            if ($user) {
                $token = $generateToken->execute($user, TokenType::Setup->value);
                $sendVerificationEmail->execute(
                    $user,
                    $token,
                    [RoleName::Client->value],
                    $client->f_name
                );
            }

            return $this->ok('Client updated successfully', new ClientResource($client));

        } catch (Throwable $e) {
            if ($e->getMessage() === 'Client not found') {
                return $this->notFound('Client not found');
            }

            return $this->dump('Failed to update client: '.$e->getMessage());
        }
    }

    // Update beneficiaries for a package detail

    public function updateClientStatus(string $id, string $status): JsonResponse
    {
        try {
            $client = Client::find($id);

            if (! $client) {
                return $this->notFound('Client not found');
            }

            $client->update(['status' => $status]);

            $client->load([
                'clientPackages.servicePackage.inclusions',
                'clientPackages.clientPackageDetails.beneficiaries',
                'clientPackages.clientPackageDetails.paymentInvoices',
            ]);

            return $this->ok('Client status updated successfully',
                new ClientResource($client)
            );

        } catch (Throwable $e) {
            return $this->dump('Failed to update client status: '.$e->getMessage());
        }
    }

    /**
     * ===== PAYMENT INVOICE MANAGEMENT =====
     **/

    // Create Payment Invoice (Manual by Admin)
    /**
     * ===== CLIENT PACKAGE MANAGEMENT =====
     **/
    public function addPackage(AddPackageRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        try {
            // Check if client exists
            $client = Client::find($id);
            if (! $client) {
                return $this->notFound('Client not found');
            }

            $clientPackage = DB::transaction(function () use ($data, $client) {
                // Create client package
                $clientPackage = ClientPackage::create([
                    'client_id' => $client->id,
                    'service_package_id' => $data['service_package_id'],
                    'quantity' => $data['quantity'],
                    'status' => 'active',
                ]);

                // Get service package details for pricing
                $servicePackage = ServicePackage::find($data['service_package_id']);
                $totalAmount = $servicePackage->price * $data['quantity'];

                // Calculate amount per installment
                $amountPerPayment = $this->calculateAmountPerPayment(
                    $totalAmount,
                    $data['payment_frequency'],
                    $data['installment_term'] ?? null
                );

                // Calculate payment_end_date automatically
                $paymentEndDate = $this->calculatePaymentEndDate(
                    $data['payment_start_date'],
                    $data['payment_frequency'],
                    $data['installment_term'] ?? null
                );

                // Create client package detail
                $clientPackageDetail = ClientPackageDetail::create([
                    'client_package_id' => $clientPackage->id,
                    'installment_term' => $data['installment_term'] ?? null,
                    'total_amount' => $totalAmount,
                    'payment_amount' => $amountPerPayment,
                    'payment_frequency' => $data['payment_frequency'],
                    'payment_status' => 'pending',
                    'service_status' => 'pending',
                    'service_start_date' => $data['service_start_date'] ?? null,
                    'service_end_date' => $data['service_end_date'] ?? null,
                    'payment_start_date' => $data['payment_start_date'],
                    'payment_end_date' => $paymentEndDate,
                ]);

                // Create beneficiaries if provided
                if (isset($data['beneficiaries']) && is_array($data['beneficiaries'])) {
                    foreach ($data['beneficiaries'] as $beneficiaryData) {
                        Beneficiary::create([
                            'client_package_detail_id' => $clientPackageDetail->id,
                            'name' => $beneficiaryData['name'],
                            'beneficiary_birthdate' => $beneficiaryData['beneficiary_birthdate'],
                            'beneficiary_relationship' => $beneficiaryData['beneficiary_relationship'],
                        ]);
                    }
                }

                return $clientPackage;
            });

            // Load relationships after transaction
            $clientPackage->load([
                'servicePackage.inclusions',
                'clientPackageDetails.beneficiaries',
                'clientPackageDetails.paymentInvoices',
            ]);

            return $this->created('Package added successfully', [
                'package' => $clientPackage,
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to add package: '.$e->getMessage());
        }
    }

    // Process Payment for an Invoice

    public function updateClientPackage(int $packageId, UpdateClientPackageRequest $request): JsonResponse
    {
        $packageData = $request->validated();

        try {
            $clientPackage = DB::transaction(function () use ($packageId, $packageData) {
                $clientPackage = ClientPackage::with(['client', 'servicePackage', 'clientPackageDetails.beneficiaries'])
                    ->find($packageId);

                if (! $clientPackage) {
                    return $this->dump('Client package not found');
                }

                // Update client package fields
                if (isset($packageData['service_package_id'])) {
                    $clientPackage->service_package_id = $packageData['service_package_id'];
                }
                if (isset($packageData['quantity'])) {
                    $clientPackage->quantity = $packageData['quantity'];
                }
                if (isset($packageData['package_status'])) {
                    $clientPackage->status = $packageData['package_status'];
                }
                $clientPackage->save();

                // Update package detail
                $packageDetail = $clientPackage->clientPackageDetails()->first();
                if ($packageDetail) {
                    $needsRecalculation = false;

                    // Update mode of payment if provided
                    if (isset($packageData['payment_frequency'])) {
                        $packageDetail->payment_frequency = $packageData['payment_frequency'];
                        $needsRecalculation = true;
                    }

                    // Update installment term if provided
                    if (array_key_exists('installment_term', $packageData)) {
                        $packageDetail->installment_term = $packageData['installment_term'];
                        $needsRecalculation = true;
                    }

                    // Update payment start date if provided
                    if (isset($packageData['payment_start_date'])) {
                        $packageDetail->payment_start_date = $packageData['payment_start_date'];
                        $needsRecalculation = true;
                    }

                    // Recalculate total amount if quantity or service package changed
                    if (isset($packageData['quantity']) || isset($packageData['service_package_id'])) {
                        $servicePackage = ServicePackage::find($clientPackage->service_package_id);
                        $totalAmount = $servicePackage->price * $clientPackage->quantity;
                        $packageDetail->total_amount = $totalAmount;
                        $needsRecalculation = true;
                    }

                    // Recalculate payment_amount if needed
                    if ($needsRecalculation) {
                        $packageDetail->payment_amount = $this->calculateAmountPerPayment(
                            $packageDetail->total_amount,
                            $packageDetail->payment_frequency,
                            $packageDetail->installment_term
                        );

                        // Recalculate payment_end_date
                        $paymentEndDate = $this->calculatePaymentEndDate(
                            $packageDetail->payment_start_date,
                            $packageDetail->payment_frequency,
                            $packageDetail->installment_term
                        );
                        if ($paymentEndDate) {
                            $packageDetail->payment_end_date = $paymentEndDate;
                        }
                    }

                    $packageDetail->save();

                    // Update beneficiaries if provided
                    if (isset($packageData['beneficiaries'])) {
                        $this->updateBeneficiaries($packageDetail, $packageData['beneficiaries']);
                    }
                }

                return $clientPackage;
            });

            // Load relationships for response
            $clientPackage->load([
                'client',
                'servicePackage.inclusions',
                'clientPackageDetails.beneficiaries',
                'clientPackageDetails.paymentInvoices',
            ]);

            return $this->ok('Client package updated successfully', $clientPackage);

        } catch (Throwable $e) {
            if ($e->getMessage() === 'Client package not found') {
                return $this->notFound('Client package not found');
            }

            return $this->dump('Failed to update client package: '.$e->getMessage());
        }
    }

    // Get Payment Invoices for a Client Package Detail

    private function updateBeneficiaries($packageDetail, array $beneficiariesData): void
    {
        // Get existing beneficiary IDs
        $existingBeneficiaryIds = $packageDetail->beneficiaries()
            ->pluck('id')
            ->toArray();

        // Track which beneficiaries are being updated
        $updatedBeneficiaryIds = [];

        foreach ($beneficiariesData as $beneficiaryData) {
            if (! empty($beneficiaryData['id'])) {
                // Update existing beneficiary
                $beneficiary = Beneficiary::find($beneficiaryData['id']);
                if ($beneficiary && $beneficiary->client_package_detail_id === $packageDetail->id) {
                    $beneficiary->update([
                        'name' => $beneficiaryData['name'],
                        'beneficiary_birthdate' => $beneficiaryData['beneficiary_birthdate'],
                        'beneficiary_relationship' => $beneficiaryData['beneficiary_relationship'],
                    ]);
                    $updatedBeneficiaryIds[] = $beneficiary->id;
                }
            } else {
                // Create new beneficiary
                $beneficiary = Beneficiary::create([
                    'client_package_detail_id' => $packageDetail->id,
                    'name' => $beneficiaryData['name'],
                    'beneficiary_birthdate' => $beneficiaryData['beneficiary_birthdate'],
                    'beneficiary_relationship' => $beneficiaryData['beneficiary_relationship'],
                ]);
                $updatedBeneficiaryIds[] = $beneficiary->id;
            }
        }

        // Delete beneficiaries that were removed
        $beneficiariesToDelete = array_diff($existingBeneficiaryIds, $updatedBeneficiaryIds);
        if (! empty($beneficiariesToDelete)) {
            Beneficiary::whereIn('id', $beneficiariesToDelete)
                ->where('client_package_detail_id', $packageDetail->id)
                ->delete();
        }
    }

    // Get Overdue Invoices

    public function createPaymentInvoice(CreatePaymentInvoiceRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $invoice = DB::transaction(function () use ($data) {
                // Get the client package detail with all needed data
                $detail = ClientPackageDetail::with(['clientPackage', 'paymentInvoices'])
                    ->find($data['client_package_detail_id']);

                if (! $detail) {
                    throw new \Exception('Client package detail not found');
                }

                // Check if package is already fully paid
                $totalPaid = $detail->paymentInvoices()->sum('amount_paid');
                if ($totalPaid >= $detail->total_amount) {
                    throw new \Exception('This package is already fully paid');
                }

                // Get amount per installment from the detail
                $amountPerPayment = $detail->payment_amount;

                // If payment_amount is null (one_time_payment), use total_amount
                if (is_null($amountPerPayment)) {
                    $amountPerInstallment = $detail->total_amount;
                }

                // Calculate remaining balance
                $remainingBalance = $detail->total_amount - $totalPaid;

                // Determine the amount due for this invoice (min of payment_amount or remaining balance)
                $amountDue = min($amountPerPayment, $remainingBalance);

                // Auto-calculate installment number (count existing invoices + 1)
                $installmentNumber = PaymentInvoice::where('client_package_detail_id', $data['client_package_detail_id'])->count() + 1;

                // Generate invoice number
                $invNumber = sprintf('INV-%s-%04d', now()->format('Ymd'), PaymentInvoice::count() + 1);

                // Create the invoice with amount_due = payment_amount
                $invoice = PaymentInvoice::create([
                    'client_package_detail_id' => $data['client_package_detail_id'],
                    'inv_number' => $invNumber,
                    'installment_number' => $installmentNumber,
                    'amount_due' => $amountDue,
                    'amount_paid' => 0, // Start with 0, payment will be processed separately
                    'status' => 'pending',
                    'payment_method' => 'cash',
                    'reference_number' => $data['reference_number'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]);

                return $invoice;
            });

            return $this->created('Invoice created successfully. Please process the payment.', [
                'payment_invoice' => new PaymentInvoiceResource($invoice->load('clientPackageDetail')),
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to create invoice: '.$e->getMessage());
        }
    }

    // Get Invoice Summary for Client

    public function processPayment(int $id, ProcessPaymentRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $invoice = PaymentInvoice::with('clientPackageDetail')->find($id);

            if (! $invoice) {
                return $this->notFound('Payment invoice not found');
            }

            if ($invoice->status === 'paid') {
                return $this->badRequest('This invoice is already paid');
            }

            if ($invoice->status === 'cancelled') {
                return $this->badRequest('This invoice is cancelled');
            }

            $amountPaid = $data['amount_paid'];
            $newAmountPaid = $invoice->amount_paid + $amountPaid;

            DB::transaction(function () use ($invoice, $newAmountPaid, $data) {
                // Update invoice
                $invoice->amount_paid = $newAmountPaid;

                if ($newAmountPaid >= $invoice->amount_due) {
                    $invoice->status = 'paid';
                }

                $invoice->payment_method = $data['payment_method'];
                $invoice->reference_number = $data['reference_number'] ?? null;
                $invoice->notes = $data['notes'] ?? null;
                $invoice->save();

                // Update client package detail payment status
                $this->updatePaymentStatus($invoice->clientPackageDetail);
            });

            return $this->ok('Payment processed successfully', [
                'payment_invoice' => new PaymentInvoiceResource($invoice->fresh()),
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to process payment: '.$e->getMessage());
        }
    }

    /**
     * ===== HELPER METHODS =====
     **/

    /**
     *  Update payment status based on total paid
     */
    private function updatePaymentStatus(ClientPackageDetail $detail): void
    {
        $totalPaid = $detail->paymentInvoices()->sum('amount_paid');
        $totalDue = $detail->total_amount;

        // 1. Update the detail's payment status
        if ($totalPaid >= $totalDue) {
            $detail->payment_status = 'fully_paid';
        } elseif ($totalPaid > 0) {
            $detail->payment_status = 'partial';
        } else {
            $detail->payment_status = 'pending';
        }
        $detail->save();

        // 2. If fully paid, flip the parent package status to ready_for_use
        if ($detail->payment_status === 'fully_paid') {
            $package = $detail->clientPackage;   // requires the relation
            if ($package && $package->status === 'active') {
                $package->status = 'ready_for_use';
                $package->save();
            }
        }
    }

    public function getPaymentInvoices(int $clientPackageDetailId): JsonResponse
    {
        try {
            $invoices = PaymentInvoice::where('client_package_detail_id', $clientPackageDetailId)
                ->orderBy('installment_number')
                ->get();

            return $this->ok('Payment invoices fetched successfully',
                PaymentInvoiceResource::collection($invoices)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch payment invoices: '.$e->getMessage());
        }
    }

    public function getOverdueInvoices(Request $request): JsonResponse
    {
        try {
            $invoices = PaymentInvoice::with('clientPackageDetail.clientPackage.client')
                ->where('status', 'pending')
                ->where('amount_paid', '<', DB::raw('amount_due'))
                ->get()
                ->filter(function ($invoice) {
                    return $invoice->isOverdue();
                })
                ->values();

            return $this->ok('Overdue invoices fetched successfully', [
                'total_overdue' => $invoices->count(),
                'invoices' => PaymentInvoiceResource::collection($invoices),
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to fetch overdue invoices: '.$e->getMessage());
        }
    }

    public function getInvoiceSummary(int $clientId): JsonResponse
    {
        try {
            $client = Client::find($clientId);
            if (! $client) {
                return $this->notFound('Client not found');
            }

            $summary = DB::table('payment_invoices')
                ->join('client_package_details', 'payment_invoices.client_package_detail_id', '=', 'client_package_details.id')
                ->join('client_packages', 'client_package_details.client_package_id', '=', 'client_packages.id')
                ->where('client_packages.client_id', $clientId)
                ->select(
                    DB::raw('COUNT(*) as total_invoices'),
                    DB::raw('SUM(amount_due) as total_due'),
                    DB::raw('SUM(amount_paid) as total_paid'),
                    DB::raw('SUM(amount_due - amount_paid) as remaining_balance'),
                    DB::raw('COUNT(CASE WHEN status = "pending" THEN 1 END) as pending_count'),
                    DB::raw('COUNT(CASE WHEN status = "paid" THEN 1 END) as paid_count'),
                    DB::raw('COUNT(CASE WHEN status = "overdue" THEN 1 END) as overdue_count'),
                    DB::raw('COUNT(CASE WHEN status = "cancelled" THEN 1 END) as cancelled_count')
                )
                ->first();

            return $this->ok('Invoice summary fetched successfully', [
                'summary' => [
                    'total_invoices' => (int) $summary->total_invoices,
                    'total_due' => number_format($summary->total_due ?? 0, 2),
                    'total_paid' => number_format($summary->total_paid ?? 0, 2),
                    'remaining_balance' => number_format($summary->remaining_balance ?? 0, 2),
                    'pending_count' => (int) $summary->pending_count,
                    'paid_count' => (int) $summary->paid_count,
                    'overdue_count' => (int) $summary->overdue_count,
                    'cancelled_count' => (int) $summary->cancelled_count,
                ],
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to fetch invoice summary: '.$e->getMessage());
        }
    }
}
