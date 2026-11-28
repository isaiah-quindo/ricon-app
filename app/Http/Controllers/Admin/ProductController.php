<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    private const IMAGE_RULE = 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120';
    private const MAX_OPTIONS = 4;
    private const MAX_VARIANTS = 200;

    public function index()
    {
        $products = Product::ordered()->with(['options.values', 'variants.values'])->get();

        return view('admin.products.index', [
            'products' => $products,
            'sold'     => $this->soldByVariant(),
        ]);
    }

    public function create()
    {
        return view('admin.products.create', ['product' => new Product(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $product = DB::transaction(function () use ($request) {
            $product = Product::create($this->validated($request));
            $this->savePhoto($request, $product);
            $this->saveOptions($request, $product);
            $product->syncVariants();

            return $product;
        });

        return redirect()->route('admin.products.edit', $product)
            ->with('success', "{$product->name} created. Enter stock below to start selling.");
    }

    public function edit(Product $product)
    {
        $product->load(['options.values', 'variants.values']);

        return view('admin.products.edit', [
            'product' => $product,
            'sold'    => $this->soldByVariant(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($request, $product) {
            $product->update($this->validated($request, $product));
            $this->savePhoto($request, $product);
            $this->saveOptions($request, $product);
            $product->syncVariants();
        });

        return back()->with('success', "{$product->name} saved.");
    }

    /**
     * Applies each edit as a change from the count the admin was looking at, so
     * orders placed while the page was open aren't put back on the shelf.
     * Also saves which combinations are sold at all.
     */
    public function updateStock(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'stock'      => 'required|array',
            'stock.*'    => 'required|integer|min:0|max:100000',
            'original'   => 'required|array',
            'original.*' => 'required|integer|min:0',
            'available'   => 'nullable|array',
            'available.*' => 'boolean',
        ]);

        DB::transaction(function () use ($validated, $product) {
            foreach ($validated['stock'] as $variantId => $stock) {
                $delta = $stock - ($validated['original'][$variantId] ?? $stock);
                if ($delta === 0) {
                    continue;
                }

                $variant = $product->variants()->whereKey($variantId)->lockForUpdate()->first();
                $variant?->update(['stock' => max(0, $variant->stock + $delta)]);
            }
        });

        // Combinations the admin switched off (or back on) in the same table
        foreach ($validated['available'] ?? [] as $variantId => $available) {
            $product->variants()->whereKey($variantId)->update(['is_available' => (bool) $available]);
        }

        return back()->with('success', "Stock updated for {$product->name}.");
    }

    // Photos for exact combinations, for products whose look depends on more than one option
    public function updateVariantPhotos(Request $request, Product $product): RedirectResponse
    {
        $request->validate([
            'photos'   => 'nullable|array',
            'photos.*' => self::IMAGE_RULE,
            'remove'   => 'nullable|array',
        ]);

        foreach ($product->variants as $variant) {
            if ($file = $request->file("photos.{$variant->id}")) {
                $variant->update(['image' => $file->store('shop_products', 's3')]);
            } elseif ($request->boolean("remove.{$variant->id}")) {
                $variant->update(['image' => null]);
            }
        }

        return back()->with('success', "Photos updated for {$product->name}.");
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $request->merge(['slug' => Str::slug($request->input('slug') ?: $request->input('name'))]);

        $data = $request->validate([
            'name'             => 'required|string|max:255',
            'slug'             => ['required', 'string', 'max:255', Rule::unique('products', 'slug')->ignore($product)],
            'eyebrow'          => 'nullable|string|max:60',
            'intro'            => 'nullable|string|max:1000',
            'description'      => 'nullable|string|max:2000',
            'price'            => 'required|numeric|min:0',
            'compare_at_price' => 'nullable|numeric|min:0',
            'usd_price'        => 'nullable|integer|min:0',
            'specs_text'       => 'nullable|string|max:2000',
            'sort_order'       => 'nullable|integer|min:0',
            'is_active'        => 'boolean',
            'image'            => self::IMAGE_RULE,
            'image_back'       => self::IMAGE_RULE,
            'remove_image'     => 'nullable|boolean',
            'remove_image_back' => 'nullable|boolean',
            'options'                         => 'nullable|array|max:' . self::MAX_OPTIONS,
            'options.*.id'                    => 'nullable|uuid',
            'options.*.name'                  => 'required|string|max:40',
            'options.*.display'               => ['required', Rule::in(array_keys(ProductOption::DISPLAYS))],
            'options.*.values'                => 'required|array|min:1|max:30',
            'options.*.values.*.id'           => 'nullable|uuid',
            'options.*.values.*.label'        => 'required|string|max:60',
            'options.*.values.*.hex'          => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'options.*.values.*.front_image'  => self::IMAGE_RULE,
            'options.*.values.*.back_image'   => self::IMAGE_RULE,
            'options.*.values.*.remove_front' => 'nullable|boolean',
            'options.*.values.*.remove_back'  => 'nullable|boolean',
        ], [
            'options.max'                     => 'A product can have up to ' . self::MAX_OPTIONS . ' options.',
            'options.*.name.required'         => 'Give every option a name.',
            'options.*.values.required'       => 'Every option needs at least one value.',
            'options.*.values.*.label.required' => 'Fill in or remove the empty option values.',
            'options.*.values.*.hex.regex'    => 'Use a hex color like #C9B68A.',
        ]);

        $this->checkOptions($data['options'] ?? []);

        // "Fit: One size" per line → ["Fit" => "One size"]
        $specs = collect(preg_split('/\R/', $data['specs_text'] ?? ''))
            ->map(fn($line) => array_map('trim', explode(':', $line, 2)))
            ->filter(fn($pair) => count($pair) === 2 && $pair[0] !== '' && $pair[1] !== '')
            ->mapWithKeys(fn($pair) => [$pair[0] => $pair[1]])
            ->all();

        return [
            'name'             => $data['name'],
            'slug'             => $data['slug'],
            'eyebrow'          => $data['eyebrow'] ?? null,
            'intro'            => $data['intro'] ?? null,
            'description'      => $data['description'] ?? null,
            'price'            => $data['price'],
            'compare_at_price' => $data['compare_at_price'] ?? null,
            'usd_price'        => $data['usd_price'] ?? null,
            'specs'            => $specs ?: null,
            'sort_order'       => $data['sort_order'] ?? 0,
            'is_active'        => $request->boolean('is_active'),
        ];
    }

    // The rules that span rows: names can't repeat and the combinations must stay manageable
    private function checkOptions(array $options): void
    {
        $errors = [];
        $names = collect($options)->map(fn($o) => mb_strtolower(trim($o['name'])));

        if ($names->duplicates()->isNotEmpty()) {
            $errors[] = 'Each option needs a different name.';
        }

        foreach ($options as $option) {
            $labels = collect($option['values'])->map(fn($v) => mb_strtolower(trim($v['label'])));

            if ($labels->duplicates()->isNotEmpty()) {
                $errors[] = "{$option['name']} has the same value more than once.";
            }
            if ($option['display'] === 'swatches' && collect($option['values'])->contains(fn($v) => empty($v['hex']))) {
                $errors[] = "Pick a swatch color for every {$option['name']} value.";
            }
        }

        $combinations = array_product(array_map(fn($o) => count($o['values']), $options));
        if ($combinations > self::MAX_VARIANTS) {
            $errors[] = "That makes {$combinations} combinations to stock. Keep it to " . self::MAX_VARIANTS . ' or fewer.';
        }

        if ($errors) {
            throw ValidationException::withMessages(['options' => $errors]);
        }
    }

    // The product's own front and back photos
    private function savePhoto(Request $request, Product $product): void
    {
        foreach (['image', 'image_back'] as $field) {
            if ($file = $request->file($field)) {
                $product->update([$field => $file->store('shop_products', 's3')]);
            } elseif ($request->boolean("remove_{$field}")) {
                $product->update([$field => null]);
            }
        }
    }

    /**
     * Upserts the submitted options and their values in order, then deletes the
     * ones that were removed from the form (their variants and stock go with them).
     */
    private function saveOptions(Request $request, Product $product): void
    {
        $keepOptions = [];
        $keepValues = [];
        $position = 0;

        foreach ($request->input('options', []) as $optionKey => $row) {
            $option = isset($row['id']) ? $product->options()->find($row['id']) : null;
            $option ??= new ProductOption(['product_id' => $product->id]);
            $option->fill(['name' => $row['name'], 'display' => $row['display'], 'sort_order' => $position++])->save();
            $keepOptions[] = $option->id;

            $valuePosition = 0;
            foreach ($row['values'] as $valueKey => $valueRow) {
                $value = isset($valueRow['id']) ? $option->values()->find($valueRow['id']) : null;
                $value ??= new ProductOptionValue(['product_option_id' => $option->id]);

                $value->fill([
                    'label'      => $valueRow['label'],
                    'hex'        => $option->display === 'swatches' ? strtoupper($valueRow['hex']) : null,
                    'sort_order' => $valuePosition++,
                ]);

                foreach (['front', 'back'] as $side) {
                    if ($file = $request->file("options.{$optionKey}.values.{$valueKey}.{$side}_image")) {
                        $value->{"image_{$side}"} = $file->store('shop_products', 's3');
                    } elseif (! empty($valueRow["remove_{$side}"])) {
                        $value->{"image_{$side}"} = null;
                    }
                }

                $value->save();
                $keepValues[] = $value->id;
            }
        }

        $removed = ProductOptionValue::whereIn('product_option_id', $product->options()->pluck('id'))
            ->whereNotIn('id', $keepValues)
            ->pluck('id');

        // Their variants go first, so syncVariants() never mistakes one for a survivor
        $product->variants()->whereHas('values', fn($q) => $q->whereIn('product_option_values.id', $removed))->delete();
        ProductOptionValue::whereIn('id', $removed)->delete();
        $product->options()->whereNotIn('id', $keepOptions)->delete();
    }

    // Units tied up in orders that still hold stock, keyed by variant id
    private function soldByVariant(): array
    {
        return OrderItem::query()
            ->whereNotNull('product_variant_id')
            ->whereHas('order', fn($q) => $q->whereNotIn('status', Order::RELEASES_STOCK))
            ->selectRaw('product_variant_id, sum(quantity) as qty')
            ->groupBy('product_variant_id')
            ->pluck('qty', 'product_variant_id')
            ->map(fn($q) => (int) $q)
            ->all();
    }
}
