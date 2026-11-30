<?php

namespace App\Services\CctvAdapters;

class RtrwSiteAdapter extends AbstractPortalAdapter
{
    public function portalKey(): string
    {
        return 'rtrw.site';
    }

    public function portalName(): string
    {
        return 'RT/RW Site';
    }

    public function fetchFeeds(): array
    {
        return $this->fetchFromEndpointsOrHtml(
            [
                'https://rtrw.site/api/v1/cctvs',
                'https://rtrw.site/api/cctv',
                'https://rtrw.site/api/cameras',
                'https://rtrw.site/cctv.json',
            ],
            'https://rtrw.site/',
            'Indonesia'
        );
    }
}
