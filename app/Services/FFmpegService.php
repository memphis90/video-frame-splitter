<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Exception;

class FFmpegService
{
    public function getVideoDuration(string $path): ?int
    {
        $fullPath = Storage::path($path);

        $result = Process::run([
            'ffprobe',
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $fullPath
        ]);

        if (!$result->successful()) {
            return null;
        }

        return (int) round((float) $result->output());
    }

    public function extractFrames(
        string $inputPath,
        string $outputDir,
        string $mode,
        ?float $fps = null,
        ?float $interval = null,
        string $format = 'jpg',
        ?int $resizeWidth = null,
        ?int $resizeHeight = null
    ): array {
        $fullInputPath = Storage::path($inputPath);
        $fullOutputPath = Storage::path($outputDir);

        // Create output directory if it doesn't exist
        if (!Storage::exists($outputDir)) {
            Storage::makeDirectory($outputDir);
        }

        // Build filter complex
        $filters = [];

        // FPS filter
        if ($mode === 'fps' && $fps) {
            $filters[] = "fps={$fps}";
        } elseif ($mode === 'interval' && $interval) {
            $fpsValue = 1 / $interval;
            $filters[] = "fps={$fpsValue}";
        }

        // Resize filter
        if ($resizeWidth && $resizeHeight) {
            $filters[] = "scale={$resizeWidth}:{$resizeHeight}";
        }

        $filterString = implode(',', $filters);

        // Build FFmpeg command
        $command = [
            'ffmpeg',
            '-i', $fullInputPath,
        ];

        if (!empty($filterString)) {
            $command[] = '-vf';
            $command[] = $filterString;
        }

        // Quality settings based on format
        if ($format === 'jpg') {
            $command[] = '-q:v';
            $command[] = '2'; // High quality (1-31, lower is better)
        }

        $command[] = "{$fullOutputPath}/frame_%04d.{$format}";

        // Execute FFmpeg
        $result = Process::timeout(600)->run($command);

        if (!$result->successful()) {
            throw new Exception("FFmpeg failed: " . $result->errorOutput());
        }

        // Get generated frames
        $frames = Storage::files($outputDir);

        return [
            'frames' => $frames,
            'count' => count($frames),
        ];
    }

    public function createZipFromFrames(array $framePaths, string $zipPath): string
    {
        $zip = new \ZipArchive();
        $fullZipPath = Storage::path($zipPath);

        // Ensure directory exists
        $zipDir = dirname($fullZipPath);
        if (!file_exists($zipDir)) {
            mkdir($zipDir, 0755, true);
        }

        if ($zip->open($fullZipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new Exception("Could not create ZIP file");
        }

        foreach ($framePaths as $framePath) {
            $fullFramePath = Storage::path($framePath);
            $filename = basename($framePath);

            if (file_exists($fullFramePath)) {
                $zip->addFile($fullFramePath, $filename);
            }
        }

        $zip->close();

        return $zipPath;
    }

    public function checkFFmpegAvailable(): bool
    {
        $result = Process::run(['ffmpeg', '-version']);
        return $result->successful();
    }

    public function checkFFprobeAvailable(): bool
    {
        $result = Process::run(['ffprobe', '-version']);
        return $result->successful();
    }


}
