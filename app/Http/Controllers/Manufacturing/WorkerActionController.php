<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manufacturing;

use App\Actions\UpdateCasketStock;
use App\Enums\CasketInventoryLogType;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\Manufacturing\Concerns\HandlesManufacturing;
use App\Http\Requests\CasketRequests\CarpentRequest;
use App\Http\Requests\CasketRequests\DesignRequest;
use App\Http\Requests\CasketRequests\PaintRequest;
use App\Http\Requests\CasketRequests\StoreJobOrderRequest;
use App\Http\Resources\Manufacturing\JobOrderResource;
use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\ManufacturedCasket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class WorkerActionController extends ApiController
{
    use HandlesManufacturing;

    public function carpenterBuild(StoreJobOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can build caskets.');
        }

        $casket = Casket::find($validated['casket_id']);
        if (! $casket) {
            return $this->badRequest('Casket not found.');
        }

        $casketRequest = CasketRequest::create([
            'casket_id' => $validated['casket_id'],
            'deadline' => $validated['deadline'],
            'custom_size' => $validated['custom_size'] ?? null,
            'custom_color' => $validated['custom_color'] ?? null,
            'custom_price' => $validated['custom_price'] ?? null,
        ]);

        $serialNumber = 'SN-'.strtoupper(Str::random(8));

        ManufacturedCasket::create([
            'casket_request_id' => $casketRequest->id,
            'serial_num' => $serialNumber,
            'status' => ManufacturedCasket::STATUS_CARPENTED,
            'created_by' => $employee->id,
            'carpented' => now(),
            'carpenter_accepted_at' => now(),
        ]);

        $casketRequest->load(['casket', 'manufacturedCasket']);
        $this->notifyPainters($serialNumber, $this->getCasketName($casket));
        $casketRequest->load(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response()->setStatusCode(201);
    }

    public function acceptCarpent(CarpentRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can accept this job.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }
        if ($mc->status !== ManufacturedCasket::STATUS_PENDING) {
            return $this->badRequest('This casket is not in pending state.');
        }
        if (! is_null($mc->created_by) && $mc->created_by !== $employee->id) {
            return $this->unauthorized('This job is assigned to another carpenter.');
        }

        $mc->update(['status' => ManufacturedCasket::STATUS_CARPENTER_ACCEPTED, 'carpenter_accepted_at' => now(), 'created_by' => $employee->id]);
        $casketRequest->load(['casket', 'manufacturedCasket']);

        $casketName = $this->getCasketName($casketRequest->casket);
        $this->notifyAdmins('Carpenter accepted a job', "{$employee->f_name} {$employee->l_name} accepted {$mc->serial_num} ({$casketName}).", '/admin/manufacturing/job-orders');

        $casketRequest->load(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function carpent(CarpentRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can do this action.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }
        if ($mc->status !== ManufacturedCasket::STATUS_CARPENTER_ACCEPTED) {
            return $this->badRequest('You must accept the job before marking it done.');
        }

        $mc->update(['status' => ManufacturedCasket::STATUS_CARPENTED, 'created_by' => $employee->id, 'carpented' => now()]);
        $casketRequest->load(['casket', 'manufacturedCasket']);

        $this->notifyPainters($mc->serial_num, $this->getCasketName($casketRequest->casket));

        $casketRequest->load(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function acceptPaint(PaintRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can accept this job.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }
        if ($mc->status !== ManufacturedCasket::STATUS_CARPENTED) {
            return $this->badRequest('Carpentry is not finished yet.');
        }
        if (! is_null($mc->painted_by) && $mc->painted_by !== $employee->id) {
            return $this->unauthorized('This job is assigned to another painter.');
        }

        $mc->update(['status' => ManufacturedCasket::STATUS_PAINTER_ACCEPTED, 'painter_accepted_at' => now(), 'painted_by' => $employee->id]);
        $casketRequest->load(['casket', 'manufacturedCasket']);

        $this->notifyUser($this->userFromEmployee($mc->carpenter), 'job_accepted', 'Your casket was accepted for painting', "{$mc->serial_num} was accepted by painter {$employee->f_name} {$employee->l_name}.", '/carpenter/history');

        $casketRequest->load(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function paint(PaintRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can do this action.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }
        if ($mc->status !== ManufacturedCasket::STATUS_PAINTER_ACCEPTED) {
            return $this->badRequest('You must accept the job before marking it done.');
        }

        $mc->update(['status' => ManufacturedCasket::STATUS_PAINTED, 'painted_by' => $employee->id, 'painted' => now()]);
        $casketRequest->load(['casket', 'manufacturedCasket']);

        $this->notifyDesigners($mc->serial_num, $this->getCasketName($casketRequest->casket));

        $casketRequest->load(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function acceptDesign(DesignRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can accept this job.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }
        if ($mc->status !== ManufacturedCasket::STATUS_PAINTED) {
            return $this->badRequest('Painting is not finished yet.');
        }
        if (! is_null($mc->designed_by) && $mc->designed_by !== $employee->id) {
            return $this->unauthorized('This job is assigned to another designer.');
        }

        $mc->update(['status' => ManufacturedCasket::STATUS_DESIGNER_ACCEPTED, 'designer_accepted_at' => now(), 'designed_by' => $employee->id]);
        $casketRequest->load(['casket', 'manufacturedCasket']);

        $this->notifyUser($this->userFromEmployee($mc->painter), 'job_accepted', 'Your casket was accepted for design', "{$mc->serial_num} was accepted by designer {$employee->f_name} {$employee->l_name}.", '/painter/history');

        $casketRequest->load(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function design(DesignRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can do this action.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }
        if ($mc->status !== ManufacturedCasket::STATUS_DESIGNER_ACCEPTED) {
            return $this->badRequest('You must accept the job before marking it done.');
        }

        $mc->update(['status' => ManufacturedCasket::STATUS_DONE, 'designed_by' => $employee->id, 'designed' => now()]);

        $casket = $casketRequest->casket;
        if ($casket) {
            app(UpdateCasketStock::class)->execute(
                casket: $casket,
                stockChange: 1,
                logType: CasketInventoryLogType::Adjustment,
                note: "Manufactured Casket Completed - SN: {$mc->serial_num}"
            );
        }

        $casketRequest->load(['casket', 'manufacturedCasket']);
        $casketName = $this->getCasketName($casketRequest->casket);

        foreach ([$mc->carpenter, $mc->painter] as $worker) {
            $role = $worker === $mc->carpenter ? 'carpenter' : 'painter';
            $this->notifyUser($this->userFromEmployee($worker), 'job_completed', 'Casket fully completed', "{$mc->serial_num} ({$casketName}) has been fully designed and marked done.", "/{$role}/history");
        }

        $this->notifyAdmins('Job order fully completed', "{$mc->serial_num} ({$casketName}) has completed the entire pipeline.", '/admin/manufacturing/job-orders');

        $casketRequest->load(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response();
    }
}
