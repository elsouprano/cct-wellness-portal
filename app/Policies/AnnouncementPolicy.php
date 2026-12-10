<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;

class AnnouncementPolicy
{
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isCounselor();
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $this->ownsOrIsAdmin($user, $announcement);
    }

    public function unpublish(User $user, Announcement $announcement): bool
    {
        return $this->ownsOrIsAdmin($user, $announcement);
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->ownsOrIsAdmin($user, $announcement);
    }

    private function ownsOrIsAdmin(User $user, Announcement $announcement): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isCounselor()) {
            return false;
        }

        return (int) $announcement->user_id === (int) $user->id;
    }
}
