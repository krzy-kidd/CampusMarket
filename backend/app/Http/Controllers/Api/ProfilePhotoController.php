<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
        // Re-encode instead of storing the original upload so phone EXIF
        // metadata (location, device) is never published, mirroring listings.
        $newPath = 'profile-photos/'.$user->id.'/'.Str::uuid().'.jpg';
        abort_unless(
            $disk->put($newPath, $this->encodeAsJpeg($validated['photo']), ['visibility' => 'public']),
            500,
            'The profile photo could not be stored.',
        );

        try {
            $oldPath = DB::transaction(function () use ($user, $newPath): ?string {
                $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                abort_unless($lockedUser->account_status === 'active', 403, 'An active account is required to change your profile photo.');
                $oldPath = $lockedUser->profile_photo_path;
                $lockedUser->forceFill(['profile_photo_path' => $newPath])->save();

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
            $lockedUser->forceFill(['profile_photo_path' => null])->save();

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

    private function encodeAsJpeg(UploadedFile $photo): string
    {
        $imageInfo = @getimagesize($photo->getPathname());
        $source = $imageInfo === false ? false : match ($imageInfo['mime'] ?? null) {
            'image/jpeg' => @imagecreatefromjpeg($photo->getPathname()),
            'image/png' => @imagecreatefrompng($photo->getPathname()),
            'image/webp' => function_exists('imagecreatefromwebp')
                ? @imagecreatefromwebp($photo->getPathname())
                : false,
            default => false,
        };

        if ($source === false) {
            throw ValidationException::withMessages([
                'photo' => ['The profile photo must be a supported JPEG, PNG, or WebP image.'],
            ]);
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $jpeg = imagecreatetruecolor($width, $height);
        imagefill($jpeg, 0, 0, imagecolorallocate($jpeg, 255, 255, 255));
        imagecopy($jpeg, $source, 0, 0, 0, 0, $width, $height);
        imagedestroy($source);
        ob_start();
        $encoded = imagejpeg($jpeg, null, 85);
        $contents = ob_get_clean();
        imagedestroy($jpeg);

        if (! $encoded || ! is_string($contents) || $contents === '') {
            throw ValidationException::withMessages([
                'photo' => ['The profile photo could not be processed. Try a different image.'],
            ]);
        }

        return $contents;
    }

    private function deletePhoto(FilesystemAdapter $disk, ?string $path, int $userId): void
    {
        if ($path !== null && str_starts_with($path, 'profile-photos/'.$userId.'/')) {
            $disk->delete($path);
        }
    }
}
