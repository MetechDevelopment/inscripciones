<?php

namespace App\Http\Resources;

use App\Models\Campaign;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class CampaignCollection extends ResourceCollection
{
    /** @return array{data: array<int, array{id: string, name: string, image: string|null, url: string}>} */
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->collection->map(static fn (Campaign $campaign): array => [
                'id' => $campaign->public_id,
                'name' => $campaign->name,
                'image' => $campaign->image,
                'url' => $campaign->url,
            ])->all(),
        ];
    }
}
