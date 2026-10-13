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
use App\Http\Requests\PlanRequests\TransferPackageRequest;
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
use Barryvdh\DomPDF\Facade\Pdf;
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
    public function index(): JsonResponse   // # moved at ServicePackageController
    {
        try {
            $servicePackages = ServicePackage::with(['casket', 'inclusions'])->get();

            return $this->ok('Service packages fetched successfully',
                ServicePackageResource::collection($servicePackages)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch service packages: '.$e->getMessage());
        }
    }

    /**
     * ===== CLIENT DATA MANAGEMENT =====
     **/

    // Get All Clients
    public function getClients(Request $request): JsonResponse
    {
        try {
            $search = $request->query('search', '');
            $status = $request->query('status', 'all');

            $query = Client::with([
                'clientPackages.servicePackage.inclusions',
                'clientPackages.clientPackageDetails.beneficiary',
                'clientPackages.clientPackageDetails.paymentInvoices',
            ]);

            // Search (name, email, contact)
            if (! empty($search)) {
                $term = strtolower($search).'%';
                $query->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(f_name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(l_name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(contact_number) LIKE ?', [$term]);
                });
            }

            // Status filter
            if ($status !== 'all' && ! empty($status)) {
                $query->where('status', $status);
            }

            $query->orderBy('l_name')->orderBy('f_name');

            $clients = $query->paginate(8);

            $stats = Client::selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive,
                SUM(CASE WHEN status = 'deceased' THEN 1 ELSE 0 END) as deceased
            ")->first();

            // Set the path so Laravel's paginator generates correct URLs
            $activeRole = Auth::user()->employee->user->active_role;
            $role = $activeRole == RoleName::Admin->value ? 'admin' : 'frontdesk';

            $clients->setPath(
                config('app.frontend_url').'/'.$role.'/clients'
            );

            $paginator = $clients->toArray();
            $paginator['data'] = ClientResource::collection($clients->items())->resolve();
            $paginator['stats'] = [
                'total' => (int) $stats->total,
                'active' => (int) $stats->active,
                'inactive' => (int) $stats->inactive,
                'deceased' => (int) $stats->deceased,
            ];

            return $this->ok(
                'Clients data successfully fetched', $paginator);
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
                'clientPackages.clientPackageDetails.beneficiary',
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
                'clientPackages.clientPackageDetails.beneficiary',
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
                if (! empty($data['beneficiary'])) {
                    Beneficiary::create([
                        'client_package_detail_id' => $clientPackageDetail->id,
                        'name' => $data['beneficiary']['name'],
                        'beneficiary_birthdate' => $data['beneficiary']['beneficiary_birthdate'],
                        'beneficiary_relationship' => $data['beneficiary']['beneficiary_relationship'],
                    ]);
                }

                // Generate the full payment schedule for this package
                $this->generateInvoicesForDetail($clientPackageDetail);

                return $client;
            });

            // Load relationships after transaction
            $client->load([
                'clientPackages.servicePackage.inclusions',
                'clientPackages.clientPackageDetails.beneficiary',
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
                if (! empty($data['beneficiary'])) {
                    Beneficiary::create([
                        'client_package_detail_id' => $clientPackageDetail->id,
                        'name' => $data['beneficiary']['name'],
                        'beneficiary_birthdate' => $data['beneficiary']['beneficiary_birthdate'],
                        'beneficiary_relationship' => $data['beneficiary']['beneficiary_relationship'],
                    ]);
                }

                // Generate the full payment schedule for this package
                $this->generateInvoicesForDetail($clientPackageDetail);

                return $clientPackage;
            });

            // Load relationships after transaction
            $clientPackage->load([
                'servicePackage.inclusions',
                'clientPackageDetails.beneficiary',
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
                $clientPackage = ClientPackage::with(['client', 'servicePackage', 'clientPackageDetails.beneficiary'])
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

                        $packageDetail->save();

                        // ★ Regenerate unpaid invoices to match the new terms.
                        //   Paid + historical invoices are preserved by the helper.
                        $this->regenerateInvoicesForDetail($packageDetail);
                    }

                    $packageDetail->save();

                    // Update beneficiaries if provided
                    if (array_key_exists('beneficiary', $packageData)) {
                        $this->updateBeneficiary($packageDetail, $packageData['beneficiary']);
                    }
                }

                return $clientPackage;
            });

            // Load relationships for response
            $clientPackage->load([
                'client',
                'servicePackage.inclusions',
                'clientPackageDetails.beneficiary',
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

    private function updateBeneficiary($packageDetail, ?array $beneficiaryData): void
    {
        // Get the existing beneficiary (there can be at most one)
        $existingBeneficiary = $packageDetail->beneficiary()->first();

        // Case 1: No beneficiary provided (null or empty) — delete any existing one
        if (empty($beneficiaryData)) {
            if ($existingBeneficiary) {
                $existingBeneficiary->delete();
            }

            return;
        }

        // Case 2: Beneficiary provided — update or create
        $payload = [
            'name' => $beneficiaryData['name'],
            'beneficiary_birthdate' => $beneficiaryData['beneficiary_birthdate'],
            'beneficiary_relationship' => $beneficiaryData['beneficiary_relationship'],
        ];

        // If an 'id' was supplied and it matches the existing one, update in place
        if (
            ! empty($beneficiaryData['id']) &&
            $existingBeneficiary &&
            $existingBeneficiary->id === $beneficiaryData['id']
        ) {
            $existingBeneficiary->update($payload);

            return;
        }

        // Otherwise, replace: delete the old one (if any) and create a new one
        if ($existingBeneficiary) {
            $existingBeneficiary->delete();
        }

        Beneficiary::create([
            'client_package_detail_id' => $packageDetail->id,
            ...$payload,
        ]);
    }

    // Get Overdue Invoices

    //    public function createPaymentInvoice(CreatePaymentInvoiceRequest $request): JsonResponse
    //    {
    //        $data = $request->validated();
    //
    //        try {
    //            $invoice = DB::transaction(function () use ($data) {
    //                // Get the client package detail with all needed data
    //                $detail = ClientPackageDetail::with(['clientPackage', 'paymentInvoices'])
    //                    ->find($data['client_package_detail_id']);
    //
    //                if (! $detail) {
    //                    throw new \Exception('Client package detail not found');
    //                }
    //
    //                // Check if package is already fully paid
    //                $totalPaid = $detail->paymentInvoices()->sum('amount_paid');
    //                if ($totalPaid >= $detail->total_amount) {
    //                    throw new \Exception('This package is already fully paid');
    //                }
    //
    //                // Get amount per installment from the detail
    //                $amountPerPayment = $detail->payment_amount;
    //
    //                // If payment_amount is null (one_time_payment), use total_amount
    //                if (is_null($amountPerPayment)) {
    //                    $amountPerInstallment = $detail->total_amount;
    //                }
    //
    //                // Calculate remaining balance
    //                $remainingBalance = $detail->total_amount - $totalPaid;
    //
    //                // Determine the amount due for this invoice (min of payment_amount or remaining balance)
    //                $amountDue = min($amountPerPayment, $remainingBalance);
    //
    //                // Auto-calculate installment number (count existing invoices + 1)
    //                $installmentNumber = PaymentInvoice::where('client_package_detail_id', $data['client_package_detail_id'])->count() + 1;
    //
    //                // Generate invoice number
    //                $invNumber = sprintf('INV-%s-%04d', now()->format('Ymd'), PaymentInvoice::count() + 1);
    //
    //                // Create the invoice with amount_due = payment_amount
    //                $invoice = PaymentInvoice::create([
    //                    'client_package_detail_id' => $data['client_package_detail_id'],
    //                    'inv_number' => $invNumber,
    //                    'installment_number' => $installmentNumber,
    //                    'amount_due' => $amountDue,
    //                    'amount_paid' => 0, // Start with 0, payment will be processed separately
    //                    'status' => 'pending',
    //                    'payment_method' => 'cash',
    //                    'reference_number' => $data['reference_number'] ?? null,
    //                    'notes' => $data['notes'] ?? null,
    //                ]);
    //
    //                return $invoice;
    //            });
    //
    //            return $this->created('Invoice created successfully. Please process the payment.', [
    //                'payment_invoice' => new PaymentInvoiceResource($invoice->load('clientPackageDetail')),
    //            ]);
    //
    //        } catch (Throwable $e) {
    //            return $this->dump('Failed to create invoice: '.$e->getMessage());
    //        }
    //    }

    // Get Invoice Summary for Client

    public function processPayment(int $id, ProcessPaymentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $amountRemaining = (float) $data['amount_paid'];

        if ($amountRemaining <= 0) {
            return $this->badRequest('Payment amount must be greater than zero.');
        }

        try {
            $result = DB::transaction(function () use ($id, $data, $amountRemaining) {
                // Lock the target invoice to prevent concurrent double-pay
                $invoice = PaymentInvoice::with('clientPackageDetail')
                    ->lockForUpdate()
                    ->find($id);

                if (! $invoice) {
                    throw new \DomainException('Payment invoice not found');
                }

                if ($invoice->status === 'paid') {
                    throw new \DomainException('This invoice is already paid');
                }

                if ($invoice->status === 'cancelled') {
                    throw new \DomainException('This invoice is cancelled');
                }

                $detailId = $invoice->client_package_detail_id;

                // All unpaid invoices for this detail, in order.
                // We start from the clicked invoice, then move forward.
                $invoices = PaymentInvoice::where('client_package_detail_id', $detailId)
                    ->whereIn('status', ['pending', 'overdue'])
                    ->orderBy('installment_number')
                    ->lockForUpdate()
                    ->get();

                $applied = []; // for response

                foreach ($invoices as $inv) {
                    if ($amountRemaining <= 0) {
                        break;
                    }

                    $stillDue = (float) $inv->amount_due - (float) $inv->amount_paid;
                    if ($stillDue <= 0) {
                        continue;
                    } // safety; shouldn't happen for pending

                    $apply = min($amountRemaining, $stillDue);

                    $inv->amount_paid = (float) $inv->amount_paid + $apply;
                    $inv->payment_method = $data['payment_method'];
                    $inv->reference_number = $data['reference_number'] ?? null;
                    $inv->notes = $data['notes'] ?? $inv->notes;

                    if ($inv->amount_paid >= $inv->amount_due) {
                        $inv->status = 'paid';
                        $inv->paid_at = now();
                    } else {
                        // partial payment — keep pending (or 'overdue' if the due date passed)
                        // we'll leave status as-is unless the due date has passed
                        // (optional: you can compute this from due_date)
                    }

                    $inv->save();
                    $applied[] = $inv;
                    $amountRemaining -= $apply;
                }

                // If there is still money left over after paying every unpaid invoice
                // up to and including the last one, we have an overpayment on the detail.
                // For now we drop it into a note on the detail so nothing is lost.
                if ($amountRemaining > 0.009) {
                    $detail = $invoice->clientPackageDetail;
                    $existing = $detail->notes ?? '';
                    $detail->notes = trim($existing."\n".
                        '['.now()->toDateString().'] Overpayment of ₱'.
                        number_format($amountRemaining, 2).
                        ' recorded on invoice '.$invoice->inv_number.'.'
                    );
                    $detail->save();
                }

                // Recalculate the detail's overall payment_status
                $this->updatePaymentStatus($invoice->clientPackageDetail);

                return [
                    'invoices' => $applied,
                    'remaining_unapplied' => round($amountRemaining, 2),
                ];
            });

            return $this->ok('Payment processed successfully', [
                'invoices' => PaymentInvoiceResource::collection($result['invoices']),
                'remaining_unapplied' => $result['remaining_unapplied'],
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to process payment: '.$e->getMessage());
        }
    }

    /**
     * ===== PACKAGE TRANSFER =====
     */

    /**
     * Transfer a client package to a beneficiary (moves ownership).
     */
    public function transfer(
        TransferPackageRequest $request,
        string $clientId,
        int $packageId
    ): JsonResponse {
        $data = $request->validated();

        try {
            $client = Client::find($clientId);
            if (! $client) {
                return $this->notFound('Client not found');
            }

            $clientPackage = ClientPackage::with(['clientPackageDetails.paymentInvoices'])
                ->find($packageId);

            if (! $clientPackage) {
                return $this->notFound('Client package not found');
            }

            // ---- Guards ----
            if ($clientPackage->client_id !== $client->id) {
                return $this->badRequest('This package does not belong to the given client.');
            }

            if (in_array($clientPackage->status, ['used', 'transferred'], true)) {
                return $this->badRequest(
                    'This package has already been '.
                    ($clientPackage->status === 'used' ? 'used' : 'transferred').'.'
                );
            }

            // Use the EAGER-LOADED detail so paymentInvoices is available
            $oldDetail = $clientPackage->clientPackageDetails->first();
            if (! $oldDetail) {
                return $this->badRequest('This package has no details to transfer.');
            }

            // Beneficiary must belong to one of THIS client's packages
            $beneficiary = Beneficiary::whereHas(
                'clientPackageDetail.clientPackage',
                fn ($q) => $q->where('client_id', $client->id)
            )->find($data['beneficiary_id']);

            if (! $beneficiary) {
                return $this->badRequest('The selected beneficiary does not belong to this client.');
            }

            [$newPackage, $newClient] = DB::transaction(function () use (
                $data, $clientPackage, $oldDetail
            ) {
                $paidInstallmentsCount = $oldDetail->paymentInvoices
                    ->where('status', 'paid')
                    ->count();

                $totalInstallments = $this->calculateTotalInstallments(
                    $oldDetail->payment_frequency,
                    (int) ($oldDetail->installment_term ?? 1)
                );

                $remainingInstallments = max(0, $totalInstallments - $paidInstallmentsCount);

                // 1. New client
                $newClient = Client::create([
                    'f_name' => $data['new_client']['f_name'],
                    'l_name' => $data['new_client']['l_name'],
                    'm_name' => $data['new_client']['m_name'] ?? null,
                    'sex' => $data['new_client']['sex'],
                    'dob' => $data['new_client']['dob'],
                    'address' => $data['new_client']['address'],
                    'contact_number' => $data['new_client']['contact_number'],
                    'email' => $data['new_client']['email'] ?? null,
                    'civil_status' => $data['new_client']['civil_status'],
                    'status' => 'active',
                ]);

                // 2. Compute how much has already been paid (historical)
                $totalPaid = (float) $oldDetail->paymentInvoices()
                    ->where('status', 'paid')
                    ->sum('amount_paid');

                // The transferred balance is what's left to pay
                $remaining = max(0, round((float) $oldDetail->total_amount - $totalPaid, 2));

                // 3. Clone package
                $newPackage = ClientPackage::create([
                    'client_id' => $newClient->id,
                    'service_package_id' => $clientPackage->service_package_id,
                    'quantity' => $clientPackage->quantity,
                    'status' => 'active',
                    'transferred_from_package_id' => $clientPackage->id,
                    'transferred_at' => now(),
                ]);

                // 4. Create new detail. total_amount = remaining so invoices
                //    generated below only cover the unpaid balance.
                $newDetail = ClientPackageDetail::create([
                    'client_package_id' => $newPackage->id,
                    'installment_term' => $oldDetail->installment_term,
                    'total_amount' => $oldDetail->total_amount,
                    'payment_amount' => $oldDetail->payment_amount,
                    'payment_frequency' => $oldDetail->payment_frequency,
                    'payment_status' => $remaining <= 0 ? 'fully_paid' : 'pending',
                    'service_status' => 'pending',
                    'service_start_date' => null,
                    'service_end_date' => null,
                    'payment_start_date' => now()->toDateString(),
                    'payment_end_date' => $oldDetail->payment_end_date,
                ]);

                // 5. Copy paid invoices (historical record)
                foreach ($oldDetail->paymentInvoices as $inv) {
                    if ($inv->status === 'paid') {
                        PaymentInvoice::create([
                            'client_package_detail_id' => $newDetail->id,
                            'inv_number' => $this->nextInvoiceNumber(),
                            'installment_number' => $inv->installment_number,
                            'amount_due' => $inv->amount_paid,   // <-- reflect what was paid
                            'amount_paid' => $inv->amount_paid,
                            'status' => 'paid',
                            'is_historical' => true,
                            'payment_method' => $inv->payment_method,
                            'account_name' => $inv->account_name,
                            'reference_number' => $inv->reference_number,
                            'bank_name' => $inv->bank_name,
                            'card_type' => $inv->card_type,
                            'check_number' => $inv->check_number,
                            'check_date' => $inv->check_date,
                            'paid_at' => $inv->paid_at,
                            'notes' => 'Paid by previous plan holder.',
                        ]);
                    }
                }

                // 6. Delete only the OLD UNPAID invoices (pending/overdue).
                //    Paid invoices are kept as a historical record on the old detail.
                $oldDetail->paymentInvoices()
                    ->whereIn('status', ['pending', 'overdue'])
                    ->delete();

                // 7. Mark old package as transferred
                $clientPackage->update([
                    'status' => 'transferred',
                    'transferred_to_package_id' => $newPackage->id,
                    'transferred_at' => now(),
                ]);

                // 8. Generate schedule for the REMAINING balance only
                if ($remaining > 0 && $remainingInstallments > 0) {
                    $this->regenerateInvoicesForDetail($newDetail);
                }

                return [$newPackage, $newClient];
            });

            $newPackage->load([
                'client',
                'servicePackage.inclusions',
                'clientPackageDetails.beneficiary',
                'clientPackageDetails.paymentInvoices',
            ]);

            return $this->ok('Package transferred successfully', [
                'new_package' => $newPackage,
                'new_client_id' => $newClient->id,
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to transfer package: '.$e->getMessage());
        }
    }

    /**
     * Generate and download the transfer form PDF.
     */
    public function downloadTransferForm(
        string $clientId,
        int $packageId
    ) {
        try {
            $client = Client::find($clientId);
            if (! $client) {
                return $this->notFound('Client not found');
            }

            $clientPackage = ClientPackage::with([
                'client',
                'servicePackage',
                'clientPackageDetails.beneficiary',
                'clientPackageDetails.paymentInvoices',
            ])->find($packageId);

            if (! $clientPackage) {
                return $this->notFound('Client package not found');
            }

            if ($clientPackage->client_id !== $client->id) {
                return $this->badRequest('Package does not belong to this client.');
            }

            $detail = $clientPackage->clientPackageDetails->first();
            $beneficiary = $detail?->beneficiary;

            $totalPaid = (float) ($detail?->paymentInvoices
                ->where('status', 'paid')
                ->sum('amount_paid') ?? 0);
            $remaining = max(
                0,
                (float) ($detail?->total_amount ?? 0) - $totalPaid
            );

            $data = [
                'client' => $client,
                'package' => $clientPackage,
                'detail' => $detail,
                'beneficiary' => $beneficiary,
                'is_deceased' => $client->status === 'deceased',
                'remaining_balance' => $remaining,
                'generated_at' => now(),
                'reference_no' => strtoupper(Str::random(4))
                    .'-'.$clientPackage->id.'-'.now()->format('Ymd'),
            ];

            $pdf = Pdf::loadView('pdfs.transfer-form', $data)
                ->setPaper('a4', 'portrait')
                ->setOption('defaultFont', 'DejaVu Sans')
                ->setOption('isRemoteEnabled', false);

            $filename = 'transfer-form-'
                .Str::slug($client->f_name.'-'.$client->l_name).'-'
                .$clientPackage->id.'.pdf';

            return $pdf->download($filename);

        } catch (Throwable $e) {
            return $this->dump('Failed to generate transfer form: '.$e->getMessage());
        }
    }

    /**
     * ===== HELPER METHODS =====
     **/

    /**
     *  Update payment status based on total paid
     */
    public static function updatePaymentStatus(ClientPackageDetail $detail): void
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

    private function generateInvoicesForDetail(
        ClientPackageDetail $detail,
        int $paidOffset = 0,
        ?int $remainingCount = null
    ): void {
        $total = (float) $detail->total_amount;
        $frequency = $detail->payment_frequency;
        $term = (int) ($detail->installment_term ?? 1);
        $startDate = Carbon::parse($detail->payment_start_date);

        // One-time payment → single invoice
        if ($frequency === 'one_time_payment') {
            PaymentInvoice::create([
                'client_package_detail_id' => $detail->id,
                'inv_number' => $this->nextInvoiceNumber(),
                'installment_number' => 1,
                'amount_due' => $total,
                'amount_paid' => 0,
                'status' => 'pending',
                'payment_method' => 'cash',
                'notes' => 'Full payment — one-time.',
            ]);

            return;
        }

        $totalCount = $this->calculateTotalInstallments($frequency, $term);
        $count = $remainingCount ?? ($totalCount - $paidOffset);

        if ($count <= 0) {
            return;
        }

        // Per-period amount = the original payment_amount (e.g. ₱1250).
        // Fallback to total/totalCount if payment_amount is null.
        $perInvoice = (float) ($detail->payment_amount
            ?? round($total / max(1, $totalCount), 2));

        // How much principal is still owed on THIS detail?
        // = total_amount  −  sum of paid invoices already on this detail
        //   (for a brand-new detail, paid invoices = 0, so this = total_amount)
        $alreadyPaid = (float) $detail->paymentInvoices()->sum('amount_paid');
        $remainingPrincipal = round($total - $alreadyPaid, 2);

        $allocated = 0.0;

        for ($i = 1; $i <= $count; $i++) {
            $isLast = $i === $count;

            // Last invoice absorbs rounding so invoices sum exactly to remainingPrincipal
            $due = $isLast
                ? round($remainingPrincipal - $allocated, 2)
                : $perInvoice;

            $allocated += $due;

            // Real installment number continues from where the previous plan left off
            $installmentNumber = $paidOffset + $i;

            // Due date advances per frequency, relative to the new payment start date
            $dueDate = match ($frequency) {
                'monthly' => $startDate->copy()->addMonths($i - 1),
                'quarterly' => $startDate->copy()->addMonths(($i - 1) * 3),
                'annually' => $startDate->copy()->addYears($i - 1),
                default => $startDate->copy(),
            };

            PaymentInvoice::create([
                'client_package_detail_id' => $detail->id,
                'inv_number' => $this->nextInvoiceNumber(),
                'installment_number' => $installmentNumber,
                'amount_due' => $due,
                'amount_paid' => 0,
                'status' => 'pending',
                'notes' => "Installment {$installmentNumber} of {$totalCount} — due {$dueDate->toDateString()}",
            ]);
        }
    }

    /**
     * Generate a unique invoice number for today.
     */
    private function nextInvoiceNumber(): string
    {
        return 'INVO-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }

    /**
     * Wipe unpaid invoices for a detail and regenerate them from the current
     * detail terms. Paid and historical invoices are always preserved.
     *
     * Use this whenever the plan's money/term terms change (edit, transfer, etc.)
     */
    /**
     * Rebuild the unpaid portion of a detail's invoice schedule.
     *
     * Option B semantics:
     *   - Fully paid invoices (status='paid') are preserved at their original
     *     amount_due. They represent money already collected.
     *   - Historical invoices (is_historical=true, from a transfer) are also
     *     preserved and treated as paid.
     *   - The first invoice after the paid block is regenerated with:
     *       amount_due  = spread share
     *       amount_paid = any partial payment it previously had
     *   - All other non-paid invoices are deleted and regenerated at the same
     *     spread share, so the sum of ALL invoices equals total_amount.
     *   - The last regenerated invoice absorbs rounding.
     *
     * The "spread share" = (total_amount − sum(paid amount_paid))
     *                      / number of remaining installments
     */
    private function regenerateInvoicesForDetail(ClientPackageDetail $detail): void
    {
        $totalCount = $this->calculateTotalInstallments(
            $detail->payment_frequency,
            (int) ($detail->installment_term ?? 1)
        );
        $startDate = Carbon::parse($detail->payment_start_date);
        $frequency = $detail->payment_frequency;

        // -----------------------------------------------------------------
        // 1. How many installments are already settled?
        //    Locked = fully paid OR historical.
        // -----------------------------------------------------------------
        $lockedInvoices = $detail->paymentInvoices()
            ->where(function ($q) {
                $q->where('status', 'paid')
                    ->orWhere('is_historical', true);
            })
            ->orderBy('installment_number')
            ->get();

        $lockedSum = (float) $lockedInvoices->sum('amount_paid');

        // The next installment number to (re)schedule
        $nextInstallmentNumber = $lockedInvoices->isEmpty()
            ? 1
            : ((int) $lockedInvoices->max('installment_number')) + 1;

        // -----------------------------------------------------------------
        // 2. Snapshot any partial payment on the first non-locked invoice
        //    so we don't lose it when we delete + recreate.
        // -----------------------------------------------------------------
        $boundary = $detail->paymentInvoices()
            ->where('installment_number', '>=', $nextInstallmentNumber)
            ->where('status', '!=', 'paid')
            ->where('is_historical', false)
            ->orderBy('installment_number')
            ->first();

        $carriedPaid = $boundary ? (float) $boundary->amount_paid : 0.0;
        $carriedMethod = $boundary?->payment_method;
        $carriedReference = $boundary?->reference_number;
        $carriedAccountName = $boundary?->account_name;
        $carriedBankName = $boundary?->bank_name;

        // -----------------------------------------------------------------
        // 3. Delete every non-locked invoice from the boundary onward.
        // -----------------------------------------------------------------
        $detail->paymentInvoices()
            ->where('installment_number', '>=', $nextInstallmentNumber)
            ->where('status', '!=', 'paid')
            ->where('is_historical', false)
            ->delete();

        // -----------------------------------------------------------------
        // 4. Figure out how much principal still needs to be scheduled.
        // -----------------------------------------------------------------
        $remainingPrincipal = round(
            (float) $detail->total_amount - $lockedSum - $carriedPaid,
            2
        );

        $remainingCount = max(0, $totalCount - $nextInstallmentNumber + 1);

        if ($remainingCount <= 0 || $remainingPrincipal <= 0.009) {
            $this->updatePaymentStatus($detail);

            return;
        }

        // -----------------------------------------------------------------
        // 5. Spread remaining principal evenly. Last invoice absorbs rounding.
        // -----------------------------------------------------------------
        $baseShare = round($remainingPrincipal / $remainingCount, 2);
        $allocated = 0.0;

        for ($i = 0; $i < $remainingCount; $i++) {
            $isLast = ($i === $remainingCount - 1);
            $installmentNumber = $nextInstallmentNumber + $i;

            $due = $isLast
                ? round($remainingPrincipal - $allocated, 2)
                : $baseShare;

            if ($due <= 0) {
                break;
            }

            $allocated += $due;

            // Only the very first recreated invoice carries the prior partial
            $carried = ($i === 0) ? $carriedPaid : 0.0;
            $status = $carried >= $due ? 'paid' : 'pending';

            $dueDate = match ($frequency) {
                'monthly' => $startDate->copy()->addMonths($installmentNumber - 1),
                'quarterly' => $startDate->copy()->addMonths(($installmentNumber - 1) * 3),
                'annually' => $startDate->copy()->addYears($installmentNumber - 1),
                default => $startDate->copy(),
            };

            PaymentInvoice::create([
                'client_package_detail_id' => $detail->id,
                'inv_number' => $this->nextInvoiceNumber(),
                'installment_number' => $installmentNumber,
                'amount_due' => $due,
                'amount_paid' => $carried,
                'status' => $status,
                'paid_at' => $status === 'paid' ? now() : null,
                'payment_method' => ($i === 0) ? $carriedMethod : null,
                'reference_number' => ($i === 0) ? $carriedReference : null,
                'account_name' => ($i === 0) ? $carriedAccountName : null,
                'bank_name' => ($i === 0) ? $carriedBankName : null,
                'notes' => "Installment {$installmentNumber} of {$totalCount} — due {$dueDate->toDateString()}",
            ]);
        }

        $this->updatePaymentStatus($detail);
    }
}
