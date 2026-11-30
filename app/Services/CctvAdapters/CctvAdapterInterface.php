<?php

namespace App\Services\CctvAdapters;

interface CctvAdapterInterface
{
    public function portalKey(): string;

    public function portalName(): string;

    /**
     * Fetch normalized camera feed items from the portal.
     * Must NEVER throw fatal exceptions on anti-bot/network failures; log and return empty/partial array.
     *
     * @return array{items: array<int, array<string, mixed>>, error: ?string}
     */
    public function fetchFeeds(): array;
}
