<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing the buyer chooses on a product, e.g. "Color", "Size" or "Distance".
 */
class ProductOption extends Model
{
    use HasUuids;

    // How the values are shown on the shop page
    public const DISPLAYS = [
        'buttons'  => 'Buttons',
        'swatches' => 'Color swatches',
    ];

    protected $fillable = [
        'product_id',
        'name',
        'display',
        'sort_order',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function values(): HasMany
    {
        return $this->hasMany(ProductOptionValue::class)->orderBy('sort_order');
    }
}
