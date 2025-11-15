<?php
// app/Console/Commands/CleanupOldVideosCommand.php

namespace App\Console\Commands;

use App\Models\Video;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupOldVideosCommand extends Command
{
    protected $signature = 'videos:cleanup {--days=7 : Number of days to keep completed videos}';
    protected $description = 'Clean up old completed videos and their files';

    public function handle(): int
    {
        $days = $this->option('days');

        $this->info("Cleaning up videos older than {$days} days...");

        $videos = Video::where('status', 'completed')
            ->where('completed_at', '<', now()->subDays($days))
            ->get();

        $count = 0;

        foreach ($videos as $video) {
            // Delete video file
            if ($video->stored_path && Storage::exists($video->stored_path)) {
                Storage::delete($video->stored_path);
            }

            // Delete ZIP file
            if ($video->zip_path && Storage::exists($video->zip_path)) {
                Storage::delete($video->zip_path);
            }

            $video->delete();
            $count++;
        }

        $this->info("Cleaned up {$count} old videos.");

        // Also clean up failed videos older than 1 day
        $failedCount = Video::where('status', 'failed')
            ->where('updated_at', '<', now()->subDay())
            ->delete();

        if ($failedCount > 0) {
            $this->info("Cleaned up {$failedCount} failed videos.");
        }

        // Clean up old guest videos (older than 7 days)
        $guestVideos = Video::whereNotNull('guest_id')
            ->where('created_at', '<', now()->subDays(7))
            ->get();

        $guestCount = 0;
        foreach ($guestVideos as $video) {
            if ($video->stored_path && Storage::exists($video->stored_path)) {
                Storage::delete($video->stored_path);
            }
            if ($video->zip_path && Storage::exists($video->zip_path)) {
                Storage::delete($video->zip_path);
            }
            $video->delete();
            $guestCount++;
        }

        if ($guestCount > 0) {
            $this->info("Cleaned up {$guestCount} old guest videos.");
        }

        return Command::SUCCESS;
    }
}
