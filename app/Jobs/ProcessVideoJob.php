<?php

namespace App\Jobs;

use App\Models\Video;
use App\Services\FFmpegService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Exception;

class ProcessVideoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 600; // 10 minutes
    public $tries = 1;

    public function __construct(public int $videoId)
    {

    }

    public function handle(FFmpegService $ffmpeg): void
    {
        $video = Video::findOrFail($this->videoId);

        try {
            // Update status to processing
            $video->update(['status' => 'processing']);

            Log::info("Processing video {$video->id}: {$video->original_filename}");

            // Get video duration
            $duration = $ffmpeg->getVideoDuration($video->stored_path);

            if ($duration) {
                $video->update(['duration' => $duration]);

                // Check duration limits
                $maxDuration = $video->user->getMaxVideoDuration();
                if ($duration > $maxDuration) {
                    throw new Exception(
                        __("Video duration ({$duration}s) exceeds maximum allowed ({$maxDuration}s) for your plan.")
                    );
                }
            }

            // Create frames directory
            $framesDir = "frames/{$video->id}";

            // Extract frames
            $result = $ffmpeg->extractFrames(
                inputPath: $video->stored_path,
                outputDir: $framesDir,
                mode: $video->mode,
                fps: $video->fps,
                interval: $video->interval_seconds,
                format: $video->format,
                resizeWidth: $video->resize_width,
                resizeHeight: $video->resize_height
            );

            Log::info("Extracted {$result['count']} frames for video {$video->id}");

            if ($result['count'] === 0) {
                throw new Exception("No frames were extracted from the video.");
            }

            // Create ZIP
            $zipPath = "zips/{$video->id}.zip";
            $ffmpeg->createZipFromFrames($result['frames'], $zipPath);

            Log::info("Created ZIP for video {$video->id}");

            // Update video record
            $video->update([
                'status' => 'completed',
                'zip_path' => $zipPath,
                'frames_count' => $result['count'],
                'completed_at' => now(),
            ]);

            // Clean up frames directory
            Storage::deleteDirectory($framesDir);

            Log::info("Successfully processed video {$video->id}");

        }catch (Exception $e) {
            Log::error("Failed to process video {$video->id}: " . $e->getMessage());

            $video->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            // Clean up on failure
            $framesDir = "frames/{$video->id}";
            if (Storage::exists($framesDir)) {
                Storage::deleteDirectory($framesDir);
            }

            throw $e;
        }
    }

    public function failed(Exception $exception): void
    {
        $video = Video::find($this->videoId);

        if ($video) {
            $video->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);
        }

        Log::error("Job failed for video {$this->videoId}: " . $exception->getMessage());
    }
}
