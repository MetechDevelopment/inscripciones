<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'campaign_id' => $this->campaign?->public_id,
            'product_id' => (string) $this->product_id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'mode' => $this->mode,
            'place' => $this->place,
            'status' => $this->status,
            'start_date' => $this->start_date->format('Y-m-d H:i:s'),
            'end_date' => $this->end_date->format('Y-m-d H:i:s'),
            'url' => $this->url,
        ];
    }
}
