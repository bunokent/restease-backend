<?php

namespace App\Http\Controllers\ResourceManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\ChapelRequests\CreateChapelRequest;
use App\Http\Requests\ChapelRequests\updateChapelRequest;
use App\Http\Requests\ChapelRequests\updateChapelStatus;
use App\Http\Resources\ChapelResource;
use App\Models\Chapel;
use App\Models\FuneralCase;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ChapelController extends ApiController
{
    /**
     * Ensure a chapel can be reserved by a case for the given span. Used by
     * the wake scheduling endpoint before a case is pointed at a chapel.
     *
     * @throws ValidationException
     */
    public static function assertBookable(
        Chapel $chapel,
        string $start,
        string $end,
        ?string $excludeCaseId = null
    ): void {
        if ($chapel->status !== 'available') {
            throw ValidationException::withMessages([
                'chapel_id' => 'The selected chapel is not available for booking.',
            ]);
        }

        $overlap = FuneralCase::query()
            ->where('chapel_id', $chapel->id)
            ->whereNotNull('wake_start_date')
            ->whereDate('wake_start_date', '<=', $end)
            ->whereRaw('COALESCE(interment_date, wake_start_date) >= ?', [$start])
            ->when($excludeCaseId, fn ($query) => $query->where('id', '!=', $excludeCaseId))
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'chapel_id' => 'The selected chapel is already reserved for those dates.',
            ]);
        }
    }

    public function createChapel(CreateChapelRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $chapel = DB::transaction(function () use ($data) {
                return Chapel::create($data);
            });

            return $this->created('Chapel created successfully', [
                'chapel' => new ChapelResource($chapel),
            ]);

        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function getChapelById(string $id): JsonResponse
    {
        try {
            $chapel = Chapel::findOrFail($id);

            return $this->ok('Chapel retrieved successfully', [
                'chapel' => new ChapelResource($chapel),
            ]);

        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function getAllChapels(): JsonResponse
    {
        try {
            $chapels = Chapel::all();

            return $this->ok('Chapels retrieved successfully', [
                'chapels' => ChapelResource::collection($chapels),
            ]);

        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function updateChapel(string $id, updateChapelRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $chapel = DB::transaction(function () use ($id, $data) {
                $chapel = Chapel::findOrFail($id);
                $chapel->update($data);

                return $chapel;
            });

            return $this->ok('Chapel updated successfully', [
                'chapel' => new ChapelResource($chapel),
            ]);

        } catch (Throwable $error) {
            return $this->dump($error->getMessage());
        }
    }

    public function updateChapelStatus(string $id, updateChapelStatus $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $chapel = DB::transaction(function () use ($id, $data) {
                $chapel = Chapel::findOrFail($id);
                $chapel->update(['status' => $data['status']]);

                return $chapel;
            });

            return $this->ok('Chapel status updated successfully', [
                'chapel' => new ChapelResource($chapel),
            ]);

        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    /**
     * Chapels that can host a wake for the given date range.
     *
     * A chapel is bookable when its operational status is `available` and no
     * existing funeral case already reserves it over the same span. The
     * reservation runs from the case's wake start date through its interment
     * date — the operational status itself is never changed per booking.
     */
    public function getAvailableChapels(Request $request): JsonResponse
    {
        try {
            $data = $request->validate([
                'wake_start_date' => ['required', 'date'],
                'interment_date' => ['required', 'date', 'after_or_equal:wake_start_date'],
                'exclude_case_id' => ['nullable', 'uuid', 'exists:funeral_cases,id'],
            ]);

            $start = Carbon::parse($data['wake_start_date'])->toDateString();
            $end = Carbon::parse($data['interment_date'])->toDateString();
            $excludeCaseId = $data['exclude_case_id'] ?? null;

            $chapels = Chapel::query()
                ->where('status', 'available')
                ->whereDoesntHave('funeralCases', function ($query) use ($start, $end, $excludeCaseId) {
                    $query
                        ->whereNotNull('wake_start_date')
                        ->whereDate('wake_start_date', '<=', $end)
                        ->whereRaw(
                            'COALESCE(interment_date, wake_start_date) >= ?',
                            [$start]
                        );

                    if ($excludeCaseId) {
                        $query->where('id', '!=', $excludeCaseId);
                    }
                })
                ->orderBy('name')
                ->get();

            return $this->ok('Available chapels retrieved successfully', [
                'chapels' => ChapelResource::collection($chapels),
            ]);

        } catch (Throwable $error) {
            return $this->internalServerError('Failed to retrieve available chapels: '.$error->getMessage());
        }
    }
}
