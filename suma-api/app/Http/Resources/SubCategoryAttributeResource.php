<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubCategoryAttributeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            // Attribut
            'id'   => $this->attribute->id,
            'name' => $this->attribute->name,
            'slug' => $this->attribute->slug,
            'type' => $this->attribute->type,
            'is_variant' => (bool) $this->attribute->is_variant,

            // Pivot
            'is_required' => (bool) $this->is_required,
            'is_visible'  => (bool) $this->is_visible,
            'sort_order'  => $this->sort_order,

            // Options
            'options' => AttributeOptionResource::collection(
                $this->attribute->options
            ),
        ];
    }
}
