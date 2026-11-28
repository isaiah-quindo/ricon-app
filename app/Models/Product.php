<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasUuids;

    protected $fillable = [
        'slug',
        'name',
        'eyebrow',
        'intro',
        'description',
        'price',
        'compare_at_price',
        'usd_price',
        'specs',
        'image',
        'image_back',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price'            => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'usd_price'        => 'integer',
        'specs'            => 'array',
        'is_active'        => 'boolean',
        'sort_order'       => 'integer',
    ];

    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('sort_order');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    // Launch images ship in public/images/shop; admin uploads go to s3
    public static function imageUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return str_starts_with($path, '/') ? $path : Storage::disk('s3')->url($path);
    }

    public function getImageUrlAttribute(): ?string
    {
        return static::imageUrl($this->image);
    }

    public function getImageBackUrlAttribute(): ?string
    {
        return static::imageUrl($this->image_back);
    }

    /**
     * The values a variant holds, in option order, as name/value pairs:
     * [['name' => 'Color', 'value' => 'Khaki'], ['name' => 'Size', 'value' => 'L']]
     */
    public function optionsFor(ProductVariant $variant): array
    {
        $chosen = $variant->values->pluck('id')->all();

        return $this->options->map(function (ProductOption $option) use ($chosen) {
            $value = $option->values->first(fn($v) => in_array($v->id, $chosen));

            return $value ? ['name' => $option->name, 'value' => $value->label] : null;
        })->filter()->values()->all();
    }

    // e.g. "Color: Khaki · Size: L"
    public function labelFor(ProductVariant $variant): string
    {
        return ProductVariant::formatOptions($this->optionsFor($variant));
    }

    // Best photo for a variant: its own, else the first picked value that has one, else the product's
    public function imageFor(ProductVariant $variant): ?string
    {
        if ($variant->image) {
            return $variant->image_url;
        }

        $chosen = $variant->values->pluck('id')->all();
        $value = $this->options->flatMap->values->first(fn($v) => $v->image_front && in_array($v->id, $chosen));

        return $value?->front_url ?? $this->image_url;
    }

    /**
     * Makes sure there's exactly one variant per combination of option values,
     * keeping the stock of combinations that survive. Combinations that no longer
     * exist are deleted; their past order lines keep their snapshot and just lose
     * the link. When a new option is added, each existing variant carries its
     * stock over to the new option's first value.
     */
    public function syncVariants(): void
    {
        $this->load('options.values');

        $combos = [[]];
        foreach ($this->options as $option) {
            $combos = collect($combos)
                ->flatMap(fn($combo) => $option->values->map(fn($v) => [...$combo, $v->id]))
                ->all();
        }

        $spare = $this->variants()->with('values')->get()->keyBy(fn(ProductVariant $v) => $v->signature);
        $missing = [];

        foreach ($combos as $combo) {
            $signature = ProductVariant::signatureOf($combo);

            if ($spare->has($signature)) {
                $spare->forget($signature);
            } else {
                $missing[] = $combo;
            }
        }

        foreach ($missing as $combo) {
            $heirKey = $spare->search(fn(ProductVariant $v) => $v->values->pluck('id')->diff($combo)->isEmpty());
            $variant = $heirKey !== false ? $spare->pull($heirKey) : $this->variants()->create(['stock' => 0]);
            $variant->values()->sync($combo);
        }

        $this->variants()->whereIn('id', $spare->pluck('id'))->delete();
        $this->unsetRelation('variants');
    }

    /**
     * Lays the variants out for the stock tables. With two or more options the
     * last one runs across and the rest run down; otherwise there's one column.
     *
     * @return array{across: ?ProductOption, columns: array, rows: array<array{values: array, cells: array}>}
     */
    public function stockGrid(): array
    {
        $across = $this->options->count() > 1 ? $this->options->last() : null;
        $down = $across ? $this->options->slice(0, -1) : $this->options;
        $columns = $across ? $across->values->all() : [null];
        $variants = $this->variants->keyBy(fn(ProductVariant $v) => $v->signature);

        $rows = [[]];
        foreach ($down as $option) {
            $rows = collect($rows)
                ->flatMap(fn($row) => $option->values->map(fn($v) => [...$row, $v]))
                ->all();
        }

        return [
            'across'  => $across,
            'columns' => $columns,
            'rows'    => array_map(fn(array $row) => [
                'values' => $row,
                'cells'  => array_map(fn($column) => $variants->get(
                    ProductVariant::signatureOf([...array_map(fn($v) => $v->id, $row), $column?->id])
                ), $columns),
            ], $rows),
        ];
    }

    /**
     * Everything the cart needs to render and price a line, keyed by variant id.
     * Prices and stock always come from here, never from the browser.
     */
    public static function catalog(): array
    {
        return static::active()->ordered()
            ->with(['options.values', 'variants.values'])
            ->get()
            ->flatMap(function (Product $product) {
                // Switched-off combinations never reach the cart
                return $product->variants->where('is_available', true)->map(function (ProductVariant $v) use ($product) {
                    $options = $product->optionsFor($v);

                    return [
                        'id'      => $v->id,
                        'product' => $product->slug,
                        'name'    => $product->name,
                        'options' => $options,
                        'label'   => ProductVariant::formatOptions($options),
                        'price'   => (float) $product->price,
                        'stock'   => $v->stock,
                        'image'   => $product->imageFor($v),
                    ];
                });
            })
            ->keyBy('id')
            ->all();
    }
}
