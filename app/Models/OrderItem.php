<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'order_id',
        'product_variant_id',
        'product_name',
        'options',
        'quantity',
        'unit_price',
        'line_total',
    ];

    protected $casts = [
        'options'    => 'array',
        'quantity'   => 'integer',
        'unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    // e.g. "Color: Khaki · Size: L", empty when the product had no options
    public function getOptionsLabelAttribute(): string
    {
        return ProductVariant::formatOptions($this->options);
    }

    // e.g. "Running in Constant Tee (Color: Khaki · Size: L)"
    public function getDescriptionAttribute(): string
    {
        return $this->product_name . ($this->options_label ? " ({$this->options_label})" : '');
    }
}
