<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmed;
use App\Mail\OrderPaymentRejected;
use App\Mail\OrderShipped;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The launch catalog (trail cap + tee) is seeded by migration with zero stock:
 * the cap has a Color option, the tee has Color and Size.
 */
class ShopOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
        Mail::fake();

        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    // The variant made of exactly these option values, e.g. variant('trail-cap', 'Khaki')
    private function variant(string $slug, ?string ...$labels): ProductVariant
    {
        $labels = collect($labels)->filter()->sort()->values()->all();

        return Product::firstWhere('slug', $slug)->variants()->with('values')->get()
            ->sole(fn(ProductVariant $v) => $v->values->pluck('label')->sort()->values()->all() === $labels);
    }

    private function stocked(string $slug, ?string $first = null, ?string $second = null, int $stock = 10): ProductVariant
    {
        $variant = $this->variant($slug, $first, $second);
        $variant->update(['stock' => $stock]);

        return $variant;
    }

    private function productFields(array $overrides = []): array
    {
        return array_merge(['name' => 'Trail Tote', 'price' => 399, 'is_active' => '1'], $overrides);
    }

    private function checkout(array $items, array $overrides = [])
    {
        return $this->post(route('shop.store'), array_merge([
            'items'            => $items,
            'full_name'        => 'Juan Dela Cruz',
            'email'            => 'runner@example.com',
            'mobile_number'    => '09171234567',
            'shipping_area'    => 'ncr',
            'address_line'     => '12 Session Rd, Brgy. Malcolm',
            'city'             => 'Quezon City',
            'province'         => 'Metro Manila',
            'postal_code'      => '1100',
            'proof_of_payment' => UploadedFile::fake()->image('receipt.jpg'),
            'payment_consent'  => '1',
        ], $overrides));
    }

    private function placeOrder(): Order
    {
        $cap = $this->stocked('trail-cap', 'Khaki', null, 5);
        $this->checkout([['variant_id' => $cap->id, 'quantity' => 2]])->assertRedirect(route('shop.success'));

        return Order::sole();
    }

    // ---------------------------------------------------------------- public

    public function test_shop_and_checkout_pages_render_the_catalog(): void
    {
        $this->stocked('running-in-constant-tee', 'Army Green', 'L', 3);

        $this->get('/shop')
            ->assertOk()
            ->assertSee('TGC100 Trail Cap')
            ->assertSee('Running in Constant Tee')
            ->assertSee('Add to Cart')
            ->assertSee('tee-army-back.png', false);

        $this->get('/shop/checkout')
            ->assertOk()
            ->assertSee('Complete Your Order')
            ->assertSee('7-591-41115-4')
            ->assertSee('Mindanao');
    }

    public function test_cart_checkout_creates_one_order_with_every_item_and_takes_stock(): void
    {
        $cap = $this->stocked('trail-cap', 'Sage Green', null, 5);
        $tee = $this->stocked('running-in-constant-tee', 'Black', 'M', 4);

        $this->checkout([
            ['variant_id' => $cap->id, 'quantity' => 2],
            ['variant_id' => $tee->id, 'quantity' => 1],
            ['variant_id' => $cap->id, 'quantity' => 1], // same item twice merges
        ], ['shipping_area' => 'visayas'])->assertRedirect(route('shop.success'));

        $order = Order::with('items')->sole();
        $this->assertSame('payment_submitted', $order->status);
        $this->assertMatchesRegularExpression('/^TGC-[A-HJKMNP-Z2-9]{6}$/', $order->reference);
        $this->assertCount(2, $order->items);
        $this->assertEquals(650 * 4, $order->subtotal);
        $this->assertEquals(220, $order->shipping_fee);
        $this->assertEquals(650 * 4 + 220, $order->total);
        Storage::disk('s3')->assertExists($order->payment_proof_path);

        $teeLine = $order->items->firstWhere('product_variant_id', $tee->id);
        $this->assertSame([['name' => 'Color', 'value' => 'Black'], ['name' => 'Size', 'value' => 'M']], $teeLine->options);
        $this->assertSame('Color: Black · Size: M', $teeLine->options_label);

        $this->assertSame(2, $cap->fresh()->stock);
        $this->assertSame(3, $tee->fresh()->stock);

        $this->get(route('shop.success'))->assertOk()->assertSee($order->reference);
    }

    public function test_no_order_is_placed_when_the_proof_cannot_be_saved(): void
    {
        $cap = $this->stocked('trail-cap', 'Khaki', null, 5);
        // Same as S3 refusing the upload: no exception, just false.
        config(['filesystems.disks.s3' => ['driver' => 'local', 'root' => __FILE__]]);
        Storage::forgetDisk('s3');

        $this->checkout([['variant_id' => $cap->id, 'quantity' => 2]])->assertSessionHasErrors('proof_of_payment');
        $this->assertSame([0, 5], [Order::count(), $cap->fresh()->stock]);
        Mail::assertNothingOutgoing();
    }

    public function test_success_page_without_an_order_goes_back_to_the_shop(): void
    {
        $this->get(route('shop.success'))->assertRedirect(route('shop.index'));
    }

    public function test_pickup_needs_no_address_but_delivery_does(): void
    {
        $cap = $this->stocked('trail-cap', 'Black');

        $this->checkout([['variant_id' => $cap->id, 'quantity' => 1]], [
            'shipping_area' => 'luzon', 'address_line' => '', 'city' => '', 'province' => '', 'postal_code' => '',
        ])->assertSessionHasErrors(['address_line', 'city', 'province', 'postal_code']);
        $this->assertSame(0, Order::count());

        $this->checkout([['variant_id' => $cap->id, 'quantity' => 1]], [
            'shipping_area' => 'pickup', 'address_line' => '', 'city' => '', 'province' => '', 'postal_code' => '',
        ])->assertRedirect(route('shop.success'));

        $order = Order::sole();
        $this->assertTrue($order->isPickup());
        $this->assertEquals(0, $order->shipping_fee);
        $this->assertEquals(650, $order->total);
    }

    public function test_checkout_refuses_more_than_is_in_stock(): void
    {
        $tee = $this->stocked('running-in-constant-tee', 'Khaki', 'S', 1);

        $this->checkout([['variant_id' => $tee->id, 'quantity' => 2]])
            ->assertSessionHasErrors('items');

        $this->assertSame(0, Order::count());
        $this->assertSame(1, $tee->fresh()->stock);
        $this->assertEmpty(Storage::disk('s3')->allFiles());
    }

    public function test_checkout_requires_proof_consent_and_known_items(): void
    {
        $this->checkout([['variant_id' => '9d6f6c1e-0000-4000-8000-000000000000', 'quantity' => 1]], [
            'proof_of_payment' => null,
            'payment_consent'  => null,
        ])->assertSessionHasErrors(['proof_of_payment', 'payment_consent']);

        $this->checkout([['variant_id' => '9d6f6c1e-0000-4000-8000-000000000000', 'quantity' => 1]])
            ->assertSessionHasErrors('items');

        $this->checkout([])->assertSessionHasErrors('items');
    }

    public function test_hidden_products_cannot_be_bought(): void
    {
        $cap = $this->stocked('trail-cap', 'Khaki');
        Product::where('slug', 'trail-cap')->update(['is_active' => false]);

        $this->checkout([['variant_id' => $cap->id, 'quantity' => 1]])->assertSessionHasErrors('items');
        $this->assertSame(0, Order::count());
        $this->get('/shop')->assertDontSee('TGC100 Trail Cap');
    }

    // ----------------------------------------------------------------- admin

    public function test_admin_confirms_payment_and_emails_the_buyer(): void
    {
        $order = $this->placeOrder();

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Confirm Payment')
            ->assertSee('TGC100 Trail Cap')
            ->assertSee('12 Session Rd');

        $this->actingAs($this->admin)
            ->post(route('admin.orders.confirm', $order), ['send_email' => '1'])
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('confirmed', $order->status);
        $this->assertTrue($order->paymentVerifiedBy->is($this->admin));
        $this->assertNotNull($order->confirmation_emailed_at);
        Mail::assertSent(OrderConfirmed::class, fn($m) => $m->hasTo('runner@example.com') && $m->order->is($order));
    }

    public function test_admin_can_confirm_without_emailing_then_send_it_later(): void
    {
        $order = $this->placeOrder();

        $this->actingAs($this->admin)->post(route('admin.orders.confirm', $order));
        $this->assertSame('confirmed', $order->fresh()->status);
        Mail::assertNothingSent();

        $this->actingAs($this->admin)->post(route('admin.orders.resendConfirmation', $order))->assertSessionHas('success');
        Mail::assertSent(OrderConfirmed::class, 1);
    }

    public function test_rejecting_a_payment_restocks_and_emails_the_reason(): void
    {
        $order = $this->placeOrder();
        $cap = $this->variant('trail-cap', 'Khaki');
        $this->assertSame(3, $cap->stock);

        $this->actingAs($this->admin)->patch(route('admin.orders.updateNotes', $order), ['admin_notes' => 'Internal only']);
        $this->actingAs($this->admin)
            ->post(route('admin.orders.reject', $order), ['reason' => 'Receipt amount does not match.'])
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('rejected', $order->status);
        $this->assertSame('Receipt amount does not match.', $order->rejection_reason);
        $this->assertSame(5, $cap->fresh()->stock);

        Mail::assertSent(OrderPaymentRejected::class, function ($mail) {
            $html = $mail->render();
            return str_contains($html, 'Receipt amount does not match.') && ! str_contains($html, 'Internal only');
        });
    }

    public function test_shipping_records_tracking_and_emails_it(): void
    {
        $order = $this->placeOrder();

        // Can't ship before payment is confirmed
        $this->actingAs($this->admin)->post(route('admin.orders.ship', $order), ['tracking_number' => '123456789012'])
            ->assertSessionHas('error');
        Mail::assertNothingSent();

        $this->actingAs($this->admin)->post(route('admin.orders.confirm', $order));
        $this->actingAs($this->admin)
            ->post(route('admin.orders.ship', $order), ['tracking_number' => ' 123456789012 '])
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('shipped', $order->status);
        $this->assertSame('123456789012', $order->tracking_number);
        $this->assertNotNull($order->shipped_at);
        $this->assertStringEndsWith('123456789012', $order->tracking_url);

        Mail::assertSent(OrderShipped::class, fn($m) => str_contains($m->render(), '123456789012'));

        // Correcting the number re-sends it
        $this->actingAs($this->admin)->post(route('admin.orders.ship', $order), ['tracking_number' => '999']);
        $this->assertSame('999', $order->fresh()->tracking_number);
        Mail::assertSent(OrderShipped::class, 2);
    }

    public function test_cancelling_restocks_and_reopening_takes_stock_back_when_available(): void
    {
        $order = $this->placeOrder();
        $cap = $this->variant('trail-cap', 'Khaki');

        $this->actingAs($this->admin)->patch(route('admin.orders.updateStatus', $order), ['status' => 'cancelled']);
        $this->assertSame(5, $cap->fresh()->stock);

        $this->actingAs($this->admin)->patch(route('admin.orders.updateStatus', $order), ['status' => 'confirmed']);
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame(3, $cap->fresh()->stock);

        // Cancel again, sell out, then reopening fails and leaves everything as it was
        $this->actingAs($this->admin)->patch(route('admin.orders.updateStatus', $order), ['status' => 'cancelled']);
        $cap->update(['stock' => 1]);

        $this->actingAs($this->admin)->patch(route('admin.orders.updateStatus', $order), ['status' => 'payment_submitted'])
            ->assertSessionHasErrors('items');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(1, $cap->fresh()->stock);

        $this->actingAs($this->admin)->patch(route('admin.orders.updateStatus', $order), ['status' => 'bogus'])
            ->assertSessionHasErrors('status');
    }

    public function test_admin_lists_filters_and_exports_orders(): void
    {
        $order = $this->placeOrder();
        $tee = $this->stocked('running-in-constant-tee', 'Black', 'XL');
        $this->checkout([['variant_id' => $tee->id, 'quantity' => 1]], ['full_name' => 'Maria Santos', 'shipping_area' => 'pickup']);

        $this->actingAs($this->admin)->get('/admin/orders')
            ->assertOk()
            ->assertSee('Juan Dela Cruz')
            ->assertSee('Maria Santos');

        $this->actingAs($this->admin)->get('/admin/orders?product=' . urlencode('Running in Constant Tee'))
            ->assertSee('Maria Santos')
            ->assertDontSee('Juan Dela Cruz');

        $this->actingAs($this->admin)->get('/admin/orders?shipping_area=ncr')
            ->assertSee('Juan Dela Cruz')
            ->assertDontSee('Maria Santos');

        $csv = $this->actingAs($this->admin)->get('/admin/orders/export')->streamedContent();
        $this->assertStringContainsString($order->reference, $csv);
        $this->assertStringContainsString('"Running in Constant Tee","Color: Black · Size: XL"', $csv);
    }

    public function test_stock_edits_apply_as_a_change_so_concurrent_sales_are_kept(): void
    {
        $cap = $this->stocked('trail-cap', 'Black', null, 10);
        $sage = $this->variant('trail-cap', 'Sage Green');
        $product = Product::firstWhere('slug', 'trail-cap');

        // Admin's page showed 10 and 0; a sale of 2 lands before they save
        $cap->update(['stock' => 8]);

        $this->actingAs($this->admin)->patch(route('admin.products.updateStock', $product), [
            'original' => [$cap->id => 10, $sage->id => 0],
            'stock'    => [$cap->id => 15, $sage->id => 0],
        ])->assertSessionHas('success');

        $this->assertSame(13, $cap->fresh()->stock);
        $this->assertSame(0, $sage->fresh()->stock);
    }

    public function test_admin_creates_a_product_and_variants_follow_its_options(): void
    {
        $this->actingAs($this->admin)->get(route('admin.products.index'))->assertOk()->assertSee('Running in Constant Tee');
        $this->actingAs($this->admin)->get(route('admin.products.create'))->assertOk()->assertSee('Custom Option');

        $this->actingAs($this->admin)->post(route('admin.products.store'), $this->productFields([
            'specs_text' => "Fabric: Canvas\nnot a spec line",
            'options'    => [
                'o0' => ['name' => 'Color', 'display' => 'swatches', 'values' => [
                    'v0' => ['label' => 'Forest', 'hex' => '#1b4332', 'front_image' => UploadedFile::fake()->image('tote.png')],
                ]],
            ],
        ]))->assertRedirect();

        $tote = Product::firstWhere('slug', 'trail-tote');
        $this->assertSame(['Fabric' => 'Canvas'], $tote->specs);
        $this->assertCount(1, $tote->variants);
        $forest = $tote->options->sole()->values->sole();
        $this->assertSame('#1B4332', $forest->hex);
        Storage::disk('s3')->assertExists($forest->image_front);

        $this->variant('trail-tote', 'Forest')->update(['stock' => 7]);

        // Add a second color and a brand new Size option
        $this->actingAs($this->admin)->put(route('admin.products.update', $tote), $this->productFields([
            'slug'    => 'trail-tote',
            'options' => [
                'o0' => ['id' => $tote->options->sole()->id, 'name' => 'Color', 'display' => 'swatches', 'values' => [
                    'v0' => ['id' => $forest->id, 'label' => 'Forest', 'hex' => '#1B4332'],
                    'v1' => ['label' => 'Sand', 'hex' => '#c9b68a'],
                ]],
                'o1' => ['name' => 'Size', 'display' => 'buttons', 'values' => [
                    'v0' => ['label' => 'S'],
                    'v1' => ['label' => 'L'],
                ]],
            ],
        ]))->assertSessionHasNoErrors();

        $tote->refresh();
        $this->assertSame(['Color', 'Size'], $tote->options->pluck('name')->all());
        $this->assertCount(4, $tote->variants);
        $this->assertSame($forest->image_front, $forest->fresh()->image_front);

        // Existing stock moves to the new option's first value instead of being lost
        $this->assertSame(7, $this->variant('trail-tote', 'Forest', 'S')->stock);
        $this->assertSame(0, $this->variant('trail-tote', 'Forest', 'L')->stock);

        $this->actingAs($this->admin)->get(route('admin.products.edit', $tote))
            ->assertOk()
            ->assertSee('Save Stock')
            ->assertSee('Photos per combination');
    }

    public function test_products_can_use_any_options_with_a_photo_per_combination(): void
    {
        $this->actingAs($this->admin)->post(route('admin.products.store'), $this->productFields([
            'name'    => 'Sticker Sheet',
            'price'   => 120,
            'options' => [
                'o0' => ['name' => 'Distance', 'display' => 'buttons', 'values' => [
                    'v0' => ['label' => '100'], 'v1' => ['label' => '60K'], 'v2' => ['label' => '21K'], 'v3' => ['label' => '10K'],
                ]],
                'o1' => ['name' => 'Type', 'display' => 'buttons', 'values' => [
                    'v0' => ['label' => 'A'], 'v1' => ['label' => 'B'],
                ]],
            ],
        ]))->assertSessionHasNoErrors();

        $sheet = Product::firstWhere('slug', 'sticker-sheet');
        $this->assertCount(8, $sheet->variants);

        $variant = $this->stocked('sticker-sheet', '60K', 'B', 3);
        $this->actingAs($this->admin)->patch(route('admin.products.updateVariantPhotos', $sheet), [
            'photos' => [$variant->id => UploadedFile::fake()->image('60k-b.png')],
        ])->assertSessionHas('success');
        Storage::disk('s3')->assertExists($variant->fresh()->image);

        $this->get('/shop')->assertOk()->assertSee('Sticker Sheet')->assertSee('Distance')->assertSee(basename($variant->fresh()->image), false);

        $this->checkout([['variant_id' => $variant->id, 'quantity' => 2]])->assertRedirect(route('shop.success'));

        $line = Order::sole()->items->sole();
        $this->assertSame('Distance: 60K · Type: B', $line->options_label);
        $this->assertEquals(240, $line->line_total);
        $this->assertSame(1, $variant->fresh()->stock);

        $this->actingAs($this->admin)->patch(route('admin.products.updateVariantPhotos', $sheet), [
            'remove' => [$variant->id => '1'],
        ]);
        $this->assertNull($variant->fresh()->image);
    }

    public function test_combinations_that_are_not_sold_can_be_switched_off(): void
    {
        $tee = Product::firstWhere('slug', 'running-in-constant-tee');
        $off = $this->stocked('running-in-constant-tee', 'Black', 'XL', 5);
        $on = $this->stocked('running-in-constant-tee', 'Black', 'M', 5);

        $this->actingAs($this->admin)->get(route('admin.products.edit', $tee))->assertOk()->assertSee('Available');

        $this->actingAs($this->admin)->patch(route('admin.products.updateStock', $tee), [
            'original'  => [$off->id => 5, $on->id => 5],
            'stock'     => [$off->id => 5, $on->id => 4],
            'available' => [$off->id => '0', $on->id => '1'],
        ])->assertSessionHas('success');

        $this->assertFalse($off->fresh()->is_available);
        $this->assertTrue($on->fresh()->is_available);
        $this->assertSame(4, $on->fresh()->stock);

        // Gone from the shop and the cart catalog, and refused even if posted directly
        $this->assertArrayNotHasKey($off->id, Product::catalog());
        $this->assertArrayHasKey($on->id, Product::catalog());
        $this->get('/shop')->assertOk()->assertDontSee($off->id)->assertSee($on->id);
        $this->actingAs($this->admin)->get(route('admin.products.index'))->assertSee('Not sold');

        $this->checkout([['variant_id' => $off->id, 'quantity' => 1]])->assertSessionHasErrors('items');
        $this->assertSame(0, Order::count());
        $this->assertSame(5, $off->fresh()->stock);

        // Editing the product's details keeps the switch
        $tee->syncVariants();
        $this->assertFalse($off->fresh()->is_available);

        $this->actingAs($this->admin)->patch(route('admin.products.updateStock', $tee), [
            'original' => [$off->id => 5], 'stock' => [$off->id => 5], 'available' => [$off->id => '1'],
        ]);
        $this->checkout([['variant_id' => $off->id, 'quantity' => 1]])->assertRedirect(route('shop.success'));
    }

    public function test_a_product_without_options_is_a_single_item(): void
    {
        $this->actingAs($this->admin)->post(route('admin.products.store'), $this->productFields([
            'name'  => 'Ref Magnet',
            'price' => 150,
            'image'      => UploadedFile::fake()->image('magnet.png'),
            'image_back' => UploadedFile::fake()->image('magnet-back.png'),
        ]))->assertSessionHasNoErrors();

        $magnet = Product::firstWhere('slug', 'ref-magnet');
        Storage::disk('s3')->assertExists($magnet->image);
        Storage::disk('s3')->assertExists($magnet->image_back);
        $this->assertCount(0, $magnet->options);

        $variant = $magnet->variants->sole();
        $variant->update(['stock' => 2]);

        $this->actingAs($this->admin)->get(route('admin.products.edit', $magnet))->assertOk()->assertSee('Save Stock');
        $this->get('/shop')->assertOk()->assertSee('Ref Magnet')
            ->assertSee(basename($magnet->image), false)
            ->assertSee(basename($magnet->image_back), false);

        // Saving details again keeps the photos unless one is removed
        $this->actingAs($this->admin)->put(route('admin.products.update', $magnet), $this->productFields([
            'name' => 'Ref Magnet', 'slug' => 'ref-magnet', 'price' => 150, 'remove_image_back' => '1',
        ]))->assertSessionHasNoErrors();
        $this->assertSame($magnet->image, $magnet->fresh()->image);
        $this->assertNull($magnet->fresh()->image_back);
        $this->assertSame(2, $variant->fresh()->stock);

        $this->checkout([['variant_id' => $variant->id, 'quantity' => 3]])->assertSessionHasErrors('items');
        $this->checkout([['variant_id' => $variant->id, 'quantity' => 2]])->assertRedirect(route('shop.success'));

        $order = Order::with('items')->sole();
        $this->assertSame([], $order->items->sole()->options);
        $this->assertSame('', $order->items->sole()->options_label);
        $this->get(route('shop.success'))->assertOk()->assertSee('Ref Magnet');
        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))->assertOk()->assertSee('Ref Magnet');
    }

    public function test_removing_an_option_value_deletes_only_its_variants(): void
    {
        $tee = Product::firstWhere('slug', 'running-in-constant-tee');
        $kept = $this->stocked('running-in-constant-tee', 'Black', 'M', 6);
        $doomed = $this->stocked('running-in-constant-tee', 'Khaki', 'M', 4);

        $options = $tee->options->load('values')->mapWithKeys(fn($o, $i) => ["o{$i}" => [
            'id'      => $o->id,
            'name'    => $o->name,
            'display' => $o->display,
            'values'  => $o->values->reject(fn($v) => $v->label === 'Khaki')->values()
                ->mapWithKeys(fn($v, $j) => ["v{$j}" => ['id' => $v->id, 'label' => $v->label, 'hex' => $v->hex]])->all(),
        ]])->all();

        $this->actingAs($this->admin)->put(route('admin.products.update', $tee), $this->productFields([
            'name' => $tee->name, 'slug' => $tee->slug, 'price' => 650, 'options' => $options,
        ]))->assertSessionHasNoErrors();

        $this->assertCount(8, $tee->fresh()->variants);
        $this->assertSame(6, $kept->fresh()->stock);
        $this->assertNull($doomed->fresh());
    }

    public function test_option_rules_are_enforced(): void
    {
        $post = fn(array $options) => $this->actingAs($this->admin)
            ->post(route('admin.products.store'), $this->productFields(['options' => $options]));

        // Same option twice, a repeated value, and a swatch without a color
        $post([
            'o0' => ['name' => 'Size', 'display' => 'buttons', 'values' => ['v0' => ['label' => 'S'], 'v1' => ['label' => 's']]],
            'o1' => ['name' => 'size', 'display' => 'swatches', 'values' => ['v0' => ['label' => 'Red']]],
        ])->assertSessionHasErrors('options');

        $post(['o0' => ['name' => 'Size', 'display' => 'buttons', 'values' => []]])->assertSessionHasErrors('options.o0.values');
        $post(['o0' => ['name' => '', 'display' => 'buttons', 'values' => ['v0' => ['label' => 'S']]]])->assertSessionHasErrors('options.o0.name');

        $this->assertNull(Product::firstWhere('slug', 'trail-tote'));
    }

    public function test_non_admins_cannot_manage_orders_or_inventory(): void
    {
        $order = $this->placeOrder();
        auth()->logout();

        $this->get('/admin/orders')->assertRedirect('/login');
        $this->get('/admin/products')->assertRedirect('/login');
        $this->post(route('admin.orders.confirm', $order))->assertRedirect('/login');
        $this->assertSame('payment_submitted', $order->fresh()->status);

        $runner = User::factory()->create(['role' => 'user']);
        $this->actingAs($runner)->get('/admin/products')->assertForbidden();
    }
}
