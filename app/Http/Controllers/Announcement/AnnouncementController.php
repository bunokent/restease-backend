<?php

namespace App\Http\Controllers\Announcement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\AnnounceRequests\CreateAnnouncementRequest;
use App\Http\Resources\AnnouncementResource;
use App\Models\Announcement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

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

    public function getAnnouncements(): JsonResponse
    {
        try {
            $announcements = Announcement::orderBy('created_at', 'desc')->get();

            return $this->ok('Announcements retrieved successfully', [
                'announcements' => AnnouncementResource::collection($announcements),
            ]);
        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function getAnnouncementById($id): JsonResponse
    {
        try {
            $announcement = Announcement::findOrFail($id);

            return $this->ok('Announcement retrieved successfully', [
                'announcement' => new AnnouncementResource($announcement),
            ]);
        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function updateAnnouncement(Request $request, $id): JsonResponse
    {
        try {
            $announcement = Announcement::findOrFail($id);

            $announcement->update($request->all());

            return $this->ok('Announcement updated successfully', [
                'announcement' => new AnnouncementResource($announcement),
            ]);
        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function updateAnnouncementStatus($id, $status): JsonResponse
    {
        try {
            $announcement = Announcement::findOrFail($id);

            $announcement->status = $status;
            $announcement->save();

            return $this->ok('Announcement status updated successfully', [
                'announcement' => new AnnouncementResource($announcement),
            ]);
        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function deleteAnnouncement($id): JsonResponse
    {
        try {
            $announcement = Announcement::findOrFail($id);
            $announcement->delete();

            return $this->ok('Announcement deleted successfully');
        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function getActiveAnnouncements(): JsonResponse
    {
        try {
            $announcements = Announcement::where('status', 'active')->orderBy('created_at', 'desc')->get();

            return $this->ok('Active announcements retrieved successfully', [
                'announcements' => AnnouncementResource::collection($announcements),
            ]);
        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }
}
