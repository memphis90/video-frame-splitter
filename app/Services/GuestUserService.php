<?php
// app/Services/GuestUserService.php

namespace App\Services;

use Illuminate\Support\Facades\Session;
use Carbon\Carbon;

class GuestUserService
{
    private const SESSION_KEY = 'guest_user_data';
    private const MAX_DAILY_OPERATIONS = 3;

    public function getOrCreateGuestId(): string
    {
        $data = $this->getGuestData();

        if (!isset($data['guest_id'])) {
            $data['guest_id'] = 'guest_' . uniqid() . '_' . time();
            $this->saveGuestData($data);
        }

        return $data['guest_id'];
    }

    public function canProcessVideo(): bool
    {
        $data = $this->getGuestData();

        // Reset counter if it's a new day
        if (!isset($data['operations_date']) || $data['operations_date'] !== Carbon::today()->toDateString()) {
            $data['daily_operations_count'] = 0;
            $data['operations_date'] = Carbon::today()->toDateString();
            $this->saveGuestData($data);
            return true;
        }

        return ($data['daily_operations_count'] ?? 0) < self::MAX_DAILY_OPERATIONS;
    }

    public function incrementDailyOperations(): void
    {
        $data = $this->getGuestData();

        if (!isset($data['operations_date']) || $data['operations_date'] !== Carbon::today()->toDateString()) {
            $data['daily_operations_count'] = 1;
            $data['operations_date'] = Carbon::today()->toDateString();
        } else {
            $data['daily_operations_count'] = ($data['daily_operations_count'] ?? 0) + 1;
        }

        $this->saveGuestData($data);
    }

    public function getRemainingOperations(): int
    {
        $data = $this->getGuestData();

        if (!isset($data['operations_date']) || $data['operations_date'] !== Carbon::today()->toDateString()) {
            return self::MAX_DAILY_OPERATIONS;
        }

        return max(0, self::MAX_DAILY_OPERATIONS - ($data['daily_operations_count'] ?? 0));
    }

    public function getMaxDailyOperations(): int
    {
        return self::MAX_DAILY_OPERATIONS;
    }

    public function addVideoId(int $videoId): void
    {
        $data = $this->getGuestData();

        if (!isset($data['video_ids'])) {
            $data['video_ids'] = [];
        }

        $data['video_ids'][] = $videoId;
        $this->saveGuestData($data);
    }

    public function getVideoIds(): array
    {
        $data = $this->getGuestData();
        return $data['video_ids'] ?? [];
    }

    public function canAccessVideo(int $videoId): bool
    {
        return in_array($videoId, $this->getVideoIds());
    }

    private function getGuestData(): array
    {
        return Session::get(self::SESSION_KEY, []);
    }

    private function saveGuestData(array $data): void
    {
        Session::put(self::SESSION_KEY, $data);
    }
}
