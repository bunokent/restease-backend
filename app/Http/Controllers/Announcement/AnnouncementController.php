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
use Throwable;

class AnnouncementController extends ApiController
{
    /** @var list<string> */
    private const STATUSES = ['draft', 'active', 'archived'];

    /** @var list<string> */
    private const SORTABLE = ['created_at', 'publish_date', 'expiry_date', 'title', 'type'];

    public function getRoles(): JsonResponse
    {
        try {
            $roles = Role::orderBy('name')->get(['id', 'name']);

            return $this->ok('Roles retrieved successfully', [
                'roles' => RoleResource::collection($roles),
            ]);
        } catch (Throwable $error) {
            report($error);

            return $this->internalServerError('Failed to retrieve roles.');
        }
    }

    public function createAnnouncement(CreateAnnouncementRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();

            $announcement = DB::transaction(function () use ($validated) {
                $roleIds = $validated['role_ids'] ?? [];
                unset($validated['role_ids']);

                $announcement = Announcement::create($validated);

                // Only role-targeted announcements keep role assignments.
                if (! $announcement->is_global && ! empty($roleIds)) {
                    $announcement->roles()->sync($roleIds);
                }

                return $announcement->load('roles');
            });

            return $this->created('Announcement created successfully', [
                'announcement' => new AnnouncementResource($announcement),
            ]);
        } catch (Throwable $error) {
            report($error);

            return $this->internalServerError('Failed to create announcement.');
        }
    }

    public function getAnnouncements(Request $request): JsonResponse
    {
        try {
            $query = Announcement::with('roles');

            if ($type = $request->query('type')) {
                $query->where('type', $type);
            }

            if ($status = $request->query('status')) {
                $query->where('status', $status);
            }

            if ($request->has('is_pinned')) {
                $query->where('is_pinned', $request->boolean('is_pinned'));
            }

            if ($search = $request->query('search')) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('title', 'like', "%{$search}%")
                        ->orWhere('content', 'like', "%{$search}%");
                });
            }

            if ($from = $request->query('from_date')) {
                $query->where('publish_date', '>=', $from);
            }

            if ($to = $request->query('to_date')) {
                $query->where('publish_date', '<=', $to);
            }

            $sortBy = in_array($request->query('sort_by'), self::SORTABLE, true)
                ? $request->query('sort_by')
                : 'created_at';

            $sortOrder = $request->query('sort_order') === 'asc' ? 'asc' : 'desc';

            $announcements = $query
                ->orderBy('is_pinned', 'desc')
                ->orderBy($sortBy, $sortOrder)
                ->paginate((int) ($request->query('limit') ?: 10));

            return $this->ok('Announcements retrieved successfully', [
                'announcements' => AnnouncementResource::collection($announcements),
                'meta' => [
                    'current_page' => $announcements->currentPage(),
                    'last_page' => $announcements->lastPage(),
                    'per_page' => $announcements->perPage(),
                    'total' => $announcements->total(),
                ],
            ]);
        } catch (Throwable $error) {
            report($error);

            return $this->internalServerError('Failed to retrieve announcements.');
        }
    }

    public function getAnnouncementById($id): JsonResponse
    {
        $announcement = Announcement::find($id);

        if (! $announcement) {
            return $this->notFound('Announcement not found.');
        }

        return $this->ok('Announcement retrieved successfully', [
            'announcement' => new AnnouncementResource($announcement->load('roles')),
        ]);
    }

    public function updateAnnouncement(UpdateAnnouncementRequest $request, $id): JsonResponse
    {
        $announcement = Announcement::find($id);

        if (! $announcement) {
            return $this->notFound('Announcement not found.');
        }

        try {
            $validated = $request->validated();

            DB::transaction(function () use ($announcement, $validated) {
                // Pull role_ids out so they don't get passed to update().
                $roleIds = $validated['role_ids'] ?? [];
                unset($validated['role_ids']);

                $announcement->update($validated);

                if ($announcement->is_global) {
                    // Global announcement → remove any role assignments.
                    $announcement->roles()->detach();
                } else {
                    // Role-targeted → sync the selected roles.
                    $announcement->roles()->sync($roleIds);
                }
            });

            return $this->ok('Announcement updated successfully', [
                'announcement' => new AnnouncementResource($announcement->refresh()->load('roles')),
            ]);
        } catch (Throwable $error) {
            report($error);

            return $this->internalServerError('Failed to update announcement.');
        }
    }

    public function updateAnnouncementStatus($id, $status): JsonResponse
    {
        if (! in_array($status, self::STATUSES, true)) {
            return $this->unprocessableEntity([
                'message' => 'The selected status is invalid.',
                'errors' => ['status' => ['The selected status is invalid.']],
            ]);
        }

        $announcement = Announcement::find($id);

        if (! $announcement) {
            return $this->notFound('Announcement not found.');
        }

        try {
            $announcement->update(['status' => $status]);

            return $this->ok('Announcement status updated successfully', [
                'announcement' => new AnnouncementResource($announcement->refresh()->load('roles')),
            ]);
        } catch (Throwable $error) {
            report($error);

            return $this->internalServerError('Failed to update announcement status.');
        }
    }

    public function deleteAnnouncement($id): JsonResponse
    {
        $announcement = Announcement::find($id);

        if (! $announcement) {
            return $this->notFound('Announcement not found.');
        }

        try {
            $announcement->delete();

            return $this->ok('Announcement deleted successfully');
        } catch (Throwable $error) {
            report($error);

            return $this->internalServerError('Failed to delete announcement.');
        }
    }

    public function getActiveAnnouncements(Request $request): JsonResponse
    {
        try {
            $now = now();
            $user = $request->user();

            // Guests have no roles; logged-in users see their role-targeted ones.
            $roleIds = $user?->roles?->pluck('id') ?? collect();

            $announcements = Announcement::query()
                ->with('roles')
                ->where('status', 'active')
                ->where('publish_date', '<=', $now)
                ->where('expiry_date', '>=', $now)
                ->where(function ($query) use ($roleIds) {
                    // Everyone sees global announcements.
                    $query->where('is_global', true);

                    if ($roleIds->isNotEmpty()) {
                        $query->orWhereHas(
                            'roles',
                            fn ($roles) => $roles->whereIn('roles.id', $roleIds)
                        );
                    }
                })
                ->orderBy('is_pinned', 'desc')
                ->orderBy('created_at', 'desc')
                ->paginate((int) $request->query('limit', 10));

            return $this->ok('Active announcements retrieved successfully', [
                'announcements' => AnnouncementResource::collection($announcements),
                'meta' => [
                    'current_page' => $announcements->currentPage(),
                    'last_page' => $announcements->lastPage(),
                    'per_page' => $announcements->perPage(),
                    'total' => $announcements->total(),
                ],
            ]);
        } catch (Throwable $error) {
            report($error);

            return $this->internalServerError('Failed to retrieve active announcements.');
        }
    }
}
