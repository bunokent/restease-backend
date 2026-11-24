<?php

declare(strict_types=1);

namespace App\Http\Controllers\PlanManagement;

use App\Actions\CreateClientPackage;
use App\Actions\GenerateToken;
use App\Actions\ProcessClientPackagePayment;
use App\Actions\SendVerificationEmail;
use App\Enums\RoleName;
use App\Enums\TokenType;
use App\Http\Controllers\ApiController;
use App\Http\Requests\PlanRequests\ApprovePreRegistrationRequest;
use App\Http\Requests\PlanRequests\CancelPreOrderRequest;
use App\Http\Requests\PlanRequests\CreatePreRegistrationRequest;
use App\Http\Requests\PlanRequests\IndexPreRegistrationRequest;
use App\Http\Requests\PlanRequests\PreOrderRequest;
use App\Http\Requests\PlanRequests\RejectPreRegistrationRequest;
use App\Http\Resources\ClientResource;
use App\Http\Resources\PreRegistrationResource;
use App\Models\Client;
use App\Models\PreRegistration;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PreRegistrationController extends ApiController
{
    private const RELATIONS = [
        'client',
        'servicePackage',
        'clientPackage.clientPackageDetails.paymentInvoices',
    ];

    /** Public: a visitor submits their details for review. */
    public function store(CreatePreRegistrationRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (! empty($data['email'])
            && PreRegistration::where('email', $data['email'])->where('status', 'pending')->exists()) {
            return $this->badRequest('A pending pre-registration already exists for this email.');
        }

        $preRegistration = PreRegistration::create([
            'applicant_type' => 'visitor',
            'status' => 'pending',
            'service_package_id' => $data['service_package_id'],
            'payment_frequency' => $data['payment_frequency'],
            'installment_term' => $data['installment_term'] ?? null,
            'f_name' => $data['f_name'],
            'l_name' => $data['l_name'],
            'm_name' => $data['m_name'] ?? null,
            'sex' => $data['sex'],
            'dob' => $data['dob'],
            'address' => $data['address'],
            'contact_number' => $data['contact_number'],
            'email' => $data['email'] ?? null,
            'civil_status' => $data['civil_status'],
            'beneficiary_name' => $data['beneficiary']['name'] ?? null,
            'beneficiary_birthdate' => $data['beneficiary']['beneficiary_birthdate'] ?? null,
            'beneficiary_relationship' => $data['beneficiary']['beneficiary_relationship'] ?? null,
        ]);

        return $this->created('Pre-registration submitted for review', [
            'pre_registration' => new PreRegistrationResource($preRegistration->load('servicePackage')),
        ]);
    }

    /** Authenticated client: a lightweight pre-order for an extra package. */
    public function preOrder(PreOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $client = $this->currentClient();

        if (! $client) {
            return $this->notFound('Client profile not found for this user');
        }

        if (PreRegistration::where('client_id', $client->id)
            ->where('service_package_id', $data['service_package_id'])
            ->where('status', 'pending')
            ->exists()) {
            return $this->badRequest('You already have a pending pre-order for this package.');
        }

        $preRegistration = PreRegistration::create([
            'applicant_type' => 'client',
            'status' => 'pending',
            'client_id' => $client->id,
            'service_package_id' => $data['service_package_id'],
            'payment_frequency' => $data['payment_frequency'],
            'installment_term' => $data['installment_term'] ?? null,
        ]);

        return $this->created('Pre-order submitted for review', [
            'pre_registration' => new PreRegistrationResource($preRegistration->load(self::RELATIONS)),
        ]);
    }

    /** Authenticated client: cancel their own pending pre-order with a reason. */
    public function cancelPreOrder(string $id, CancelPreOrderRequest $request): JsonResponse
    {
        $client = $this->currentClient();

        if (! $client) {
            return $this->notFound('Client profile not found for this user');
        }

        $preRegistration = PreRegistration::where('id', $id)
            ->where('applicant_type', 'client')
            ->where('client_id', $client->id)
            ->first();

        if (! $preRegistration) {
            return $this->notFound('Pre-order not found');
        }

        if ($preRegistration->status !== 'pending') {
            return $this->badRequest('Only pending pre-orders can be cancelled.');
        }

        $preRegistration->update([
            'status' => 'cancelled',
            'cancellation_reason' => $request->validated()['cancellation_reason'],
            'cancelled_at' => now(),
            'remarks' => null,
            'rejection_reason' => null,
        ]);

        return $this->ok('Pre-order cancelled', [
            'pre_registration' => new PreRegistrationResource($preRegistration->load(self::RELATIONS)),
        ]);
    }

    /** Authenticated client: their own submissions and review outcomes. */
    public function mine(): JsonResponse
    {
        $client = $this->currentClient();

        if (! $client) {
            return $this->notFound('Client profile not found for this user');
        }

        $preRegistrations = PreRegistration::with(self::RELATIONS)
            ->where('client_id', $client->id)
            ->latest()
            ->get();

        return $this->ok('Pre-orders fetched successfully', [
            'pre_registrations' => PreRegistrationResource::collection($preRegistrations),
        ]);
    }

    /**
     * Admin/frontdesk: review queue.
     *
     * `applicant_type=visitor` is the pre-registration queue;
     * `applicant_type=client` is the pre-order queue. Omitting it keeps the
     * legacy combined queue. Counts always follow the same filter.
     */
    public function index(IndexPreRegistrationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $status = $data['status'] ?? 'pending';
        $applicantType = $data['applicant_type'] ?? null;

        $query = PreRegistration::with(self::RELATIONS);

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($applicantType) {
            $query->where('applicant_type', $applicantType);
        }

        $preRegistrations = $query->latest()->get();

        $countsQuery = PreRegistration::query();

        if ($applicantType) {
            $countsQuery->where('applicant_type', $applicantType);
        }

        return $this->ok('Pre-registrations fetched successfully', [
            'pre_registrations' => PreRegistrationResource::collection($preRegistrations),
            'counts' => [
                'pending' => (clone $countsQuery)->where('status', 'pending')->count(),
                'approved' => (clone $countsQuery)->where('status', 'approved')->count(),
                'rejected' => (clone $countsQuery)->where('status', 'rejected')->count(),
                'cancelled' => (clone $countsQuery)->where('status', 'cancelled')->count(),
            ],
        ]);
    }

    /** Admin/frontdesk: one submission. */
    public function show(string $id): JsonResponse
    {
        $preRegistration = PreRegistration::with(self::RELATIONS)->find($id);

        if (! $preRegistration) {
            return $this->notFound('Pre-registration not found');
        }

        return $this->ok('Pre-registration fetched successfully', [
            'pre_registration' => new PreRegistrationResource($preRegistration),
        ]);
    }

    /**
     * Admin/frontdesk approval: create the client (visitors) and/or the client
     * package, record the initial payment, then close the review.
     */
    public function approve(
        string $id,
        ApprovePreRegistrationRequest $request,
        GenerateToken $generateToken,
        SendVerificationEmail $sendVerificationEmail
    ): JsonResponse {
        $preRegistration = PreRegistration::find($id);

        if (! $preRegistration) {
            return $this->notFound('Pre-registration not found');
        }

        if ($preRegistration->status !== 'pending') {
            return $this->badRequest('Only pending pre-registrations can be reviewed.');
        }

        if ($preRegistration->applicant_type === 'visitor'
            && $preRegistration->email
            && Client::where('email', $preRegistration->email)->exists()) {
            return $this->badRequest('A client with this email already exists.');
        }

        $data = $request->validated();
        $newUser = null;
        $client = null;

        try {
            $clientPackage = DB::transaction(function () use (
                $preRegistration,
                $data,
                &$newUser,
                &$client
            ) {
                if ($preRegistration->applicant_type === 'visitor') {
                    if ($preRegistration->email) {
                        $newUser = User::create([
                            'email' => $preRegistration->email,
                            'password' => Hash::make(Str::random(64)),
                        ]);

                        $clientRole = Role::where('name', RoleName::Client->value)->first();

                        if ($clientRole) {
                            $newUser->roles()->attach($clientRole->id, ['default' => true]);
                            $newUser->update([
                                'active_role' => $clientRole->name,
                                'active_role_display' => $clientRole->display_name,
                            ]);
                        }
                    }

                    $client = Client::create([
                        'user_id' => $newUser?->id,
                        'f_name' => $preRegistration->f_name,
                        'l_name' => $preRegistration->l_name,
                        'm_name' => $preRegistration->m_name,
                        'sex' => $preRegistration->sex,
                        'dob' => $preRegistration->dob,
                        'address' => $preRegistration->address,
                        'contact_number' => $preRegistration->contact_number,
                        'email' => $preRegistration->email,
                        'civil_status' => $preRegistration->civil_status,
                        'status' => 'active',
                    ]);
                } else {
                    $client = Client::find($preRegistration->client_id);

                    if (! $client) {
                        throw new RuntimeException('Client not found for this pre-order.');
                    }
                }

                $beneficiary = $preRegistration->beneficiary_name ? [
                    'name' => $preRegistration->beneficiary_name,
                    'beneficiary_birthdate' => $preRegistration->beneficiary_birthdate,
                    'beneficiary_relationship' => $preRegistration->beneficiary_relationship,
                ] : null;

                $clientPackage = app(CreateClientPackage::class)->execute($client, [
                    'service_package_id' => $preRegistration->service_package_id,
                    'payment_frequency' => $preRegistration->payment_frequency,
                    'installment_term' => $preRegistration->installment_term,
                ], $beneficiary);

                $detail = $clientPackage->clientPackageDetails()->first();

                if (! $detail) {
                    throw new RuntimeException('Client package detail was not created.');
                }

                app(ProcessClientPackagePayment::class)->execute($detail, [
                    'payment_method' => $data['payment_method'] ?? 'cash',
                    'account_name' => $data['account_name'] ?? null,
                    'reference_number' => $data['reference_number'] ?? null,
                    'bank_name' => $data['bank_name'] ?? null,
                    'card_type' => $data['card_type'] ?? null,
                    'check_number' => $data['check_number'] ?? null,
                    'check_date' => $data['check_date'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]);

                $preRegistration->update([
                    'status' => 'approved',
                    'client_id' => $client->id,
                    'client_package_id' => $clientPackage->id,
                    'reviewed_by' => Auth::id(),
                    'reviewed_at' => now(),
                    'remarks' => $data['remarks'] ?? null,
                    'rejection_reason' => null,
                ]);

                return $clientPackage;
            });
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to approve pre-registration: '.$e->getMessage());
        }

        if ($newUser) {
            try {
                $token = $generateToken->execute($newUser, TokenType::Setup->value);
                $sendVerificationEmail->execute(
                    $newUser,
                    $token,
                    [RoleName::Client->value],
                    $client->f_name
                );
            } catch (Throwable $e) {
                // Approval succeeded; a mail outage must not roll it back.
                report($e);
            }
        }

        return $this->ok('Pre-registration approved successfully', [
            'pre_registration' => new PreRegistrationResource($preRegistration->load(self::RELATIONS)),
            'client' => new ClientResource($client->load('clientPackages')),
        ]);
    }

    /** Admin/frontdesk rejection with a required reason. */
    public function reject(string $id, RejectPreRegistrationRequest $request): JsonResponse
    {
        $preRegistration = PreRegistration::find($id);

        if (! $preRegistration) {
            return $this->notFound('Pre-registration not found');
        }

        if ($preRegistration->status !== 'pending') {
            return $this->badRequest('Only pending pre-registrations can be reviewed.');
        }

        $preRegistration->update([
            'status' => 'rejected',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
            'rejection_reason' => $request->validated()['rejection_reason'],
            'remarks' => null,
        ]);

        return $this->ok('Pre-registration rejected', [
            'pre_registration' => new PreRegistrationResource($preRegistration->load(self::RELATIONS)),
        ]);
    }

    private function currentClient(): ?Client
    {
        $userId = Auth::id();

        if (! $userId) {
            return null;
        }

        return Client::where('user_id', $userId)->first();
    }
}
