<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use App\Models\Announcement;

class AnnouncementController extends Controller
{
    public function index(Request $request)
    {
        $query = Announcement::with('user')->orderByDesc('created_at');

        // Students only see published announcements
        if ($request->user() && ! $request->user()->isAdmin() && ! $request->user()->isCounselor()) {
            $query->whereNotNull('published_at')->where('published_at', '<=', now());
        }

        $announcements = $query->paginate(10);
        return view('announcements.index', compact('announcements'));
    }

    public function show(Announcement $announcement, Request $request)
    {
        // Prevent students from seeing drafts/future published announcements
        if (! $request->user()->isAdmin() && ! $request->user()->isCounselor()) {
            if (is_null($announcement->published_at) || $announcement->published_at > now()) {
                abort(403, 'THIS ACTION IS UNAUTHORIZED.');
            }
        }

        return view('announcements.show', compact('announcement'));
    }

    public function create()
    {
        Gate::authorize('create', Announcement::class);

        return view('announcements.create');
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Announcement::class);

        $status = $request->input('status');
        $publishedAt = null;
        if ($status === 'publish_now') {
            $publishedAt = now()->toDateTimeString();
        } elseif ($status === 'schedule') {
            $scheduled = $request->input('scheduled_at');
            $publishedAt = is_string($scheduled) ? $scheduled : null;
        }

