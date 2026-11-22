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
use App\Http\Requests\PlanRequests\ProcessPaymentRequest;
use App\Http\Requests\PlanRequests\TransferPackageRequest;
use App\Http\Requests\PlanRequests\UpdateClientPackageRequest;
use App\Http\Requests\PlanRequests\UpdateClientRequest;
use App\Http\Resources\ClientResource;
use App\Http\Resources\ConsolidatedPaymentInvoiceResource;
use App\Http\Resources\PaymentInvoiceResource;
use App\Http\Resources\ServicePackageResource;
use App\Models\Beneficiary;
use App\Models\Casket;
use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\ConsolidatedPaymentInvoice;
use App\Models\PaymentInvoice;
use App\Models\ReinstatementHistory;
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
     * ======== SERVICE PACKAGE ========
     */
    public function index(): JsonResponse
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

            $client = Client::with([
                'clientPackages' => function ($query) {
                    $query->latest();
                },
                'clientPackages.servicePackage.inclusions',
                'clientPackages.clientPackageDetails.beneficiary',
                'clientPackages.clientPackageDetails.paymentInvoices',
                'clientPackages.clientPackageDetails.consolidatedPaymentInvoices.paymentInvoices',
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
                'clientPackages.clientPackageDetails.consolidatedPaymentInvoices.paymentInvoices',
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

                // Get service package details for pricing and cremation flag.
                $servicePackage = ServicePackage::find($data['service_package_id']);

                // Create client package (quantity column is legacy and fixed at 1).
                // includes_cremation is snapshotted from the service package so the
                // sold value is preserved even if the catalog package later changes.
                $clientPackage = ClientPackage::create([
                    'package_no' => ClientPackage::nextPackageNumber(),
                    'client_id' => $client->id,
                    'service_package_id' => $data['service_package_id'],
                    'includes_cremation' => $servicePackage->includes_cremation,
                    'quantity' => 1,
                    'status' => 'active',
                ]);

                $totalAmount = $servicePackage->price;

                // The payment schedule always starts today: the first
                // installment/full payment is collected at enrollment.
                $paymentStartDate = now()->toDateString();

                $paymentAmount = $this->calculateAmountPerPayment(
                    $totalAmount,
                    $data['payment_frequency'],
                    $data['installment_term'] ?? null
                );

                $paymentEndDate = $this->calculatePaymentEndDate(
                    $paymentStartDate,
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
                    'payment_start_date' => $paymentStartDate,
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

                // Collect the mandatory first payment (one month for monthly,
                // full amount for one-time) at enrollment.
                $this->applyInitialPayment($clientPackageDetail, $data['initial_payment']);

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

    /**
     * Money columns come back from the database as numeric strings (and may be
     * plain ints/floats in memory), so accept all of them and normalise here
     * instead of forcing every caller to cast under strict_types.
     */
    private function calculateAmountPerPayment(float|int|string $totalAmount, string $modeOfPayment, ?int $installmentTerm): ?float
    {
        $totalAmount = (float) $totalAmount;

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

    public function updateClient(string $id,
        UpdateClientRequest $request,
        GenerateToken $generateToken,
        SendVerificationEmail $sendVerificationEmail
    ): JsonResponse {
        $clientData = $request->validated();
        $user = null;
        $emailChanged = false;

        try {
            $client = DB::transaction(function () use ($id, $clientData, &$user, &$emailChanged) {
                $client = Client::find($id);

                if (! $client) {
                    throw new \Exception('Client not found');
                }

                // Do not allow emptying/deleting the email if the client already
                // has a portal user. Email can only be updated, not removed.
                if (! empty($client->user_id) && empty($clientData['email'])) {
                    throw new \Exception('Email cannot be removed for a client that already has a portal account.');
                }

                // Case 1: Client has no user yet, but an email is now provided → create user
                if (empty($client->user_id) && ! empty($clientData['email'])) {
                    $user = User::create([
                        'email' => $clientData['email'],
                        'password' => Hash::make(Str::random(64)),
                    ]);

                    $clientRole = Role::where('name', RoleName::Client->value)->first();
                    if ($clientRole) {
                        $user->roles()->attach($clientRole->id, ['default' => true]);
                    }

                    $client->user_id = $user->id;
                    $emailChanged = true;
                }

                // Case 2: Client already has a user, and email changed → update user's email
                if (! empty($client->user_id) && ! empty($clientData['email']) && $clientData['email'] !== $client->email) {
                    $existingUser = User::find($client->user_id);
                    if ($existingUser) {
                        $existingUser->email = $clientData['email'];
                        $existingUser->save();
                        $user = $existingUser;
                        $emailChanged = true;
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
                'clientPackages.clientPackageDetails',
                'clientPackages.clientPackageDetails.paymentInvoices',
            ]);

            // Send setup/verification email to client when email was created or changed.
            // Wrap in try/catch so a mail failure never blocks a successful DB update.
            if ($user && $emailChanged) {
                try {
                    $token = $generateToken->execute($user, TokenType::Setup->value);
                    $sendVerificationEmail->execute(
                        $user,
                        $token,
                        [RoleName::Client->value],
                        $client->f_name
                    );
                } catch (Throwable $e) {
                    $this->dump('Failed to send setup email to client: '.$e->getMessage());
                }
            }

            return $this->ok('Client updated successfully', new ClientResource($client));

        } catch (Throwable $e) {
            if ($e->getMessage() === 'Client not found') {
                return $this->notFound('Client not found');
            }

            return $this->dump('Failed to update client: '.$e->getMessage());
        }
    }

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
                // Get service package details for pricing and cremation flag.
                $servicePackage = ServicePackage::find($data['service_package_id']);

                // Create client package (quantity column is legacy and fixed at 1).
                // includes_cremation is snapshotted from the service package so the
                // sold value is preserved even if the catalog package later changes.
                $clientPackage = ClientPackage::create([
                    'package_no' => ClientPackage::nextPackageNumber(),
                    'client_id' => $client->id,
                    'service_package_id' => $data['service_package_id'],
                    'includes_cremation' => $servicePackage->includes_cremation,
                    'quantity' => 1,
                    'status' => 'active',
                ]);

                $totalAmount = $servicePackage->price;

                // The payment schedule always starts today: the first
                // installment/full payment is collected at enrollment.
                $paymentStartDate = now()->toDateString();

                // Calculate amount per installment
                $amountPerPayment = $this->calculateAmountPerPayment(
                    $totalAmount,
                    $data['payment_frequency'],
                    $data['installment_term'] ?? null
                );

                // Calculate payment_end_date automatically
                $paymentEndDate = $this->calculatePaymentEndDate(
                    $paymentStartDate,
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
                    'payment_start_date' => $paymentStartDate,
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

                // Collect the mandatory first payment (one month for monthly,
                // full amount for one-time) when the package is added.
                $this->applyInitialPayment($clientPackageDetail, $data['initial_payment']);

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

    public function updateClientPackage(int $packageId, UpdateClientPackageRequest $request): JsonResponse
    {
        $packageData = $request->validated();

        try {
            $clientPackage = DB::transaction(function () use ($packageId, $packageData) {
                $clientPackage = ClientPackage::with(['client', 'casket', 'servicePackage', 'clientPackageDetails.beneficiary'])
                    ->find($packageId);

                if (! $clientPackage) {
                    return $this->dump('Client package not found');
                }

                // Did the service package actually change? The edit form
                // always sends the field, so compare against the current
                // value instead of merely checking that it is present.
                $servicePackageChanged = isset($packageData['service_package_id'])
                    && (int) $packageData['service_package_id'] !== (int) $clientPackage->service_package_id;

                // Update client package fields
                if ($servicePackageChanged) {
                    $clientPackage->service_package_id = $packageData['service_package_id'];
                }
                if (isset($packageData['package_status'])) {
                    $clientPackage->status = $packageData['package_status'];
                }
                $clientPackage->save();

                // Casket upgrade — swap the package's casket for a more
                // expensive one and re-price the detail total:
                // service package price − old casket value + new casket value.
                $casketDelta = 0.0;
                $requestedCasketId = isset($packageData['casket_id'])
                    ? (int) $packageData['casket_id']
                    : null;

                if ($requestedCasketId !== null) {
                    if ($requestedCasketId !== (int) ($clientPackage->casket_id ?? 0)) {
                        // The base price is the (possibly new) service package,
                        // so the replaced casket is its included one when the
                        // package itself changes; otherwise whatever this
                        // client package currently carries.
                        $effectiveServicePackage = $servicePackageChanged
                            ? ServicePackage::with('casket')->find($clientPackage->service_package_id)
                            : $clientPackage->servicePackage;

                        $newCasket = Casket::find($requestedCasketId);
                        $currentCasket = $servicePackageChanged
                            ? $effectiveServicePackage?->casket
                            : ($clientPackage->casket ?? $effectiveServicePackage?->casket);

                        if (
                            $newCasket &&
                            (! $currentCasket || (float) $newCasket->price > (float) $currentCasket->price)
                        ) {
                            $casketDelta = (float) $newCasket->price - (float) ($currentCasket?->price ?? 0);
                            $clientPackage->update(['casket_id' => $newCasket->id]);
                        }
                    }
                } elseif ($servicePackageChanged && $clientPackage->casket_id) {
                    // Moving to a new service package drops the old upgrade —
                    // the new package carries its own included casket.
                    $clientPackage->update(['casket_id' => null]);
                }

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

                    // Recalculate total amount if the service package changed
                    if ($servicePackageChanged) {
                        $servicePackage = ServicePackage::find($clientPackage->service_package_id);
                        $totalAmount = $servicePackage->price;
                        $packageDetail->total_amount = $totalAmount;
                        $needsRecalculation = true;
                    }

                    // Re-price the detail total after a casket upgrade:
                    // service package price − old casket value + new casket value.
                    if ($casketDelta !== 0.0) {
                        $packageDetail->total_amount = (float) $packageDetail->total_amount + $casketDelta;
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
                'casket',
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

        // If an 'id' was supplied it matches the existing one, update in place.
        // IDs can arrive as either ints or numeric strings, so compare loosely.
        if (
            ! empty($beneficiaryData['id']) &&
            $existingBeneficiary &&
            (int) $existingBeneficiary->id === (int) $beneficiaryData['id']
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

    public function processPayment(int $id, ProcessPaymentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $amountRemaining = (float) $data['amount_paid'];

        if ($amountRemaining <= 0) {
            return $this->badRequest('Payment amount must be greater than zero.');
        }

        try {
            $result = DB::transaction(function () use ($id, $data, $amountRemaining) {
                // Lock the target invoice and its detail/package to prevent concurrent changes.
                $invoice = PaymentInvoice::with(['clientPackageDetail.clientPackage'])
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

                $detail = $invoice->clientPackageDetail;
                $package = $detail?->clientPackage;

                if (! $package) {
                    throw new \DomainException('Invoice is not linked to a package.');
                }

                // --- Lapsed packages: permanently block all payments ---
                if (strtolower($package->status) === 'lapsed') {
                    throw new \DomainException(
                        'This package is lapsed and can no longer receive payments.'
                    );
                }

                $detailId = $detail->id;

                // All unpaid invoices for this detail, in order.
                $invoices = PaymentInvoice::where('client_package_detail_id', $detailId)
                    ->whereIn('status', ['pending', 'overdue'])
                    ->orderBy('installment_number')
                    ->lockForUpdate()
                    ->get();

                // Amount currently due = unpaid invoices that are overdue or
                // fall due in the current month. Future installments are not
                // part of the reinstatement requirement.
                $totalDue = 0.0;
                $endOfMonth = now()->endOfMonth()->startOfDay();
                foreach ($invoices as $inv) {
                    $stillDue = (float) $inv->amount_due - (float) $inv->amount_paid;
                    if ($stillDue <= 0) {
                        continue;
                    }

                    $dueDate = $this->calculateInvoiceDueDate($inv, $detail)->startOfDay();
                    if ($dueDate->lte($endOfMonth)) {
                        $totalDue += $stillDue;
                    }
                }

                // --- Inactive packages: require the total amount due for reinstatement ---
                $isReinstatement = strtolower($package->status) === 'inactive';
                if ($isReinstatement) {
                    if ((bool) ($detail->reinstatement_used ?? false)) {
                        throw new \DomainException(
                            'This package has already used its one-time reinstatement and cannot be reinstated.'
                        );
                    }

                    if ($amountRemaining < $totalDue - 0.009) {
                        throw new \DomainException(
                            'To reinstate this inactive package, you must pay the total amount due of '.
                            number_format($totalDue, 2).'.'
                        );
                    }
                }

                $appliedResult = $this->applyPaymentToInvoices($detail, $amountRemaining, $data);
                $applied = $appliedResult['invoices'];
                $amountRemaining = $appliedResult['remaining'];

                // One payment that settles several monthly invoices gets a
                // single consolidated receipt for the whole collection.
                $consolidated = $this->createConsolidatedInvoice(
                    $detail,
                    $applied,
                    $appliedResult['applied_amounts'],
                    $data
                );

                // Overpayment handling
                if ($amountRemaining > 0.009) {
                    $existing = $detail->notes ?? '';
                    $detail->notes = trim($existing."\n".
                        '['.now()->toDateString().'] Overpayment of ₱'.
                        number_format($amountRemaining, 2).
                        ' recorded on invoice '.$invoice->inv_number.'.'
                    );
                    $detail->save();
                }

                // Recalculate the detail's overall payment_status
                $this->updatePaymentStatus($detail);

                // --- Reinstatement: reactivate package after paying off overdue balance ---
                if ($isReinstatement) {
                    $detail->reinstatement_used = true;
                    $detail->reinstatement_date = now();
                    $detail->consecutive_overdue_months = 0;
                    $detail->save();

                    $package->status = 'active';
                    $package->save();

                    ReinstatementHistory::create([
                        'client_package_detail_id' => $detail->id,
                        'reason' => 'Paid outstanding overdue balance and reinstated package.',
                        'notes' => 'Amount paid: ₱'.number_format($data['amount_paid'], 2),
                    ]);

                    $this->recalculateClientStatus($package->client_id);
                }

                return [
                    'invoices' => $applied,
                    'remaining_unapplied' => round($amountRemaining, 2),
                    'reinstatement' => $isReinstatement,
                    'consolidated_invoice' => $consolidated,
                ];
            });

            return $this->ok('Payment processed successfully', [
                'invoices' => PaymentInvoiceResource::collection($result['invoices']),
                'remaining_unapplied' => $result['remaining_unapplied'],
                'reinstatement' => $result['reinstatement'] ?? false,
                'consolidated_invoice' => $result['consolidated_invoice']
                    ? new ConsolidatedPaymentInvoiceResource($result['consolidated_invoice'])
                    : null,
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to process payment: '.$e->getMessage());
        }
    }

    /**
     * Apply a payment across a detail's outstanding invoices in schedule order.
     *
     * @return array{invoices: array<int, PaymentInvoice>, remaining: float, applied_amounts: array<int, float>}
     */
    private function applyPaymentToInvoices(
        ClientPackageDetail $detail,
        float $amount,
        array $payment
    ): array {
        $invoices = PaymentInvoice::where('client_package_detail_id', $detail->id)
            ->whereIn('status', ['pending', 'overdue'])
            ->orderBy('installment_number')
            ->lockForUpdate()
            ->get();

        $remaining = $amount;
        $applied = [];
        $appliedAmounts = [];

        foreach ($invoices as $inv) {
            if ($remaining <= 0) {
                break;
            }

            $stillDue = (float) $inv->amount_due - (float) $inv->amount_paid;
            if ($stillDue <= 0) {
                continue;
            }

            $apply = min($remaining, $stillDue);

            $inv->amount_paid = (float) $inv->amount_paid + $apply;
            $inv->payment_method = $payment['payment_method'];
            $inv->reference_number = $payment['reference_number'] ?? null;
            $inv->notes = $payment['notes'] ?? $inv->notes;

            if ($inv->amount_paid >= $inv->amount_due) {
                $inv->status = 'paid';
                $inv->paid_at = now();
            }

            $inv->save();
            $applied[] = $inv;
            $appliedAmounts[$inv->id] = round($apply, 2);
            $remaining -= $apply;
        }

        return [
            'invoices' => $applied,
            'remaining' => round($remaining, 2),
            'applied_amounts' => $appliedAmounts,
        ];
    }

    /**
     * Create one receipt for a payment that covers more than one monthly
     * invoice. A single-month payment does not need a consolidated invoice.
     *
     * @param  array<int, PaymentInvoice>  $invoices
     * @param  array<int, float>  $appliedAmounts
     * @param  array<string, mixed>  $payment
     */
    private function createConsolidatedInvoice(
        ClientPackageDetail $detail,
        array $invoices,
        array $appliedAmounts,
        array $payment
    ): ?ConsolidatedPaymentInvoice {
        if (count($invoices) < 2) {
            return null;
        }

        $consolidated = ConsolidatedPaymentInvoice::create([
            'client_package_detail_id' => $detail->id,
            'inv_number' => $this->nextConsolidatedInvoiceNumber(),
            'installment_count' => count($invoices),
            'amount_paid' => round(array_sum($appliedAmounts), 2),
            'payment_method' => $payment['payment_method'] ?? null,
            'reference_number' => $payment['reference_number'] ?? null,
            'notes' => $payment['notes'] ?? null,
            'paid_at' => now(),
        ]);

        foreach ($invoices as $invoice) {
            $invoice->consolidated_payment_invoice_id = $consolidated->id;
            $invoice->save();
        }

        return $consolidated->load('paymentInvoices');
    }

    /**
     * Generate a unique invoice number for a consolidated receipt.
     */
    private function nextConsolidatedInvoiceNumber(): string
    {
        return 'CINV-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }

    /**
     * Amount due at enrollment: the full price for one-time payment, or one
     * month's installment for monthly plans (there is no downpayment).
     */
    private function initialPaymentAmount(ClientPackageDetail $detail): float
    {
        if ($detail->payment_frequency === 'one_time_payment') {
            return round((float) $detail->total_amount, 2);
        }

        return round((float) ($detail->payment_amount ?? $detail->total_amount), 2);
    }

    /**
     * Record the mandatory first payment right after the schedule is generated.
     */
    private function applyInitialPayment(ClientPackageDetail $detail, array $payment): void
    {
        $amount = $this->initialPaymentAmount($detail);

        if ($amount <= 0) {
            return;
        }

        $this->applyPaymentToInvoices($detail, $amount, $payment);
        $this->updatePaymentStatus($detail);
    }

    /**
     * Calculate an invoice's due date from the detail's payment schedule.
     * Mirrors PaymentInvoiceResource::calculateDueDate() so the reinstatement
     * requirement matches the amount shown in the payment modal.
     */
    private function calculateInvoiceDueDate(
        PaymentInvoice $invoice,
        ClientPackageDetail $detail
    ): Carbon {
        $startDate = Carbon::parse($detail->payment_start_date);
        $installmentNumber = (int) $invoice->installment_number;

        return match ($detail->payment_frequency) {
            'monthly' => $startDate->copy()->addMonths($installmentNumber),
            'quarterly' => $startDate->copy()->addMonths($installmentNumber * 3),
            'annually' => $startDate->copy()->addYears($installmentNumber),
            'one_time_payment' => $startDate->copy(),
            default => $startDate->copy(),
        };
    }

    /**
     * Recalculate the status of a client based on all their packages.
     * Active if at least one package is active or ready_for_use;
     * inactive only when all packages are inactive or lapsed.
     */
    private function recalculateClientStatus(string $clientId): void
    {
        $client = Client::find($clientId);
        if (! $client) {
            return;
        }

        $packages = $client->clientPackages()->get();
        if ($packages->isEmpty()) {
            return;
        }

        $hasActive = $packages->contains(function ($p) {
            $s = strtolower($p->status ?? '');

            return $s === 'active' || $s === 'ready_for_use';
        });

        $newStatus = $hasActive ? 'active' : 'inactive';

        if ($client->status !== $newStatus) {
            $client->status = $newStatus;
            $client->save();
        }
    }

    /**
     * ===== PACKAGE TRANSFER =====
     */
    public function transfer(
        TransferPackageRequest $request,
        string $clientId,
        int $packageId,
        GenerateToken $generateToken,
        SendVerificationEmail $sendVerificationEmail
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

            $oldDetail = $clientPackage->clientPackageDetails->first();
            if (! $oldDetail) {
                return $this->badRequest('This package has no details to transfer.');
            }

            $beneficiary = Beneficiary::whereHas(
                'clientPackageDetail.clientPackage',
                fn ($q) => $q->where('client_id', $client->id)
            )->find($data['beneficiary_id']);

            if (! $beneficiary) {
                return $this->badRequest('The selected beneficiary does not belong to this client.');
            }

            [$newPackage, $newClient, $newUser] = DB::transaction(function () use (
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

                // 1. New user account (if email provided)
                $newUser = null;

                if (! empty($data['new_client']['email'])) {
                    $newUser = User::create([
                        'email' => $data['new_client']['email'],
                        'password' => Hash::make(Str::random(64)),
                    ]);

                    $clientRole = Role::where('name', RoleName::Client->value)->first();
                    if ($clientRole) {
                        $newUser->roles()->attach($clientRole->id, ['default' => true]);
                    }

                    $newUser->update(['active_role' => RoleName::Client->value]);
                }

                // 2. New client
                $newClient = Client::create([
                    'user_id' => $newUser?->id,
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

                // 3. Historical payment total
                $totalPaid = (float) $oldDetail->paymentInvoices()
                    ->where('status', 'paid')
                    ->sum('amount_paid');

                $remaining = max(0, round((float) $oldDetail->total_amount - $totalPaid, 2));

                // 4. Clone package
                $newPackage = ClientPackage::create([
                    'client_id' => $newClient->id,
                    'service_package_id' => $clientPackage->service_package_id,
                    'includes_cremation' => $clientPackage->includes_cremation,
                    'quantity' => $clientPackage->quantity,
                    'status' => 'active',
                    'transferred_from_package_id' => $clientPackage->id,
                    'transferred_at' => now(),
                ]);

                // 5. New detail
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

                // 6. Copy paid invoices as historical
                foreach ($oldDetail->paymentInvoices as $inv) {
                    if ($inv->status === 'paid') {
                        PaymentInvoice::create([
                            'client_package_detail_id' => $newDetail->id,
                            'inv_number' => $this->nextInvoiceNumber(),
                            'installment_number' => $inv->installment_number,
                            'amount_due' => $inv->amount_paid,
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

                // 7. Remove old unpaid invoices
                $oldDetail->paymentInvoices()
                    ->whereIn('status', ['pending', 'overdue'])
                    ->delete();

                // 8. Mark old package as transferred
                $clientPackage->update([
                    'status' => 'transferred',
                    'transferred_to_package_id' => $newPackage->id,
                    'transferred_at' => now(),
                ]);

                // 9. Schedule remaining balance
                if ($remaining > 0 && $remainingInstallments > 0) {
                    $this->regenerateInvoicesForDetail($newDetail);
                }

                return [$newPackage, $newClient, $newUser];
            });

            $newPackage->load([
                'client',
                'servicePackage.inclusions',
                'clientPackageDetails.beneficiary',
                'clientPackageDetails.paymentInvoices',
            ]);

            // Send setup/verification email to the new client
            if ($newUser) {
                $token = $generateToken->execute($newUser, TokenType::Setup->value);
                $sendVerificationEmail->execute(
                    $newUser,
                    $token,
                    [RoleName::Client->value],
                    $newClient->f_name
                );
            }

            return $this->ok('Package transferred successfully', [
                'new_package' => $newPackage,
                'new_client_id' => $newClient->id,
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to transfer package: '.$e->getMessage());
        }
    }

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

    public function downloadCertificate(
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

            if (! $detail) {
                return $this->notFound('This package has no details to generate a certificate.');
            }

            // Only allow download when the package detail is fully paid.
            if ($detail->payment_status !== 'fully_paid') {
                return $this->badRequest(
                    'Certificate is only available once the package is fully paid.'
                );
            }

            $beneficiary = $detail->beneficiary;
            $totalPaid = (float) ($detail->paymentInvoices
                ->where('status', 'paid')
                ->sum('amount_paid') ?? 0);

            $servicePackage = $clientPackage->servicePackage;

            // Issue the certificate number on first download and persist it;
            // every re-download then keeps the same number.
            if (empty($detail->certificate_no)) {
                $detail->certificate_no = 'CERT-'
                    .now()->format('Ymd').'-'
                    .strtoupper(Str::random(6));
                $detail->save();
            }

            $data = [
                'client' => $client,
                'package' => $clientPackage,
                'detail' => $detail,
                'beneficiary' => $beneficiary,
                'servicePackage' => $servicePackage,
                'total_paid' => $totalPaid,
                'generated_at' => now(),
                'certificate_no' => $detail->certificate_no,
                'package_no' => $clientPackage->package_no,
                'package_name' => $servicePackage?->name ?? 'Funeral Service Package',
                'client_full_name' => trim($client->f_name.' '.$client->m_name.' '.$client->l_name),
                'amount_in_words' => $this->amountInWords((float) $detail->total_amount),
            ];

            $pdf = Pdf::loadView('pdfs.package-certificate', $data)
                ->setPaper('a4', 'portrait')
                ->setOption('defaultFont', 'DejaVu Sans')
                ->setOption('isRemoteEnabled', false)
                ->setOption('isHtml5ParserEnabled', true);

            $pdfContent = $pdf->output();

            $filename = 'certificate-'
                .Str::slug($client->f_name.'-'.$client->l_name).'-'
                .$clientPackage->id.'.pdf';

            return response($pdfContent, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                'Content-Length' => strlen($pdfContent),
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to generate certificate: '.$e->getMessage());
        }
    }

    /**
     * Convert a numeric amount into words (e.g. 15000 -> "Fifteen Thousand Pesos Only").
     */
    private function amountInWords(float $amount): string
    {
        $ones = [
            0 => 'Zero', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four',
            5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
            10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen',
            14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen',
            17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen',
        ];
        $tens = [
            20 => 'Twenty', 30 => 'Thirty', 40 => 'Forty', 50 => 'Fifty',
            60 => 'Sixty', 70 => 'Seventy', 80 => 'Eighty', 90 => 'Ninety',
        ];

        $whole = (int) $amount;
        $cents = round(($amount - $whole) * 100);

        $convert = function ($num) use (&$convert, $ones, $tens) {
            if ($num < 20) {
                return $ones[$num] ?? '';
            }
            if ($num < 100) {
                return $tens[(int) ($num / 10) * 10]
                    .($num % 10 ? ' '.$ones[$num % 10] : '');
            }
            if ($num < 1000) {
                return $ones[(int) ($num / 100)].' Hundred'
                    .($num % 100 ? ' '.$convert($num % 100) : '');
            }
            if ($num < 1000000) {
                return $convert((int) ($num / 1000)).' Thousand'
                    .($num % 1000 ? ' '.$convert($num % 1000) : '');
            }

            return $convert((int) ($num / 1000000)).' Million'
                .($num % 1000000 ? ' '.$convert($num % 1000000) : '');
        };

        $words = $convert($whole);
        if ($cents > 0) {
            $words .= ' and '.$convert($cents).' Cents';
        }

        return trim($words).' Pesos Only';
    }

    /**
     * ===== HELPER METHODS =====
     **/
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

                // Recalculate client status whenever a package status changes.
                (new self)->recalculateClientStatus($package->client_id);
            }
        }
    }

    /**
     * Re-price a package detail and keep its payment plan in step.
     *
     * Used when the total changes without the package itself being edited —
     * e.g. a casket upgrade while filing a funeral case. Paid invoices are
     * preserved; the unpaid schedule follows the new total.
     */
    public static function applyDetailTotal(ClientPackageDetail $detail, float $totalAmount): void
    {
        $controller = new self;

        $detail->total_amount = round($totalAmount, 2);
        $detail->payment_amount = $controller->calculateAmountPerPayment(
            $detail->total_amount,
            $detail->payment_frequency,
            $detail->installment_term === null ? null : (int) $detail->installment_term
        );
        $detail->save();

        $controller->regenerateInvoicesForDetail($detail);
        self::updatePaymentStatus($detail);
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

    public function getConsolidatedInvoices(int $clientPackageDetailId): JsonResponse
    {
        try {
            $invoices = ConsolidatedPaymentInvoice::with('paymentInvoices')
                ->where('client_package_detail_id', $clientPackageDetailId)
                ->latest()
                ->get();

            return $this->ok('Consolidated payment invoices fetched successfully',
                ConsolidatedPaymentInvoiceResource::collection($invoices)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch consolidated invoices: '.$e->getMessage());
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
        return 'INV-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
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
