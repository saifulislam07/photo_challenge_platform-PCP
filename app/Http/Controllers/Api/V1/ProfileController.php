<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Support\SanitisedUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /**
     * The authenticated member's own record.
     */
    public function show(Request $request): UserResource
    {
        return (new UserResource($request->user()))->self();
    }

    public function update(Request $request): UserResource
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'shares_daily_photos' => ['sometimes', 'boolean'],
        ]);

        // 'sometimes' throughout, so a client sending one field does not blank
        // the others. The email address is deliberately not editable here: it
        // needs the re-verification flow, and doing that properly is more than
        // a PATCH.
        $user->fill($data)->save();

        return (new UserResource($user->refresh()))->self();
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => [
                'required',
                'image',
                // mimetypes:, not mimes: -- the content, not the extension.
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:4096',
            ],
        ]);

        $user = $request->user();

        // Re-encoded like every other member upload; see SanitisedUpload.
        $user->addMedia(SanitisedUpload::from($request->file('avatar')))
            ->toMediaCollection(User::AVATAR_COLLECTION);

        return response()->json([
            'data' => ['avatar_url' => $user->refresh()->avatarUrl()],
        ]);
    }
}
