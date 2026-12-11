<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Announcements\AnnouncementImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

class AnnouncementMediaController extends Controller
{
    public function store(Request $request, AnnouncementImageService $images): JsonResponse
    {
        Gate::authorize('announcements.manage');

        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            'alt' => ['nullable', 'string', 'max:250'],
        ]);

        try {
            $media = $images->storeUploadedFile($request->file('file'), $request->user()?->id, $request->input('alt'));
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'id' => $media->id,
            'path' => $media->path,
            'url' => $media->url,
            'thumb' => $media->thumb_url,
            'alt' => $media->alt,
            'width' => $media->width,
            'height' => $media->height,
        ], 201);
    }
}
