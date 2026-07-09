<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Requests\AnnounceRequests\CreateAnnouncementRequest;
use App\Models\Announcement;
use App\Http\Resources\AnnouncementResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;


class AnnouncementController extends ApiController
{
    //
  public function createAnnouncement(CreateAnnouncementRequest $request): JsonResponse
{
    try {
        $data = $request->validated();

        $announcement = DB::transaction(function () use ($data) {
            return Announcement::create($data);
        });

        return $this->created('Announcement created successfully', [
            'announcement' => new AnnouncementResource($announcement),
        ]);

    } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
}

   }

