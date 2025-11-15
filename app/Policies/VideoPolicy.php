<?php
// app/Policies/VideoPolicy.php

namespace App\Policies;

use App\Models\User;
use App\Models\Video;
use App\Services\GuestUserService;

class VideoPolicy
{
    public function __construct(
        private GuestUserService $guestService
    ) {}

    public function view(?User $user, Video $video): bool
    {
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

    public function delete(?User $user, Video $video): bool
    {
        // Authenticated users can delete their own videos
        if ($user && $video->user_id === $user->id) {
            return true;
        }

        // Guest users can delete videos in their session
        if (!$user && $video->isGuest()) {
            return $this->guestService->canAccessVideo($video->id);
        }

        return false;
    }
}
