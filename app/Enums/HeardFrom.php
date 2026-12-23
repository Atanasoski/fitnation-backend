<?php

namespace App\Enums;

/**
 * Where a new user says they first heard about Fit Nation: one tap in
 * onboarding, never required. Stored as users.heard_from; null until they
 * answer. The app shows its own label for each value.
 */
enum HeardFrom: string
{
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case TikTok = 'tiktok';
    case YouTube = 'youtube';
    case Google = 'google';
    case AppStore = 'app_store';
    case ChatGpt = 'chatgpt';
    case Friend = 'friend';
    case Gym = 'gym';
    case Other = 'other';
}
