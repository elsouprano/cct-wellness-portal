<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();
        $user->loadMissing(['structuredProgram.department', 'assignedDepartment']);

        return view('profile.edit', [
            'user' => $user,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $allowedProfileFields = ['first_name', 'last_name', 'email', 'section', 'contact_number', 'address_line1', 'city', 'province', 'gender'];
        $oldValues = $user->only($allowedProfileFields);
        $user->fill($request->safe()->except(['profile_picture', 'gender']));

        if (empty($user->gender) && $request->filled('gender')) {
            $user->gender = $request->validated('gender');
        }

        $oldPicturePath = null;
        $newPicturePath = null;
        $uploadsDiskName = \App\Support\UploadsStorage::primaryDiskName();
        $uploadsDisk = \Illuminate\Support\Facades\Storage::disk($uploadsDiskName);

        if ($request->hasFile('profile_picture')) {
            $file = $request->file('profile_picture');
            $oldPicturePath = $user->profile_picture_path;

            $extension = $file->extension() ?: 'jpg';
            $filename = 'profile_' . $user->id . '_' . now()->timestamp . '_' . \Illuminate\Support\Str::random(6) . '.' . $extension;
            $path = 'profile-pictures/' . $filename;

            $processedBytes = null;

            // Native GD library cropping and resizing to 500x500 in a local temp file (remote-disk safe)
            if (extension_loaded('gd')) {
                $tmpPath = tempnam(sys_get_temp_dir(), 'cct_avatar_');
                if ($tmpPath === false) {
                    return back()->withInput()->withErrors([
                        'profile_picture' => 'The uploaded image could not be processed. Please upload a valid JPG or PNG file.',
                    ]);
                }

                try {
                    if (! @copy($file->getRealPath(), $tmpPath)) {
                        return back()->withInput()->withErrors([
                            'profile_picture' => 'The uploaded image could not be processed. Please upload a valid JPG or PNG file.',
                        ]);
                    }

                    $mime = @mime_content_type($tmpPath) ?: $file->getMimeType();
                    if ($mime === 'image/jpeg') {
                        $image = @imagecreatefromjpeg($tmpPath);
                    } elseif ($mime === 'image/png') {
                        $image = @imagecreatefrompng($tmpPath);
                    } else {
                        $raw = @file_get_contents($tmpPath);
                        $image = $raw !== false ? @imagecreatefromstring($raw) : false;
                    }

                    if ($image === false) {
                        return back()->withInput()->withErrors([
                            'profile_picture' => 'The uploaded image could not be processed. Please upload a valid JPG or PNG file.',
                        ]);
                    }

                    $width = imagesx($image);
                    $height = imagesy($image);

                    // Calculate square crop
                    $size = min($width, $height);
                    $x = (int) floor(($width - $size) / 2);
                    $y = (int) floor(($height - $size) / 2);

                    $square = imagecrop($image, ['x' => $x, 'y' => $y, 'width' => $size, 'height' => $size]);

                    if ($square !== false) {
                        $resized = imagecreatetruecolor(500, 500);

                        // Handle transparency for PNGs
                        if ($mime === 'image/png') {
                            imagealphablending($resized, false);
                            imagesavealpha($resized, true);
                            $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
                            imagefilledrectangle($resized, 0, 0, 500, 500, $transparent);
                        }

                        imagecopyresampled($resized, $square, 0, 0, 0, 0, 500, 500, $size, $size);

                        if ($mime === 'image/jpeg') {
                            imagejpeg($resized, $tmpPath, 90);
                        } elseif ($mime === 'image/png') {
                            imagepng($resized, $tmpPath, 9);
                        }

                        imagedestroy($square);
                        imagedestroy($resized);
                    }
                    imagedestroy($image);

                    $processedBytes = @file_get_contents($tmpPath);
                } catch (\Throwable $e) {
                    return back()->withInput()->withErrors([
                        'profile_picture' => 'The uploaded image could not be processed. Please upload a valid JPG or PNG file.',
                    ]);
                } finally {
                    @unlink($tmpPath);
                }
            } else {
                $processedBytes = @file_get_contents($file->getRealPath());
            }

            if ($processedBytes === false || $processedBytes === null) {
                return back()->withInput()->withErrors([
                    'profile_picture' => 'The uploaded image could not be processed. Please upload a valid JPG or PNG file.',
                ]);
            }

            try {
                $uploaded = $uploadsDisk->put($path, $processedBytes);
            } catch (\Throwable $e) {
                $uploaded = false;
            }

            if (! $uploaded) {
                return back()->withInput()->withErrors([
                    'profile_picture' => 'Unable to store the uploaded profile picture right now. Please try again.',
                ]);
            }

            $newPicturePath = $path;
            $user->profile_picture_path = $path;
        }

        try {
            $user->save();
        } catch (\Throwable $e) {
            if ($newPicturePath) {
                \App\Support\UploadsStorage::deleteWithLogging(
                    $uploadsDiskName,
                    $newPicturePath,
                    'Failed to clean up newly uploaded profile picture after database save failure.',
                    ['user_id' => $user->id],
                );
            }
            throw $e;
        }

        if ($oldPicturePath && $newPicturePath && $oldPicturePath !== $newPicturePath) {
            \App\Support\UploadsStorage::deleteWithLogging(
                $uploadsDiskName,
                $oldPicturePath,
                'Failed to delete replaced profile picture from storage.',
                ['user_id' => $user->id],
            );
        }

        $newValues = $user->only($allowedProfileFields);
        $changedOld = [];
        $changedNew = [];
        foreach ($allowedProfileFields as $field) {
            if (($oldValues[$field] ?? null) !== ($newValues[$field] ?? null)) {
                $changedOld[$field] = $oldValues[$field] ?? null;
                $changedNew[$field] = $newValues[$field] ?? null;
            }
        }

        if (($user->isAdmin() || $user->isCounselor()) && (! empty($changedNew) || $request->hasFile('profile_picture'))) {
            app(\App\Services\ActivityLogService::class)->log(
                action: 'student.profile_updated',
                module: 'Settings',
                description: "{$user->first_name} {$user->last_name} updated their profile details.",
                subject: $user,
                oldValues: $changedOld ?: null,
                newValues: $changedNew ?: ($request->hasFile('profile_picture') ? ['profile_picture' => 'updated'] : null),
                allowedFields: array_merge($allowedProfileFields, ['profile_picture']),
                actor: $user,
            );
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        $errorMessage = null;
        $profilePicturePath = $user->profile_picture_path;

        \Illuminate\Support\Facades\DB::transaction(function () use ($user, &$errorMessage) {
            $lockedUser = \App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            // Prevent self-deletion if user has sensitive clinical/assessment records, authored announcements, or is the last active admin
            if ($lockedUser->inventorySubmissions()->exists()) {
                $errorMessage = 'Cannot delete an account with existing wellness assessment records. Please contact guidance staff.';

                return;
            }

            if (\App\Models\Announcement::where('user_id', $lockedUser->id)->exists()) {
                $errorMessage = 'Cannot delete an account that owns published or draft announcements.';

                return;
            }

            if ($lockedUser->isAdmin() && \App\Models\User::where('role', 'system_admin')->where('is_active', true)->lockForUpdate()->count() <= 1) {
                $errorMessage = 'Cannot delete the only active system administrator account.';

                return;
            }

            if ($lockedUser->isAdmin() || $lockedUser->isCounselor()) {
                app(\App\Services\ActivityLogService::class)->log(
                    action: 'account.self_deleted',
                    module: 'Accounts',
                    description: "{$lockedUser->first_name} {$lockedUser->last_name} deleted their own account.",
                    oldValues: ['email' => $lockedUser->email, 'role' => $lockedUser->role],
                    actor: $lockedUser,
                    subjectTypeOverride: \App\Models\User::class,
                    subjectIdOverride: $lockedUser->id,
                );
            }

            $lockedUser->delete();
        });

        if ($errorMessage) {
            return back()->withErrors(['error' => $errorMessage], 'userDeletion');
        }

        if ($profilePicturePath) {
            \App\Support\UploadsStorage::deleteWithLogging(
                \App\Support\UploadsStorage::primaryDiskName(),
                $profilePicturePath,
                'Failed to delete profile picture after account deletion.',
                ['user_id' => $user->id],
            );
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * Deliver an authenticated user's profile avatar from the configured uploads disk,
     * falling back to the initials SVG if the stored object is missing or unreadable.
     */
    public function avatar(Request $request, \App\Models\User $user): \Illuminate\Http\Response
    {
        $viewer = $request->user();
        $isAuthorized = (int) $viewer->id === (int) $user->id
            || $viewer->isAdmin()
            || ($viewer->isCounselor() && $viewer->canAccessStudent($user));

        abort_unless($isAuthorized, 403);

        $path = $user->profile_picture_path;
        if (! $path || str_contains($path, '..') || ! str_starts_with($path, 'profile-pictures/')) {
            return response($user->defaultAvatarSvg(), 200, [
                'Content-Type' => 'image/svg+xml',
                'Cache-Control' => 'private, max-age=60',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $contents = \App\Support\UploadsStorage::readContents($path, ['user_id' => $user->id]);

        if ($contents === null || $contents === '') {
            return response($user->defaultAvatarSvg(), 200, [
                'Content-Type' => 'image/svg+xml',
                'Cache-Control' => 'private, max-age=60',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $mime = str_ends_with(strtolower($path), '.png') ? 'image/png' : 'image/jpeg';

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
