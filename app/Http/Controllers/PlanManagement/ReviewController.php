<?php

declare(strict_types=1);

namespace App\Http\Controllers\PlanManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\ReviewRequests\CreateReviewRequest;
use App\Http\Requests\ReviewRequests\UpdateReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Client;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReviewController extends ApiController
{
    /**
     * Reviews are filed by clients (one each) and moderated by staff. A user
     * with a client profile is treated as the client; everyone else is staff.
     */
    private function clientProfile(?User $user): ?Client
    {
        return $user?->client;
    }

    /**
     * Every review, with the reviewer's name (staff view).
     */
    public function index(): JsonResponse
    {
        try {
            if ($this->clientProfile(Auth::user())) {
                return $this->forbidden('You can only view your own review.');
            }

            $reviews = Review::with('client')->latest()->get();

            return $this->ok('Reviews retrieved successfully', [
                'reviews' => ReviewResource::collection($reviews),
            ]);
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to retrieve reviews: '.$e->getMessage());
        }
    }

    /**
     * The authenticated client's own review — null until they submit one.
     */
    public function showMine(): JsonResponse
    {
        try {
            $client = $this->clientProfile(Auth::user());

            if (! $client) {
                return $this->notFound('Client profile not found for this user');
            }

            $review = Review::where('client_id', $client->id)->first();

            return $this->ok('Review retrieved successfully', [
                'review' => $review ? new ReviewResource($review) : null,
            ]);
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to retrieve review: '.$e->getMessage());
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $review = Review::with('client')->find($id);

            if (! $review) {
                return $this->notFound('Review not found');
            }

            $client = $this->clientProfile(Auth::user());

            if ($client && $review->client_id !== $client->id) {
                return $this->forbidden('You can only view your own review.');
            }

            return $this->ok('Review retrieved successfully', [
                'review' => new ReviewResource($review),
            ]);
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to retrieve review: '.$e->getMessage());
        }
    }

    public function store(CreateReviewRequest $request): JsonResponse
    {
        $data = $request->validated();
        $client = $this->clientProfile(Auth::user());

        // Client accounts always review their own profile; staff may file a
        // review on behalf of a client by passing client_id.
        if ($client && ! empty($data['client_id']) && $data['client_id'] !== $client->id) {
            return $this->forbidden('You can only submit a review for your own account.');
        }

        if (! $client && empty($data['client_id'])) {
            throw ValidationException::withMessages([
                'client_id' => 'The client_id field is required.',
            ]);
        }

        $client = $client ?? Client::findOrFail($data['client_id']);

        if (Review::where('client_id', $client->id)->exists()) {
            throw ValidationException::withMessages([
                'client_id' => 'This client has already submitted a review.',
            ]);
        }

        try {
            $review = Review::create([
                'client_id' => $client->id,
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
            ]);

            return $this->created('Review submitted successfully', [
                'review' => new ReviewResource($review),
            ]);
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to submit review: '.$e->getMessage());
        }
    }

    public function update(string $id, UpdateReviewRequest $request): JsonResponse
    {
        $data = $request->validated();

        $review = Review::find($id);

        if (! $review) {
            return $this->notFound('Review not found');
        }

        $client = $this->clientProfile(Auth::user());

        if ($client && $review->client_id !== $client->id) {
            return $this->forbidden('You can only update your own review.');
        }

        try {
            $review->update($data);

            return $this->ok('Review updated successfully', [
                'review' => new ReviewResource($review),
            ]);
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to update review: '.$e->getMessage());
        }
    }

    public function destroy(string $id): JsonResponse
    {
        $review = Review::find($id);

        if (! $review) {
            return $this->notFound('Review not found');
        }

        $client = $this->clientProfile(Auth::user());

        if ($client && $review->client_id !== $client->id) {
            return $this->forbidden('You can only delete your own review.');
        }

        try {
            $review->delete();

            return $this->ok('Review deleted successfully');
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to delete review: '.$e->getMessage());
        }
    }
}
