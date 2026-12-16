<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegistrationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array{id: mixed, user_id: mixed, product_id: mixed, unique_id: mixed, type: mixed, status: mixed, metadata: array<array-key, mixed>, user: array{name: mixed, email: mixed, last_name: mixed, tax_id: mixed, phone: mixed, company: mixed, position: mixed, data: mixed}, product: array{name: mixed}}
     */
    public function toArray($request): array
    {
        $metadata = $this->metadata;

        if (is_string($metadata)) {
            $decodedMetadata = json_decode($metadata, true);
            $metadata = json_last_error() === JSON_ERROR_NONE && is_array($decodedMetadata)
                ? $decodedMetadata
                : [];
        }

        if (! is_array($metadata)) {
            $metadata = [];
        }

        unset($metadata['promo'], $metadata['products'], $metadata['user_id']);

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'product_id' => $this->product_id,
            'unique_id' => $this->unique_id,
            'type' => $this->type,
            'status' => $this->status,
            'metadata' => $metadata,
            'user' => [
                'name' => $this->user->name,
                'email' => $this->user->email,
                'last_name' => $this->user->last_name,
                'tax_id' => $this->user->tax_id,
                'phone' => $this->user->phone,
                'company' => $this->user->company,
                'position' => $this->user->position,
                'data' => $this->user->data,
            ],
            'product' => [
                'name' => $this->product->name,
            ],
        ];
    }
}
