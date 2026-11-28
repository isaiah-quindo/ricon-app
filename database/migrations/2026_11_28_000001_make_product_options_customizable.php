<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Products were limited to colors and sizes. They now carry any number of named
 * options ("Color", "Size", "Distance", "Type"...), each with its own values, and a
 * variant is one value from every option. A product with no options is a single
 * item with one stock count.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            // "swatches" shows color dots, "buttons" shows labelled buttons
            $table->string('display')->default('buttons');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_option_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_option_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('hex', 7)->nullable();
            // Either a /images/... public path or an s3 key for admin uploads
            $table->string('image_front')->nullable();
            $table->string('image_back')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_variant_values', function (Blueprint $table) {
            $table->foreignUuid('product_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_option_value_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_variant_id', 'product_option_value_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            // The product's own photos: all a single item needs, and the fallback
            // when the picked options have no photo of their own
            $table->string('image')->nullable();
            $table->string('image_back')->nullable();
        });

        Schema::table('product_variants', function (Blueprint $table) {
            // Photo for this exact combination, e.g. "60K + Type B"
            $table->string('image')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            // Snapshot of the picked options: [{"name": "Color", "value": "Khaki"}, ...]
            $table->json('options')->nullable();
        });

        $this->convertColorsAndSizes();
        $this->convertOrderItems();

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique(['product_color_id', 'size']);
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_color_id');
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('size');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('sizes');
        });
        Schema::drop('product_colors');
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['color', 'size']);
        });
    }

    // Every product gets a "Color" option from its colors and, if it had sizes, a "Size" option
    private function convertColorsAndSizes(): void
    {
        $now = now();

        foreach (DB::table('products')->get() as $product) {
            $colorOptionId = (string) Str::uuid();
            DB::table('product_options')->insert([
                'id' => $colorOptionId, 'product_id' => $product->id, 'name' => 'Color',
                'display' => 'swatches', 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now,
            ]);

            // Colors keep their ids as option values
            foreach (DB::table('product_colors')->where('product_id', $product->id)->get() as $color) {
                DB::table('product_option_values')->insert([
                    'id'                => $color->id,
                    'product_option_id' => $colorOptionId,
                    'label'             => $color->label,
                    'hex'               => $color->hex,
                    'image_front'       => $color->image_front,
                    'image_back'        => $color->image_back,
                    'sort_order'        => $color->sort_order,
                    'created_at'        => $color->created_at,
                    'updated_at'        => $color->updated_at,
                ]);
            }

            $sizeValueIds = [];
            $sizes = json_decode($product->sizes ?? 'null', true) ?: [];
            if ($sizes) {
                $sizeOptionId = (string) Str::uuid();
                DB::table('product_options')->insert([
                    'id' => $sizeOptionId, 'product_id' => $product->id, 'name' => 'Size',
                    'display' => 'buttons', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);

                foreach (array_values($sizes) as $i => $size) {
                    $sizeValueIds[$size] = (string) Str::uuid();
                    DB::table('product_option_values')->insert([
                        'id' => $sizeValueIds[$size], 'product_option_id' => $sizeOptionId, 'label' => $size,
                        'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            foreach (DB::table('product_variants')->where('product_id', $product->id)->get() as $variant) {
                $valueIds = array_filter([$variant->product_color_id, $sizeValueIds[$variant->size] ?? null]);

                foreach ($valueIds as $valueId) {
                    DB::table('product_variant_values')->insert([
                        'product_variant_id'      => $variant->id,
                        'product_option_value_id' => $valueId,
                    ]);
                }
            }
        }
    }

    private function convertOrderItems(): void
    {
        foreach (DB::table('order_items')->get(['id', 'color', 'size']) as $item) {
            $options = [];
            if ($item->color) {
                $options[] = ['name' => 'Color', 'value' => $item->color];
            }
            if ($item->size) {
                $options[] = ['name' => 'Size', 'value' => $item->size];
            }

            DB::table('order_items')->where('id', $item->id)->update(['options' => json_encode($options)]);
        }
    }

    /**
     * Best effort: the first option becomes the colors and an option named "Size"
     * becomes the sizes. Products shaped any other way lose their extra options,
     * and products with no options lose their variants.
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('color')->nullable();
            $table->string('size')->nullable();
        });

        foreach (DB::table('order_items')->get(['id', 'options']) as $item) {
            $options = collect(json_decode($item->options ?? '[]', true));

            DB::table('order_items')->where('id', $item->id)->update([
                'color' => $options->firstWhere('name', 'Color')['value'] ?? null,
                'size'  => $options->firstWhere('name', 'Size')['value'] ?? null,
            ]);
        }

        Schema::create('product_colors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('hex', 7);
            $table->string('image_front')->nullable();
            $table->string('image_back')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->json('sizes')->nullable();
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->foreignUuid('product_color_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('size')->nullable();
        });

        foreach (DB::table('products')->get() as $product) {
            $options = DB::table('product_options')->where('product_id', $product->id)->orderBy('sort_order')->get();
            $colorOption = $options->first(fn($o) => $o->name !== 'Size');
            $sizeOption = $options->firstWhere('name', 'Size');

            $colors = $colorOption
                ? DB::table('product_option_values')->where('product_option_id', $colorOption->id)->get()->keyBy('id')
                : collect();
            $sizes = $sizeOption
                ? DB::table('product_option_values')->where('product_option_id', $sizeOption->id)->orderBy('sort_order')->get()->keyBy('id')
                : collect();

            foreach ($colors as $color) {
                DB::table('product_colors')->insert([
                    'id'          => $color->id,
                    'product_id'  => $product->id,
                    'label'       => $color->label,
                    'hex'         => $color->hex ?? '#888888',
                    'image_front' => $color->image_front,
                    'image_back'  => $color->image_back,
                    'sort_order'  => $color->sort_order,
                    'created_at'  => $color->created_at,
                    'updated_at'  => $color->updated_at,
                ]);
            }

            DB::table('products')->where('id', $product->id)->update([
                'sizes' => $sizes->isNotEmpty() ? json_encode($sizes->pluck('label')->values()) : null,
            ]);

            $seen = [];
            foreach (DB::table('product_variants')->where('product_id', $product->id)->get() as $variant) {
                $valueIds = DB::table('product_variant_values')->where('product_variant_id', $variant->id)->pluck('product_option_value_id');
                $colorId = $valueIds->first(fn($id) => $colors->has($id));
                $size = $sizes->get($valueIds->first(fn($id) => $sizes->has($id)))?->label;

                // Combinations that collapse onto the same color + size keep only the first
                if (! $colorId || isset($seen["{$colorId}|{$size}"])) {
                    DB::table('product_variants')->where('id', $variant->id)->delete();
                    continue;
                }

                $seen["{$colorId}|{$size}"] = true;
                DB::table('product_variants')->where('id', $variant->id)->update(['product_color_id' => $colorId, 'size' => $size]);
            }
        }

        Schema::table('product_variants', function (Blueprint $table) {
            $table->unique(['product_color_id', 'size']);
            $table->dropColumn('image');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['image', 'image_back']);
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('options');
        });

        Schema::dropIfExists('product_variant_values');
        Schema::dropIfExists('product_option_values');
        Schema::dropIfExists('product_options');
    }
};
