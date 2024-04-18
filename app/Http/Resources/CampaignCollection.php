<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

class CampaignCollection extends ResourceCollection
{
    public function toArray($request): Collection
    {
        $campaigns = $this->collection->map(function ($item, $key) {
            return collect($item)->except(['partner_id', 'conditions', 'legal'])->toArray();
        });

        return [
            'data' => $campaigns,
        ];
    }
}
