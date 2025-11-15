<?php
// app/Http/Controllers/VideoController.php

namespace App\Http\Controllers;

use App\Http\Requests\UploadVideoRequest;
use App\Jobs\ProcessVideoJob;
use App\Models\Video;
use App\Services\FFmpegService;
use App\Services\GuestUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VideoController extends Controller
{
    public function __construct(
        private FFmpegService $ffmpeg,
        private GuestUserService $guestService
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        // Get videos based on auth status
        if ($user) {
            $videos = $user->videos()
                ->latest()
                ->paginate(10);
        } else {
            // Guest user - get videos by session
            $guestVideoIds = $this->guestService->getVideoIds();

            $videos = Video::whereIn('id', $guestVideoIds)
                ->latest()
                ->paginate(10);
        }

        // Transform videos for frontend
        $videos->through(fn($video) => [
            'id' => $video->id,
            'original_filename' => $video->original_filename,
            'status' => $video->status,
            'mode' => $video->mode,
            'fps' => $video->fps,
            'interval_seconds' => $video->interval_seconds,
            'format' => $video->format,
            'duration' => $video->getFormattedDuration(),
            'filesize' => $video->getFormattedFilesize(),
            'frames_count' => $video->frames_count,
            'created_at' => $video->created_at->diffForHumans(),
            'download_url' => $video->getDownloadUrl(),
            'error_message' => $video->error_message,
        ]);

        // Get user limits
        if ($user) {
            $userLimits = [
                'plan' => $user->plan,
                'is_premium' => $user->isPremium(),
                'max_duration' => $user->getMaxVideoDuration(),
                'max_size' => $user->getMaxVideoSize(),
                'max_fps' => $user->getMaxFps(),
                'max_daily_operations' => $user->getMaxDailyOperations(),
                'remaining_operations' => $user->getRemainingOperations(),
            ];
        } else {
            // Guest limits
            $userLimits = [
                'plan' => 'guest',
                'is_premium' => false,
                'max_duration' => config('limits.video.duration.free', 120),
                'max_size' => config('limits.video.size.free', 209715200),
                'max_fps' => config('limits.video.fps.free', 2),
                'max_daily_operations' => $this->guestService->getMaxDailyOperations(),
                'remaining_operations' => $this->guestService->getRemainingOperations(),
            ];
        }

        return Inertia::render('Videos/Index', [
            'videos' => $videos,
            'user_limits' => $userLimits,
            'ffmpeg_available' => $this->ffmpeg->checkFFmpegAvailable(),
            'is_authenticated' => $user !== null,
        ]);
    }

    public function store(UploadVideoRequest $request): JsonResponse
    {
        $user = $request->user();

        // Check limits based on auth status
        if ($user) {
            if (!$user->canProcessVideo()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You have reached your daily limit. Upgrade to Premium for unlimited processing.',
                ], 403);
            }
        } else {
            if (!$this->guestService->canProcessVideo()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You have reached your daily limit of ' . $this->guestService->getMaxDailyOperations() . ' videos. Register for more!',
                ], 403);
            }
        }

        // Store video file
        $videoFile = $request->file('video');
        $storedPath = $videoFile->store('videos');

        // Create video record
        $videoData = [
            'user_id' => $user?->id,
            'guest_id' => $user ? null : $this->guestService->getOrCreateGuestId(),
            'original_filename' => $videoFile->getClientOriginalName(),
            'stored_path' => $storedPath,
            'status' => 'queued',
            'mode' => $request->mode,
            'fps' => $request->mode === 'fps' ? $request->fps : null,
            'interval_seconds' => $request->mode === 'interval' ? $request->interval_seconds : null,
            'format' => $request->format,
            'resize_width' => $request->resize_width,
            'resize_height' => $request->resize_height,
            'filesize' => $videoFile->getSize(),
        ];

        $video = Video::create($videoData);

        // Track video for guest users
        if (!$user) {
            $this->guestService->addVideoId($video->id);
            $this->guestService->incrementDailyOperations();
        } else {
            // Increment daily operations counter for authenticated users
            $user->incrementDailyOperations();
        }

        // Dispatch job with appropriate queue
        $queue = ($user && $user->isPremium()) ? 'premium' : 'default';
        ProcessVideoJob::dispatch($video->id)->onQueue($queue);

        return response()->json([
            'success' => true,
            'message' => 'Video uploaded successfully and queued for processing.',
            'video_id' => $video->id,
            'status' => $video->status,
        ], 201);
    }

    public function status(Video $video): JsonResponse
    {
        // Check access
        if (!$this->canAccessVideo($video)) {
            abort(403, 'Unauthorized');
        }

        return response()->json([
            'status' => $video->status,
            'frames_count' => $video->frames_count,
            'download_url' => $video->getDownloadUrl(),
            'error_message' => $video->error_message,
        ]);
    }

    public function download(Video $video): BinaryFileResponse
    {
        // Check access
        if (!$this->canAccessVideo($video)) {
            abort(403, 'Unauthorized');
        }

        if (!$video->isCompleted() || !$video->zip_path) {
            abort(404, 'Download not available');
        }

        $path = Storage::path($video->zip_path);

        if (!file_exists($path)) {
            abort(404, 'File not found');
        }

        $filename = pathinfo($video->original_filename, PATHINFO_FILENAME) . '_frames.zip';

        return response()->download($path, $filename);
    }

    public function destroy(Video $video): JsonResponse
    {
        // Check access
        if (!$this->canAccessVideo($video)) {
            abort(403, 'Unauthorized');
        }

        // Delete associated files
        if ($video->stored_path && Storage::exists($video->stored_path)) {
            Storage::delete($video->stored_path);
        }

        if ($video->zip_path && Storage::exists($video->zip_path)) {
            Storage::delete($video->zip_path);
        }

        $video->delete();

        return response()->json([
            'success' => true,
            'message' => 'Video deleted successfully.',
        ]);
    }

    private function canAccessVideo(Video $video): bool
    {
        $user = auth()->user();

        // Authenticated users can access their own videos
        if ($user && $video->user_id === $user->id) {
            return true;
        }

        // Guest users can access videos in their session
        if (!$user && $video->isGuest()) {
            return $this->guestService->canAccessVideo($video->id);
        }

        return false;
    }
}
