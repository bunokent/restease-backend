<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manufacturing;

use App\Http\Controllers\ApiController;
use App\Http\Requests\CasketRequests\StoreCasketRequest;
use App\Http\Requests\CasketRequests\UpdateCasketRequest;
use App\Http\Resources\Manufacturing\CasketOptionResource;
use App\Http\Resources\Manufacturing\CasketResource;
use App\Http\Resources\Manufacturing\ProductionRequestResource;
use App\Models\Casket;
use App\Models\CasketRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage; // ✅ Added for deleting files

class CasketController extends ApiController
{
    public function index(): JsonResponse
    {
        $caskets = Casket::latest()->paginate(15);

        return CasketResource::collection($caskets)->response();
    }

    public function options(): JsonResponse
    {
        $caskets = Casket::orderBy('type')->get();

        return CasketOptionResource::collection($caskets)->response();
    }

    public function store(StoreCasketRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // ✅ Handle the image upload
        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('casket_images', 'public');
        }

        $casket = Casket::create($validated);

        return (new CasketResource($casket))->response()->setStatusCode(201);
    }

    public function show(Casket $casket): JsonResponse
    {
        return (new CasketResource($casket))->response();
    }

    public function update(UpdateCasketRequest $request, Casket $casket): JsonResponse
    {
        $validated = $request->validated();

        // ✅ Handle the new image upload
        if ($request->hasFile('image')) {
            // Delete the old image if it exists
            if ($casket->image_path) {
                Storage::disk('public')->delete($casket->image_path);
            }
            // Save the new one
            $validated['image_path'] = $request->file('image')->store('casket_images', 'public');
        }

        $casket->update($validated);

        return (new CasketResource($casket))->response();
    }

    public function destroy(Casket $casket): JsonResponse
    {
        if ($casket->casketRequests()->exists()) {
            return $this->badRequest('Cannot delete casket with existing production requests.');
        }

        // ✅ Delete the image file from storage before deleting the record
        if ($casket->image_path) {
            Storage::disk('public')->delete($casket->image_path);
        }

        $casket->delete();

        return response()->json(null, 204);
    }

    public function productionHistory(Casket $casket): JsonResponse
    {
        $history = CasketRequest::with(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer'])
            ->where('casket_id', $casket->id)
            ->latest()
            ->paginate(10);

        return ProductionRequestResource::collection($history)->response();
    }
}
