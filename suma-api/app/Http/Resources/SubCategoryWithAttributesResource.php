<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class SubCategoryWithAttributesResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id'   => $this->id,
            'name' => $this->name,

            'attributes' => $this->attributes
                ->sortBy('sort_order')
                ->map(function ($item) {
                    return [
                        'id'          => $item->attribute->id,
                        'name'        => $item->attribute->name,
                        'slug'        => $item->attribute->slug,
                        'type'        => $item->attribute->type,
                        'is_variant'  => (bool) $item->attribute->is_variant,

                        // 🔗 Infos pivot
                        'is_required' => (bool) $item->is_required,
                        'is_visible'  => (bool) $item->is_visible,
                        'sort_order'  => $item->sort_order,
                    ];
                })
                ->values(),
        ];
    }
}
