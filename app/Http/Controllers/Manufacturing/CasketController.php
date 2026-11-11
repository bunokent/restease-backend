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
        $caskets = Casket::latest();

        // Return all records when ?all=1 is passed (used by the dashboard for full stats/catalog).
        if (request()->boolean('all')) {
            $caskets = $caskets->get();

            return CasketResource::collection($caskets)->response();
        }

        $caskets = $caskets->paginate(15);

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

        // ✅ Handle the image uploads (up to five images)
        $imagePaths = $this->storeCasketImages($request);

        if ($imagePaths !== []) {
            $validated['image_paths'] = $imagePaths;
            // Keep the legacy single-image column in sync with the first image
            $validated['image_path'] = $imagePaths[0];
        }

        unset($validated['image'], $validated['images']);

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

        // Start with current image paths (include legacy image_path for safety)
        $currentPaths = $casket->image_paths ?? [];
        if ($casket->image_path && ! in_array($casket->image_path, $currentPaths)) {
            $currentPaths[] = $casket->image_path;
        }

        // ✅ Remove images marked for deletion by the user
        $removeImages = $request->input('remove_images', []);
        if (is_array($removeImages) && $removeImages !== []) {
            foreach ($removeImages as $path) {
                Storage::disk('public')->delete($path);
                $currentPaths = array_values(array_filter($currentPaths, fn ($p) => $p !== $path));
            }
        }

        // ✅ Add newly uploaded images (up to five total)
        $newImagePaths = $this->storeCasketImages($request);
        $currentPaths = array_merge($currentPaths, $newImagePaths);
        $currentPaths = array_slice(array_unique($currentPaths), 0, 5);

        if ($currentPaths !== []) {
            $validated['image_paths'] = $currentPaths;
            $validated['image_path'] = $currentPaths[0];
        }

        unset($validated['image'], $validated['images'], $validated['remove_images']);

        $casket->update($validated);

        return (new CasketResource($casket))->response();
    }

    public function destroy(Casket $casket): JsonResponse
    {
        if ($casket->casketRequests()->exists()) {
            return $this->badRequest('Cannot delete casket with existing production requests.');
        }

        // ✅ Delete the image files from storage before deleting the record
        $this->deleteCasketImages($casket);

        $casket->delete();

        return response()->json(null, 204);
    }

    /**
     * Store up to five uploaded casket images and return their paths.
     *
     * @return array<int, string>
     */
    private function storeCasketImages(StoreCasketRequest|UpdateCasketRequest $request): array
    {
        $files = [];

        if ($request->hasFile('images')) {
            $files = array_merge($files, $request->file('images'));
        }

        if ($request->hasFile('image')) {
            $files[] = $request->file('image');
        }

        return array_map(
            static fn ($file): string => $file->store('casket_images', 'public'),
            array_slice($files, 0, 5)
        );
    }

    private function deleteCasketImages(Casket $casket): void
    {
        $paths = $casket->image_paths ?? [];

        if ($casket->image_path) {
            $paths[] = $casket->image_path;
        }

        foreach (array_unique($paths) as $path) {
            Storage::disk('public')->delete($path);
        }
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
