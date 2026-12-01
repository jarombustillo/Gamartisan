<?php

namespace App\Support;

/**
 * A buyer's or seller's social profile link, used to contact them until the
 * site has its own messaging.
 */
class ContactLink
{
    private const NETWORKS = [
        'facebook.com' => 'Facebook',
        'fb.com' => 'Facebook',
        'fb.me' => 'Facebook',
        'm.me' => 'Messenger',
        'messenger.com' => 'Messenger',
        'instagram.com' => 'Instagram',
        'tiktok.com' => 'TikTok',
        'x.com' => 'X',
        'twitter.com' => 'X',
        'linkedin.com' => 'LinkedIn',
        'viber.com' => 'Viber',
        'wa.me' => 'WhatsApp',
        'whatsapp.com' => 'WhatsApp',
        't.me' => 'Telegram',
    ];

    /** Validation rules for the contactLink form field. */
    public static function rules(): array
    {
        return ['nullable', 'string', 'max:255', 'url:http,https'];
    }

    /** "Facebook", "Instagram", ... or the site's host name for anything else. */
    public static function label(?string $url): ?string
    {
        if (!$url) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);

        foreach (self::NETWORKS as $domain => $name) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return $name;
            }
        }

        return $host ?: 'Contact link';
    }
}
