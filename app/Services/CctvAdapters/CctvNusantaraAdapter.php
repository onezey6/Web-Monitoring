<?php

namespace App\Services\CctvAdapters;

class CctvNusantaraAdapter extends AbstractPortalAdapter
{
    public function portalKey(): string
    {
        return 'cctvnusantara';
    }

    public function portalName(): string
    {
        return 'CCTV Nusantara';
    }

    public function fetchFeeds(): array
    {
        return $this->fetchFromEndpointsOrHtml(
            [
                'https://cctvnusantara.com/api/cctv',
                'https://cctvnusantara.com/api/cameras',
                'https://cctvnusantara.com/data/cctv.json',
            ],
            'https://cctvnusantara.com/',
            'Nusantara'
        );
    }
}
