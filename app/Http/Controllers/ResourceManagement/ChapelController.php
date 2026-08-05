<?php

namespace App\Http\Controllers\ResourceManagement;

use App\Http\Controllers\ApiController;
use Illuminate\Http\Request;
use App\Http\Requests\ChapelRequests\CreateChapelRequest;
use App\Models\Chapel;
use App\Http\Resources\ChapelResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;

class ChapelController extends ApiController
{
    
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
}
