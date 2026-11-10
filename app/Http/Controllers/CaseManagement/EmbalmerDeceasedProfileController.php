<?php

declare(strict_types=1);

namespace App\Http\Controllers\CaseManagement;

use App\Http\Controllers\ApiController;
use App\Http\Resources\DeceasedProfileResource;
use App\Models\DeceasedProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class EmbalmerDeceasedProfileController extends ApiController
{
    /**
     * Deceased profiles assigned to the authenticated embalmer.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $employee = Auth::user()?->employee;

            if (! $employee) {
                return $this->notFound('No employee record linked to your account.');
            }

            $search = trim((string) $request->query('search', ''));

            $query = DeceasedProfile::with(['embalmer', 'bodyRetrievals'])
                ->assignedTo($employee->id)
                ->orderByRaw('LOWER(l_name) ASC')
                ->orderByRaw('LOWER(f_name) ASC');

            if ($search !== '') {
                $term = '%'.strtolower($search).'%';
                $query->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(f_name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(l_name) LIKE ?', [$term]);
                });
            }

            $profiles = $query->paginate(10);

            $paginator = $profiles->toArray();
            $paginator['data'] = DeceasedProfileResource::collection($profiles->items())->resolve();

            return $this->ok('Assigned deceased profiles fetched successfully.', $paginator);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch assigned deceased profiles: '.$e->getMessage());
        }
    }

    /**
     * Mark the embalming for a deceased profile as completed.
     * Only the assigned embalmer may complete their own assignments.
     */
    public function complete(Request $request, string $id): JsonResponse
    {
        try {
            $employee = Auth::user()?->employee;

            if (! $employee) {
                return $this->notFound('No employee record linked to your account.');
            }

            /** @var DeceasedProfile|null $profile */
            $profile = DeceasedProfile::assignedTo($employee->id)->find($id);

            if (! $profile) {
                return $this->notFound('Assigned deceased profile not found.');
            }

            if ($profile->embalming_status === 'completed') {
                return $this->unprocessableEntity([
                    'errors' => [
                        'embalming_status' => [
                            'Embalming for this deceased is already completed.',
                        ],
                    ],
                ]);
            }

            $profile->update([
                'embalming_status' => 'completed',
                'completed_at' => now(),
            ]);

            $profile->load('embalmer');

            return $this->ok(
                'Embalming marked as completed.',
                new DeceasedProfileResource($profile)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to complete embalming: '.$e->getMessage());
        }
    }
}
