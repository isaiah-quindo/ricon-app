<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One choice within an option, e.g. "Khaki" or "60K". It can carry a swatch
 * color and its own photos.
 */
class ProductOptionValue extends Model
{
    use HasUuids;

    protected $fillable = [
        'product_option_id',
        'label',
        'hex',
        'image_front',
        'image_back',
        'sort_order',
    ];

    public function option(): BelongsTo
    {
        return $this->belongsTo(ProductOption::class, 'product_option_id');
    }

    public function getFrontUrlAttribute(): ?string
    {
        return Product::imageUrl($this->image_front);
    }

    public function getBackUrlAttribute(): ?string
    {
        return Product::imageUrl($this->image_back);
    }
}
