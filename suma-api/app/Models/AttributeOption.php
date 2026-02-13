<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AttributeOption extends Model
{
    protected $fillable = [
        'attribute_id',
        'value',
        'label',
        'color',
        'image',
        'price_adjustment',
        'weight_adjustment',
        'sort_order',
        'is_default',
        'is_active'
    ];

    public function attribute()
    {
        return $this->belongsTo(Attribute::class);
    }
    public function products()
    {
        return $this->belongsToMany(Product::class, 'product_attribute_options');
    }

}
