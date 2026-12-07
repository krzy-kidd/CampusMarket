<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProfilePhotoController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->account_status === 'active', 403, 'An active account is required to change your profile photo.');

        $validated = $request->validate([
            'photo' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:min_width=64,min_height=64,max_width=4096,max_height=4096',
            ],
        ]);

        $disk = Storage::disk((string) config('campus.listing_image_disk', 'public'));
        $newPath = $validated['photo']->storePublicly('profile-photos/'.$user->id, (string) config('campus.listing_image_disk', 'public'));
        abort_unless(is_string($newPath) && $newPath !== '', 500, 'The profile photo could not be stored.');

        try {
            $oldPath = DB::transaction(function () use ($user, $newPath): ?string {
                $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                abort_unless($lockedUser->account_status === 'active', 403, 'An active account is required to change your profile photo.');
                $oldPath = $lockedUser->profile_photo_path;
                $lockedUser->update(['profile_photo_path' => $newPath]);

                return $oldPath;
            });
        } catch (Throwable $exception) {
            $disk->delete($newPath);
            throw $exception;
        }

        $this->deletePhoto($disk, $oldPath, (int) $user->id);
        $user->refresh();

        return response()->json([
            'message' => 'Your profile photo was updated.',
            'profile_photo_url' => $user->profilePhotoUrl(),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->account_status === 'active', 403, 'An active account is required to change your profile photo.');

        $oldPath = DB::transaction(function () use ($user): ?string {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedUser->account_status === 'active', 403, 'An active account is required to change your profile photo.');
            $oldPath = $lockedUser->profile_photo_path;
            $lockedUser->update(['profile_photo_path' => null]);

            return $oldPath;
        });

        $this->deletePhoto(
            Storage::disk((string) config('campus.listing_image_disk', 'public')),
            $oldPath,
            (int) $user->id,
        );

        return response()->json([
            'message' => 'Your profile photo was removed.',
            'profile_photo_url' => null,
        ]);
    }

    private function deletePhoto(FilesystemAdapter $disk, ?string $path, int $userId): void
    {
        if ($path !== null && str_starts_with($path, 'profile-photos/'.$userId.'/')) {
            $disk->delete($path);
        }
    }
}
