<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One buyable combination: a value from each of the product's options. This is
 * where stock lives. A product without options has a single variant with no values.
 * Combinations that aren't sold are switched off with is_available.
 */
class ProductVariant extends Model
{
    use HasUuids;

    protected $fillable = [
        'product_id',
        'stock',
        'image',
        'is_available',
    ];

    protected $casts = [
        'stock'        => 'integer',
        'is_available' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function values(): BelongsToMany
    {
        return $this->belongsToMany(ProductOptionValue::class, 'product_variant_values');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    // Identifies a combination regardless of the order its values are listed in
    public static function signatureOf(iterable $valueIds): string
    {
        return collect($valueIds)->filter()->sort()->implode('|');
    }

    public function getSignatureAttribute(): string
    {
        return static::signatureOf($this->values->pluck('id'));
    }

    // [['name' => 'Color', 'value' => 'Khaki'], ['name' => 'Size', 'value' => 'L']]
    public function getOptionsAttribute(): array
    {
        return $this->product->optionsFor($this);
    }

    // e.g. "Color: Khaki · Size: L", empty for a product without options
    public function getLabelAttribute(): string
    {
        return static::formatOptions($this->options);
    }

    public static function formatOptions(?array $options): string
    {
        return collect($options)->map(fn($o) => "{$o['name']}: {$o['value']}")->implode(' · ');
    }

    // The photo uploaded for this exact combination, if any
    public function getImageUrlAttribute(): ?string
    {
        return Product::imageUrl($this->image);
    }
}
