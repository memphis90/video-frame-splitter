<?php
// app/Models/Video.php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Video extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'guest_id',
        'original_filename',
        'stored_path',
        'status',
        'mode',
        'fps',
        'interval_seconds',
        'format',
        'resize_width',
        'resize_height',
        'duration',
        'filesize',
        'zip_path',
        'error_message',
        'frames_count',
        'completed_at',
    ];

    protected $casts = [
        'fps' => 'float',
        'interval_seconds' => 'float',
        'duration' => 'integer',
        'filesize' => 'integer',
        'frames_count' => 'integer',
        'completed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isProcessing(): bool
    {
        return in_array($this->status, ['queued', 'processing']);
    }

    public function getDownloadUrl(): ?string
    {
        if (!$this->isCompleted() || !$this->zip_path) {
            return null;
        }

        return route('videos.download', $this->id);
    }

    public function getFormattedFilesize(): string
    {
        if (!$this->filesize) {
            return 'N/A';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = $this->filesize;
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }

    public function getFormattedDuration(): string
    {
        if (!$this->duration) {
            return 'N/A';
        }

        $minutes = floor($this->duration / 60);
        $seconds = $this->duration % 60;

        return sprintf('%d:%02d', $minutes, $seconds);
    }
}