        $hasValidPublishedAt = is_string($publishedAt) && strtotime($publishedAt) !== false;
        if ($hasValidPublishedAt) {
            $request->merge(['published_at' => $publishedAt]);
        } else {
            $request->request->remove('published_at');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'body' => 'required|string',
            'attachment' => 'nullable|file|mimes:pdf,jpg,png,jpeg|max:5120', // 5MB max
            'status' => 'required|in:publish_now,schedule,draft',
            'scheduled_at' => 'required_if:status,schedule|nullable|date|after:now',
            'expires_at' => 'nullable|date' . ($hasValidPublishedAt ? '|after:published_at' : ''),
        ]);

        $cleanBody = clean($validated['body']);
        if (trim(strip_tags($cleanBody)) === '') {
            return back()->withInput()->withErrors(['body' => 'The announcement body cannot be empty.']);
        }

        $announcement = new Announcement();
        $announcement->user_id = $request->user()->id;
        $announcement->title = $validated['title'];
        $announcement->body = $cleanBody; // HTMLPurifier
        
        if ($validated['status'] === 'publish_now') {
            $announcement->published_at = now();
        } elseif ($validated['status'] === 'schedule') {
            $announcement->published_at = $validated['scheduled_at'];
        } else {
            $announcement->published_at = null;
        }

        if ($request->has('expires_at')) {
            $announcement->expires_at = !empty($validated['expires_at']) ? $validated['expires_at'] : null;
        }

        $uploadsDiskName = \App\Support\UploadsStorage::primaryDiskName();
        $newAttachmentPath = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            try {
                $newAttachmentPath = $file->store('announcements', $uploadsDiskName);
            } catch (\Throwable $e) {
                $newAttachmentPath = false;
            }

            if (! $newAttachmentPath) {
                return back()->withInput()->withErrors([
                    'attachment' => 'Unable to store the attachment right now. Please try again.',
                ]);
            }

            $announcement->attachment_path = $newAttachmentPath;
            $announcement->attachment_original_name = $file->getClientOriginalName();
        }

        try {
            $announcement->save();
        } catch (\Throwable $e) {
            if ($newAttachmentPath) {
                \App\Support\UploadsStorage::deleteWithLogging(
                    $uploadsDiskName,
                    $newAttachmentPath,
                    'Failed to clean up newly uploaded announcement attachment after database save failure.',
                );
            }
            throw $e;
        }

        $action = $validated['status'] === 'publish_now' ? 'announcement.published' : 'announcement.created';
        app(\App\Services\ActivityLogService::class)->log(
            action: $action,
            module: 'Announcements',
            description: ($action === 'announcement.published' ? 'Published' : 'Created') . " announcement '{$announcement->title}'.",
            subject: $announcement,
            newValues: [
                'title' => $announcement->title,
                'status' => $validated['status'],
                'published_at' => $announcement->published_at?->toDateTimeString(),
                'expires_at' => $announcement->expires_at?->toDateTimeString(),
            ],
        );

        return redirect()->route('announcements.index')->with('status', 'Announcement created successfully.');
    }

    public function edit(Announcement $announcement)
    {
        Gate::authorize('update', $announcement);

        return view('announcements.edit', compact('announcement'));
    }

    public function update(Request $request, Announcement $announcement)
    {
        Gate::authorize('update', $announcement);

        $status = $request->input('status');
        $publishedAt = null;
        if ($status === 'keep') {
            $publishedAt = $announcement->published_at?->toDateTimeString();
        } elseif ($status === 'publish_now') {
            $publishedAt = now()->toDateTimeString();
        } elseif ($status === 'schedule') {
            $scheduled = $request->input('scheduled_at');
            $publishedAt = is_string($scheduled) ? $scheduled : null;
        }

        $hasValidPublishedAt = is_string($publishedAt) && strtotime($publishedAt) !== false;
        if ($hasValidPublishedAt) {
            $request->merge(['published_at' => $publishedAt]);
        } else {
            $request->request->remove('published_at');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'body' => 'required|string',
            'attachment' => 'nullable|file|mimes:pdf,jpg,png,jpeg|max:5120', // 5MB max
            'remove_attachment' => 'nullable|boolean',
            'status' => 'required|in:keep,publish_now,schedule,draft',
            'scheduled_at' => 'required_if:status,schedule|nullable|date|after:now',
            'expires_at' => 'nullable|date' . ($hasValidPublishedAt ? '|after:published_at' : ''),
        ]);

        $cleanBody = clean($validated['body']);
        if (trim(strip_tags($cleanBody)) === '') {
            return back()->withInput()->withErrors(['body' => 'The announcement body cannot be empty.']);
        }

        $oldValues = [
            'title' => $announcement->title,
            'published_at' => $announcement->published_at?->toDateTimeString(),
            'expires_at' => $announcement->expires_at?->toDateTimeString(),
        ];

        $announcement->title = $validated['title'];
        $announcement->body = $cleanBody;
        
        if ($validated['status'] === 'publish_now') {
            $announcement->published_at = now();
        } elseif ($validated['status'] === 'schedule') {
            $announcement->published_at = $validated['scheduled_at'];
        } elseif ($validated['status'] === 'draft') {
            $announcement->published_at = null;
        }

        if ($request->has('expires_at')) {
            $announcement->expires_at = !empty($validated['expires_at']) ? $validated['expires_at'] : null;
        }

        $uploadsDiskName = \App\Support\UploadsStorage::primaryDiskName();

        $oldAttachmentPath = null;
        $newAttachmentPath = null;
        if ($request->boolean('remove_attachment') && $announcement->attachment_path) {
            $oldAttachmentPath = $announcement->attachment_path;
            $announcement->attachment_path = null;
            $announcement->attachment_original_name = null;
        }

        if ($request->hasFile('attachment')) {
            if ($announcement->attachment_path && ! $oldAttachmentPath) {
                $oldAttachmentPath = $announcement->attachment_path;
            }
            $file = $request->file('attachment');
            try {
                $newAttachmentPath = $file->store('announcements', $uploadsDiskName);
            } catch (\Throwable $e) {
                $newAttachmentPath = false;
            }

            if (! $newAttachmentPath) {
                return back()->withInput()->withErrors([
                    'attachment' => 'Unable to store the attachment right now. Please try again.',
                ]);
            }

            $announcement->attachment_path = $newAttachmentPath;
            $announcement->attachment_original_name = $file->getClientOriginalName();
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($announcement) {
                $announcement->save();
            });
        } catch (\Throwable $e) {
            if ($newAttachmentPath) {
                \App\Support\UploadsStorage::deleteWithLogging(
                    $uploadsDiskName,
                    $newAttachmentPath,
                    'Failed to clean up newly uploaded announcement attachment after update failure.',
                    ['announcement_id' => $announcement->id],
                );
            }
            throw $e;
        }

        if ($oldAttachmentPath && $oldAttachmentPath !== $newAttachmentPath) {
            \App\Support\UploadsStorage::deleteWithLogging(
                $uploadsDiskName,
                $oldAttachmentPath,
                'Failed to delete replaced or removed announcement attachment from storage.',
                ['announcement_id' => $announcement->id],
            );
        }

        $action = ($validated['status'] === 'publish_now' && ! $oldValues['published_at'])
            ? 'announcement.published'
            : 'announcement.updated';
        app(\App\Services\ActivityLogService::class)->log(
            action: $action,
            module: 'Announcements',
            description: ($action === 'announcement.published' ? 'Published' : 'Updated') . " announcement '{$announcement->title}'.",
            subject: $announcement,
            oldValues: $oldValues,
            newValues: [
                'title' => $announcement->title,
                'published_at' => $announcement->published_at?->toDateTimeString(),
                'expires_at' => $announcement->expires_at?->toDateTimeString(),
            ],
        );

        return redirect()->route('announcements.index')->with('status', 'Announcement updated successfully.');
    }

    public function destroy(Announcement $announcement)
    {
        Gate::authorize('delete', $announcement);

        if ($announcement->published_at !== null) {
            return redirect()->back()->with('error', "Posted announcements can't be deleted. Edit it instead, or switch it back to draft first.");
        }

        $title = $announcement->title;
        $id = $announcement->id;
        $attachmentPath = $announcement->attachment_path;

        $announcement->delete();

        if ($attachmentPath) {
            \App\Support\UploadsStorage::deleteWithLogging(
                \App\Support\UploadsStorage::primaryDiskName(),
                $attachmentPath,
                'Failed to delete announcement attachment after announcement deletion.',
                ['announcement_id' => $id],
            );
        }

        app(\App\Services\ActivityLogService::class)->log(
            action: 'announcement.deleted',
            module: 'Announcements',
            description: "Deleted draft announcement '{$title}'.",
            oldValues: ['title' => $title],
            subjectTypeOverride: \App\Models\Announcement::class,
            subjectIdOverride: $id,
        );

        return redirect()->route('announcements.index')->with('status', 'Announcement deleted successfully.');
    }

    public function unpublish(Announcement $announcement)
    {
        Gate::authorize('unpublish', $announcement);

        $oldPublishedAt = $announcement->published_at?->toDateTimeString();
        $announcement->published_at = null;
        $announcement->save();

        app(\App\Services\ActivityLogService::class)->log(
            action: 'announcement.unpublished',
            module: 'Announcements',
            description: "Unpublished announcement '{$announcement->title}' and moved it to draft.",
            subject: $announcement,
            oldValues: ['published_at' => $oldPublishedAt],
            newValues: ['published_at' => null],
        );
        
        return redirect()->back()->with('status', 'Announcement unpublished and moved to draft.');
    }

    /**
     * Stream an authorized announcement attachment from the configured uploads disk.
     */
    public function attachment(Announcement $announcement, Request $request)
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isCounselor()) {
            if (is_null($announcement->published_at) || $announcement->published_at > now()) {
                abort(403, 'THIS ACTION IS UNAUTHORIZED.');
            }
        }

        $path = $announcement->attachment_path;
        if (! $path || str_contains($path, '..') || ! str_starts_with($path, 'announcements/')) {
            abort(404, 'Attachment not found.');
        }

        $stream = \App\Support\UploadsStorage::readStream($path, ['announcement_id' => $announcement->id]);

        if (! is_resource($stream)) {
            abort(404, 'Attachment not found.');
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'application/octet-stream',
        };

        $rawName = basename((string) ($announcement->attachment_original_name ?: $path));
        $safeName = str_replace(["\r", "\n", '"', '\\'], '', $rawName) ?: 'attachment.' . ($ext ?: 'bin');

        return response()->streamDownload(function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, $safeName, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
