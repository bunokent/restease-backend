<?php

namespace App\Http\Controllers\CaseManagement;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\CaseManagement\AssignIntermentRequest;
use App\Http\Requests\CaseManagement\CompleteIntermentRequest;
use App\Http\Resources\IntermentAssignmentResource;
use App\Models\Employee;
use App\Models\FuneralCase;
use App\Models\IntermentAssignment;
use App\Models\Notification;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class IntermentAssignmentController extends ApiController
{
    /**
     * Admin/frontdesk assigns a driver and vehicle to a funeral case's
     * interment. The case must be ongoing and have an interment date and
     * place set. The driver must have the Driver role; the vehicle must
     * be available.
     */
    public function assign(
        AssignIntermentRequest $request,
        FuneralCase $funeralCase
    ): JsonResponse {
        try {
            if ($funeralCase->status !== 'ongoing') {
                return $this->forbidden(
                    'Interment can only be assigned to an ongoing case.'
                );
            }

            if (! $funeralCase->interment_date || ! $funeralCase->interment_place) {
                return $this->forbidden(
                    'Set the interment date and place before assigning a driver and vehicle.'
                );
            }

            $data = $request->validated();
            $user = Auth::user();
            $assigningEmployee = Employee::where('user_id', $user->id)->first();

            $driver = Employee::findOrFail($data['driver_id']);
            $vehicle = Vehicle::findOrFail($data['vehicle_id']);

            // ── Interment buffer check ───────────────────────────────────
            // A vehicle (paired with its driver) cannot be assigned to a new
            // interment if either already has an active assignment whose
            // interment time falls within the configured buffer window
            // (start-to-start) of the requested interment time.
            $bufferMinutes = (int) SystemSetting::get(
                'interment_buffer_minutes',
                60
            );

            $requestedDateTime = null;
            if ($funeralCase->interment_date && $funeralCase->interment_time) {
                $requestedDateTime = Carbon::parse(
                    $funeralCase->interment_date.' '.$funeralCase->interment_time
                );
            }

            $conflicts = [];

            if ($requestedDateTime) {
                $bufferStart = $requestedDateTime->copy()->subMinutes($bufferMinutes);
                $bufferEnd = $requestedDateTime->copy()->addMinutes($bufferMinutes);

                $conflicts = $this->findBufferConflicts(
                    $vehicle,
                    $driver,
                    $funeralCase,
                    $bufferStart,
                    $bufferEnd
                );
            }

            if (! empty($conflicts)) {
                $hasOverride = filled($data['override_reason'] ?? null);

                if (! $hasOverride) {
                    return response()->json([
                        'message' => 'The selected driver or vehicle already has an interment '.
                            'scheduled within '.$bufferMinutes.' minutes of this time. '.
                            'Provide an override_reason to force the assignment.',
                        'code' => 'interment_buffer_conflict',
                        'conflicts' => $conflicts,
                    ], 409);
                }

                // Store override info so the transaction can write it.
                $overrideReason = $data['override_reason'];
                $overriddenById = $assigningEmployee?->id;
                $overriddenAt = now();
            } else {
                $overrideReason = null;
                $overriddenById = null;
                $overriddenAt = null;
            }

            // Release the previously assigned vehicle (if any) back to
            // available so it can be re-assigned.
            $previousAssignment = $funeralCase->intermentAssignment;
            if ($previousAssignment && $previousAssignment->vehicle) {
                // Block re-assignment once the trip has started or finished.
                if (in_array($previousAssignment->status, [
                    IntermentAssignment::STATUS_PICKED_UP,
                    IntermentAssignment::STATUS_IN_TRANSIT,
                    IntermentAssignment::STATUS_COMPLETED,
                ], true)) {
                    return $this->forbidden(
                        'Cannot re-assign driver and vehicle. The interment trip has already started or been completed.'
                    );
                }

                $previousAssignment->vehicle->update([
                    'status' => Vehicle::STATUS_AVAILABLE,
                ]);
            }

            DB::transaction(function () use (
                $funeralCase,
                $driver,
                $vehicle,
                $assigningEmployee,
                $previousAssignment,
                $overrideReason,
                $overriddenById,
                $overriddenAt
            ) {
                if ($previousAssignment && $previousAssignment->status === IntermentAssignment::STATUS_ASSIGNED) {
                    // Update active assignment in place.
                    $previousAssignment->update([
                        'driver_id' => $driver->id,
                        'vehicle_id' => $vehicle->id,
                        'assigned_by' => $assigningEmployee?->id,
                        'assigned_at' => now(),
                        'picked_up_at' => null,
                        'in_transit_at' => null,
                        'completed_at' => null,
                        'confirmed_by' => null,
                        'completion_notes' => null,
                        'completion_photo_path' => null,
                        'failure_reason' => null,
                        'override_reason' => $overrideReason,
                        'overridden_by' => $overriddenById,
                        'overridden_at' => $overriddenAt,
                    ]);
                    $previousAssignment->load(['driver', 'vehicle']);
                    $assignment = $previousAssignment;
                } else {
                    // refused or failed — create a new assignment record to
                    // preserve history.
                    $assignment = IntermentAssignment::create([
                        'funeral_case_id' => $funeralCase->id,
                        'driver_id' => $driver->id,
                        'vehicle_id' => $vehicle->id,
                        'assigned_by' => $assigningEmployee?->id,
                        'status' => IntermentAssignment::STATUS_ASSIGNED,
                        'assigned_at' => now(),
                        'override_reason' => $overrideReason,
                        'overridden_by' => $overriddenById,
                        'overridden_at' => $overriddenAt,
                    ]);
                    $assignment->load(['driver', 'vehicle']);
                }
            });

            return $this->created(
                'Driver and vehicle assigned successfully.',
                new IntermentAssignmentResource(
                    IntermentAssignment::with(['driver', 'vehicle'])
                        ->where('funeral_case_id', $funeralCase->id)
                        ->firstOrFail()
                )
            );
        } catch (Throwable $e) {
            return $this->internalServerError(
                'Failed to assign interment: '.$e->getMessage()
            );
        }
    }

    /**
     * Find active interment assignments (for the given vehicle or driver)
     * whose interment datetime falls within the buffer window, excluding the
     * current case's own assignment. Returns conflict details for the API.
     */
    private function findBufferConflicts(
        Vehicle $vehicle,
        Employee $driver,
        FuneralCase $funeralCase,
        Carbon $bufferStart,
        Carbon $bufferEnd
    ): array {
        $conflicts = IntermentAssignment::whereIn('status', IntermentAssignment::ACTIVE_STATUSES)
            ->where(function ($query) use ($vehicle, $driver) {
                $query->where('vehicle_id', $vehicle->id)
                    ->orWhere('driver_id', $driver->id);
            })
            ->whereHas('funeralCase', function ($query) use ($funeralCase, $bufferStart, $bufferEnd) {
                $query->where('id', '!=', $funeralCase->id)
                    ->whereNotNull('interment_date')
                    ->whereNotNull('interment_time')
                    ->whereRaw(
                        "CAST(interment_date::text || ' ' || interment_time::text AS timestamp) BETWEEN ? AND ?",
                        [$bufferStart->toDateTimeString(), $bufferEnd->toDateTimeString()]
                    );
            })
            ->with(['funeralCase', 'driver', 'vehicle'])
            ->get()
            ->map(function ($assignment) {
                $case = $assignment->funeralCase;
                $dateTime = $case->interment_date.' '.$case->interment_time;

                return [
                    'assignment_id' => $assignment->id,
                    'case_number' => $case->case_number,
                    'interment_datetime' => $dateTime,
                    'driver' => $assignment->driver
                        ? trim($assignment->driver->f_name.' '.$assignment->driver->l_name)
                        : null,
                    'vehicle' => $assignment->vehicle
                        ? ($assignment->vehicle->plate_number ?? $assignment->vehicle->name)
                        : null,
                    'status' => $assignment->status,
                ];
            })
            ->values()
            ->all();

        return $conflicts;
    }

    /**
     * Eligible drivers — active employees with the Driver role.
     */
    public function drivers(): JsonResponse
    {
        try {
            $drivers = Employee::query()
                ->whereHas('user.roles', function ($query) {
                    $query->where('name', RoleName::Driver->value);
                })
                ->orderBy('f_name')
                ->get(['id', 'f_name', 'l_name', 'contact_number'])
                ->map(fn ($employee) => [
                    'id' => $employee->id,
                    'name' => trim($employee->f_name.' '.$employee->l_name),
                    'contact_number' => $employee->contact_number,
                ]);

            return $this->ok('Drivers fetched successfully.', $drivers);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch drivers: '.$e->getMessage());
        }
    }

    /**
     * Available vehicles — status = 'available'.
     */
    public function vehicles(Request $request): JsonResponse
    {
        try {
            $vehicles = Vehicle::available()
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'plate_number', 'color'])
                ->map(function ($vehicle) {
                    return [
                        'id' => $vehicle->id,
                        'name' => $vehicle->name,
                        'type' => $vehicle->type,
                        'plate_number' => $vehicle->plate_number,
                        'color' => $vehicle->color,
                    ];
                });

            return $this->ok('Vehicles fetched successfully.', $vehicles);
        } catch (Throwable $e) {
            return $this->internalServerError(
                'Failed to fetch vehicles: '.$e->getMessage()
            );
        }
    }

    /**
     * Driver's interment assignments — active and recently completed/failed.
     */
    public function driverIndex(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $employee = Employee::where('user_id', $user->id)->first();

            if (! $employee) {
                return $this->forbidden('No employee profile linked to your account.');
            }

            $scope = $request->query('scope', 'active');

            $statuses = $scope === 'history'
                ? [IntermentAssignment::STATUS_COMPLETED, IntermentAssignment::STATUS_FAILED, IntermentAssignment::STATUS_REFUSED]
                : [
                    IntermentAssignment::STATUS_ASSIGNED,
                    IntermentAssignment::STATUS_PICKED_UP,
                    IntermentAssignment::STATUS_IN_TRANSIT,
                ];

            $query = IntermentAssignment::with([
                'funeralCase.deceasedProfile',
                'funeralCase.chapel',
                'driver',
                'vehicle',
                'assignedBy',
                'confirmedBy',
            ])
                ->where('driver_id', $employee->id)
                ->whereIn('status', $statuses);

            if ($scope === 'history') {
                $query->orderByDesc('updated_at');
            } else {
                $query->orderBy('assigned_at', 'asc');
            }

            $assignments = $query->get();

            return $this->ok(
                'Interment assignments fetched successfully.',
                IntermentAssignmentResource::collection($assignments)
            );
        } catch (Throwable $e) {
            return $this->internalServerError(
                'Failed to fetch interment assignments: '.$e->getMessage()
            );
        }
    }

    /**
     * Driver confirms pickup of the deceased.
     * assigned → picked_up (starts the payable time frame).
     */
    public function pickUp(string $id): JsonResponse
    {
        return $this->transitionStatus(
            $id,
            IntermentAssignment::STATUS_ASSIGNED,
            IntermentAssignment::STATUS_PICKED_UP ?? 'picked_up',
            ['picked_up_at' => now()]
        );
    }

    /**
     * Shared transition helper for pick-up and start-transit.
     */
    private function transitionStatus(
        string $id,
        string $expectedStatus,
        string $newStatus,
        array $timestampUpdate
    ): JsonResponse {
        try {
            $assignment = IntermentAssignment::find($id);

            if (! $assignment) {
                return $this->notFound('Interment assignment not found.');
            }

            if ($assignment->status !== $expectedStatus) {
                return $this->forbidden(
                    "Cannot transition an interment with status '{$assignment->status}'. Expected '{$expectedStatus}'."
                );
            }

            $user = request()->user();
            $employee = Employee::where('user_id', $user->id)->first();

            if (! $employee || $employee->id !== $assignment->driver_id) {
                return $this->forbidden('Only the assigned driver can perform this action.');
            }

            $assignment->update([
                'status' => $newStatus,
                ...$timestampUpdate,
            ]);

            // Flip vehicle to in_use when the trip actually starts.
            if (in_array($newStatus, [IntermentAssignment::STATUS_PICKED_UP, IntermentAssignment::STATUS_IN_TRANSIT], true)) {
                $assignment->vehicle->update(['status' => Vehicle::STATUS_IN_USE]);
            }

            $assignment->load(['driver', 'vehicle']);

            return $this->ok(
                'Interment status updated successfully.',
                new IntermentAssignmentResource($assignment)
            );
        } catch (Throwable $e) {
            return $this->internalServerError(
                'Failed to update interment status: '.$e->getMessage()
            );
        }
    }

    /**
     * Driver starts transit to the interment place.
     * picked_up → in_transit.
     */
    public function startTransit(string $id): JsonResponse
    {
        return $this->transitionStatus(
            $id,
            IntermentAssignment::STATUS_PICKED_UP ?? 'picked_up',
            IntermentAssignment::STATUS_IN_TRANSIT,
            ['in_transit_at' => now()]
        );
    }

    /**
     * Driver confirms the interment is done.
     * in_transit → completed. Sets completed_at, confirmed_by, and
     * optionally stores a completion photo.
     */
    public function complete(
        CompleteIntermentRequest $request,
        string $id
    ): JsonResponse {
        try {
            $assignment = IntermentAssignment::find($id);

            if (! $assignment) {
                return $this->notFound('Interment assignment not found.');
            }

            if ($assignment->status !== IntermentAssignment::STATUS_IN_TRANSIT) {
                return $this->forbidden(
                    "Cannot complete an interment with status '{$assignment->status}'. Expected 'in_transit'."
                );
            }

            $user = $request->user();
            $employee = Employee::where('user_id', $user->id)->first();

            if (! $employee || $employee->id !== $assignment->driver_id) {
                return $this->forbidden('Only the assigned driver can complete this interment.');
            }

            $photoPath = null;
            if ($request->hasFile('completion_photo')) {
                $photoPath = $request->file('completion_photo')
                    ->store('interment-completions', 'public');
            }

            DB::transaction(function () use ($assignment, $employee, $photoPath, $request) {
                // Cremation-expense gate: a cremation case whose package does
                // not include cremation must have a cremation additional
                // expense recorded before it can be completed.
                $assignment->funeralCase->assertCremationExpenseSatisfied();

                $assignment->update([
                    'status' => IntermentAssignment::STATUS_COMPLETED,
                    'completed_at' => now(),
                    'confirmed_by' => $employee->id,
                    'completion_notes' => $request->input('completion_notes'),
                ]);

                if ($photoPath) {
                    $assignment->update(['completion_photo_path' => $photoPath]);
                }

                // Release the vehicle back to available.
                $assignment->vehicle->update(['status' => Vehicle::STATUS_AVAILABLE]);

                // Mark the funeral case as completed.
                $assignment->funeralCase->update(['status' => 'completed']);
            });

            $assignment->load(['driver', 'vehicle', 'confirmedBy']);

            return $this->ok(
                'Interment completed successfully.',
                new IntermentAssignmentResource($assignment)
            );
        } catch (Throwable $e) {
            return $this->internalServerError(
                'Failed to complete interment: '.$e->getMessage()
            );
        }
    }

    /**
     * Driver reports that the interment could not be completed.
     * assigned | picked_up | in_transit → failed.
     */
    public function fail(Request $request, string $id): JsonResponse
    {
        try {
            $assignment = IntermentAssignment::find($id);

            if (! $assignment) {
                return $this->notFound('Interment assignment not found.');
            }

            if (! in_array($assignment->status, IntermentAssignment::ACTIVE_STATUSES, true)) {
                return $this->forbidden(
                    "Cannot mark an interment with status '{$assignment->status}' as failed."
                );
            }

            $request->validate([
                'failure_reason' => ['required', 'string', 'max:500'],
            ]);

            // Capture case info before detaching the assignment from the case.
            $caseNumber = $assignment->funeralCase->case_number;
            $caseId = $assignment->funeralCase->id;

            DB::transaction(function () use ($assignment, $request) {
                $assignment->update([
                    'status' => IntermentAssignment::STATUS_FAILED,
                    'failure_reason' => $request->input('failure_reason'),
                ]);

                // Release the vehicle back to available.
                $assignment->vehicle->update(['status' => Vehicle::STATUS_AVAILABLE]);
            });

            $assignment->load(['driver', 'vehicle']);

            return $this->ok(
                'Interment marked as failed.',
                new IntermentAssignmentResource($assignment)
            );
        } catch (Throwable $e) {
            return $this->internalServerError(
                'Failed to mark interment as failed: '.$e->getMessage()
            );
        }
    }

    /**
     * Driver refuses an interment assignment.
     * assigned → refused. Vehicle is released back to available.
     * Notifies admin and frontdesk.
     */
    public function refuse(Request $request, string $id): JsonResponse
    {
        try {
            $assignment = IntermentAssignment::find($id);

            if (! $assignment) {
                return $this->notFound('Interment assignment not found.');
            }

            if ($assignment->status !== IntermentAssignment::STATUS_ASSIGNED) {
                return $this->forbidden(
                    "Cannot refuse an interment with status '{$assignment->status}'. Expected 'assigned'."
                );
            }

            $user = $request->user();
            $employee = Employee::where('user_id', $user->id)->first();

            if (! $employee || $employee->id !== $assignment->driver_id) {
                return $this->forbidden('Only the assigned driver can refuse this assignment.');
            }

            $request->validate([
                'refusal_reason' => ['required', 'string', 'max:500'],
            ]);

            // Capture case info before detaching the assignment from the case.
            $caseNumber = $assignment->funeralCase->case_number;
            $caseId = $assignment->funeralCase->id;

            DB::transaction(function () use ($assignment, $request) {
                $assignment->update([
                    'status' => IntermentAssignment::STATUS_REFUSED,
                    'failure_reason' => $request->input('refusal_reason'),
                ]);

                // Release the vehicle back to available.
                if ($assignment->vehicle) {
                    $assignment->vehicle->update(['status' => Vehicle::STATUS_AVAILABLE]);
                }
            });

            $assignment->load(['driver', 'vehicle']);

            // Notify admin and frontdesk users.
            $this->notifyAdminAndFrontdesk(
                'interment_refused',
                'Interment Assignment Refused',
                "Driver {$assignment->driver->name} has refused interment assignment #{$assignment->id} for case {$caseNumber}. Reason: {$request->input('refusal_reason')}",
                '/wake-schedule/'.$caseId
            );

            return $this->ok(
                'Interment assignment refused.',
                new IntermentAssignmentResource($assignment)
            );
        } catch (Throwable $e) {
            return $this->internalServerError(
                'Failed to refuse interment assignment: '.$e->getMessage()
            );
        }
    }

    /**
     * Create a notification for all admin and frontdesk users.
     */
    private function notifyAdminAndFrontdesk(
        string $type,
        string $title,
        string $message,
        string $resourcePath
    ): void {
        $users = User::whereHas('roles', function ($query) {
            $query->whereIn('name', [RoleName::Admin->value, RoleName::Frontdesk->value]);
        })->with('roles')->get();

        foreach ($users as $user) {
            $role = strtolower((string) $user->active_role);

            if (! in_array($role, ['admin', 'frontdesk'], true)) {
                $role = $user->roles->contains('name', RoleName::Admin->value) ? 'admin' : 'frontdesk';
            }

            Notification::create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'link' => "/{$role}{$resourcePath}",
                'is_read' => false,
            ]);
        }
    }

    /**
     * Driver requests re-assignment of their interment assignment.
     * Notifies admin and frontdesk to re-assign to another driver.
     */
    public function reassign(Request $request, string $id): JsonResponse
    {
        try {
            $assignment = IntermentAssignment::find($id);

            if (! $assignment) {
                return $this->notFound('Interment assignment not found.');
            }

            if ($assignment->status !== IntermentAssignment::STATUS_ASSIGNED) {
                return $this->forbidden(
                    "Cannot request re-assignment of an interment with status '{$assignment->status}'. Expected 'assigned'."
                );
            }

            $user = $request->user();
            $employee = Employee::where('user_id', $user->id)->first();

            if (! $employee || $employee->id !== $assignment->driver_id) {
                return $this->forbidden('Only the assigned driver can request re-assignment.');
            }

            $request->validate([
                'reassign_reason' => ['nullable', 'string', 'max:500'],
            ]);

            // Notify admin and frontdesk users.
            $this->notifyAdminAndFrontdesk(
                'interment_reassignment_requested',
                'Interment Re-assignment Requested',
                "Driver {$assignment->driver->name} has requested re-assignment of interment assignment #{$assignment->id} for case {$assignment->funeralCase->case_number}.".
                ($request->input('reassign_reason') ? " Reason: {$request->input('reassign_reason')}" : ''),
                '/wake-schedule/'.$assignment->funeralCase->id
            );

            return $this->ok(
                'Re-assignment requested. Admin and frontdesk have been notified.',
                new IntermentAssignmentResource($assignment)
            );
        } catch (Throwable $e) {
            return $this->internalServerError(
                'Failed to request re-assignment: '.$e->getMessage()
            );
        }
    }
}
