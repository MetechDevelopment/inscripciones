<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use JsonSerializable;

class RegistrationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array|Arrayable|JsonSerializable
     */
    public function toArray($request)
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
