<?php

namespace App\Http\Controllers\Announcement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\AnnounceRequests\CreateAnnouncementRequest;
use App\Http\Requests\AnnounceRequests\UpdateAnnouncementRequest;
use App\Http\Resources\AnnouncementResource;
use App\Http\Resources\RoleResource;
use App\Models\Announcement;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class AnnouncementController extends ApiController
{
    public function getRoles(): JsonResponse
    {
        try {
            $roles = Role::orderBy('name')->get([
                'id',
                'name',
            ]);

            return $this->ok('Roles retrieved successfully', [
                'roles' => RoleResource::collection($roles),
            ]);
        } catch (Throwable $error) {
            return $this->dump($error->getMessage());
        }
    }

    //
    public function createAnnouncement(CreateAnnouncementRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $announcement = DB::transaction(function () use ($data) {
                $roleIds = $data['role_ids'] ?? [];
                unset($data['role_ids']);

                $announcement = Announcement::create($data);

                // Only attach roles if the announcement isn't global
                if (! $announcement->is_global && ! empty($roleIds)) {
                    $announcement->roles()->sync($roleIds);
                }

                return $announcement->load('roles');
            });

            return $this->created('Announcement created successfully', [
                'announcement' => new AnnouncementResource($announcement),
            ]);

        } catch (Throwable $error) {
            return $this->dump($error->getMessage());
        }
    }

    public function getAnnouncements(): JsonResponse
    {
        try {
            $announcements = Announcement::with('roles')
                ->orderBy('created_at', 'desc')
                ->get();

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

    public function updateAnnouncement(UpdateAnnouncementRequest $request, $id): JsonResponse
    {
        try {
            $announcement = Announcement::findOrFail($id);

            $validated = $request->validated();

            DB::transaction(function () use ($announcement, $validated) {
                // Pull role_ids out so they don't get passed to update()
                $roleIds = $validated['role_ids'] ?? [];
                unset($validated['role_ids']);

                $announcement->update($validated);

                // Handle role sync based on global flag
                if ($announcement->is_global) {
                    // Global announcement → remove any role assignments
                    $announcement->roles()->detach();
                } else {
                    // Role-specific → sync selected roles
                    $announcement->roles()->sync($roleIds);
                }
            });

            // Reload with roles relationship
            $announcement->refresh()->load('roles');

            return $this->ok('Announcement updated successfully', [
                'announcement' => new AnnouncementResource($announcement),
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (Throwable $error) {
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

    public function getActiveAnnouncements(Request $request): JsonResponse
    {
        try {
            $now = now();
            $user = $request->user();

            // Guests: no roles. Logged-in: their role IDs
            $roleIds = $user?->roles?->pluck('id') ?? [];

            $announcements = Announcement::query()
                ->where('status', 'active')
                ->where('publish_date', '<=', $now)
                ->where('expiry_date', '>=', $now)
                ->where(function ($q) use ($roleIds) {
                    // Everyone sees global announcements
                    $q->where('is_global', true);

                    // Logged-in users also see their role-targeted ones
                    if (! empty($roleIds)) {
                        $q->orWhereHas('roles', fn ($r) => $r->whereIn('roles.id', $roleIds)
                        );
                    }
                })
                ->orderBy('is_pinned', 'desc')
                ->orderBy('publish_date', 'desc')
                ->get();

            return $this->ok('Active announcements retrieved successfully', [
                'announcements' => AnnouncementResource::collection($announcements),
            ]);
        } catch (Throwable $error) {
            return $this->dump($error->getMessage());
        }
    }
}
