@extends('layouts.public')
@section('title', 'Shop')
@section('og_title', 'TGC100 Merch · The Great Cordillera 100 Ultra Trail')
@section('og_description', 'The official TGC100 collection. Trail cap and the Running in Constant Tee, carrying the trail patterns of the Cordillera. Ships nationwide via LBC Express.')

@section('content')
{{-- ======================================================== --}}
{{-- HERO --}}
{{-- ======================================================== --}}
<section class="relative overflow-hidden border-b border-white/10 pt-36 bg-[#0a0a0a]">
    <canvas id="shop-topo" class="absolute inset-0 w-full h-full" aria-hidden="true"></canvas>
    <div class="absolute inset-0 pointer-events-none bg-gradient-to-b from-[#0a0a0a]/20 via-[#0a0a0a]/80 to-[#0a0a0a]"></div>
    {{-- Orange glow over the ridgelines --}}
    <div class="absolute inset-0 pointer-events-none" aria-hidden="true"
        style="background:
            radial-gradient(ellipse 60% 70% at 15% 0%, rgba(249,115,22,0.28), rgba(249,115,22,0) 70%),
            radial-gradient(ellipse 50% 60% at 90% 10%, rgba(234,88,12,0.14), rgba(234,88,12,0) 70%);"></div>
    <div class="relative z-10 mx-auto px-6 md:px-8" style="max-width:1280px;">
        <span class="inline-flex items-center bg-orange-500/10 border border-orange-500 text-orange-500 font-bold text-xs uppercase tracking-wider px-3.5 py-1.5 rounded-full mb-5">Now Available</span>
        <h1 class="text-5xl md:text-6xl font-black text-white leading-none mb-4">
            TGC100 <span class="text-orange-500">Merch</span>
        </h1>
        <div class="w-48 h-[3px] bg-orange-500 rounded-full mb-6"></div>
        <p class="text-lg text-gray-300 max-w-2xl mb-3">The official TGC100 collection, trail cap and the Running in Constant Tee, carrying the trail patterns of the Cordillera with you.</p>
        <p class="text-sm text-gray-400 max-w-2xl">Order now and we'll ship nationwide via LBC Express.</p>
        <div class="flex flex-wrap gap-3 mt-8 pb-14">
            @if($products->isNotEmpty())
            <a href="#{{ $products->first()->slug }}" class="py-3 px-5 inline-flex items-center gap-x-2 text-sm font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">
                Shop Now
            </a>
            @endif
        </div>
    </div>
</section>

{{-- ======================================================== --}}
{{-- PRODUCTS --}}
{{-- ======================================================== --}}
@forelse($products as $product)
@php
$config = [
    'options' => $product->options->map(fn($o) => [
        'id'     => $o->id,
        'name'   => $o->name,
        'values' => $o->values->map(fn($v) => [
            'id'    => $v->id,
            'front' => $v->front_url,
            'back'  => $v->back_url,
        ])->values(),
    ])->values(),
    // The value ids each variant is made of, plus its own photo if it has one.
    // Combinations that aren't sold are left out, which hides their buttons.
    'variants' => $product->variants->where('is_available', true)->map(fn($v) => [
        'id'     => $v->id,
        'values' => $v->values->pluck('id')->values(),
        'image'  => $v->image_url,
    ])->values(),
    // The product's own photos
    'photo' => ['front' => $product->image_url, 'back' => $product->image_back_url],
];
$swatchOptions = $product->options->where('display', 'swatches');
$buttonOptions = $product->options->where('display', '!=', 'swatches');
$heading = 'text-orange-500 text-xs font-bold uppercase tracking-wider border-b border-white/10 pb-2.5 mb-4';
@endphp
<section id="{{ $product->slug }}" class="{{ $loop->odd ? 'bg-[#0a0a0a]' : 'bg-[#0d0d0d]' }} border-t border-white/10 py-20 scroll-mt-16">
    <div class="mx-auto px-6 md:px-8" style="max-width:1280px;" x-data="shopProduct(@js($config))">
        @if($product->eyebrow)
        <p class="text-gray-500 text-xs font-semibold uppercase tracking-wider mb-4">{{ $product->eyebrow }}</p>
        @endif
        <h2 class="text-3xl md:text-4xl font-bold text-white mb-3">{{ $product->name }}</h2>
        @if($product->intro)
        <p class="text-gray-400 max-w-2xl mb-10">{{ $product->intro }}</p>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-10 lg:gap-14 items-start">

            {{-- Gallery --}}
            <div class="lg:sticky lg:top-24">
                <div class="relative aspect-square bg-[#c9c9c9] rounded-2xl overflow-hidden p-8 flex items-center justify-center">
                    <img :src="image()" alt="{{ $product->name }}" x-show="image()"
                        :class="allSoldOut() && 'opacity-40 grayscale-[40%]'"
                        class="w-full h-full object-contain transition-opacity">
                    <span x-show="allSoldOut()" style="display: none;"
                        class="absolute font-black text-2xl tracking-wider text-white bg-black/60 px-5 py-2 rounded-lg">SOLD OUT</span>
                </div>
                <div class="flex gap-2 mt-3" x-show="media().back" style="display: none;">
                    <template x-for="v in ['front', 'back']" :key="v">
                        <button type="button" @click="view = v"
                            :class="view === v ? 'bg-orange-600 border-orange-600 text-white' : 'bg-[#111111] border-white/10 text-gray-400 hover:text-white'"
                            class="flex-1 py-2.5 rounded-lg border text-sm font-bold capitalize transition-colors" x-text="v"></button>
                    </template>
                </div>
            </div>

            {{-- Details --}}
            <div>
                <h3 class="text-2xl md:text-3xl font-black text-white mb-2">{{ $product->name }}</h3>
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 mb-5">
                    <span class="text-orange-500 font-extrabold text-xl">&#8369;{{ number_format($product->price) }}</span>
                    @if($product->compare_at_price)
                    <span class="text-gray-500 font-semibold line-through">&#8369;{{ number_format($product->compare_at_price) }}</span>
                    @endif
                    @if($product->usd_price)
                    <span class="text-gray-400 text-sm font-bold">(~${{ $product->usd_price }} USD)</span>
                    @endif
                    <p class="w-full text-gray-500 text-xs">In stock, ships via LBC Express</p>
                </div>

                @if($product->description)
                <p class="text-gray-400 text-sm leading-relaxed mb-6 max-w-xl">{{ $product->description }}</p>
                @endif

                {{-- Options shown as color swatches --}}
                @foreach($swatchOptions as $option)
                <p class="{{ $heading }}">{{ $option->name }}</p>
                <div class="flex flex-wrap gap-2 mb-6">
                    {{-- Fixed width per swatch so circles are evenly spaced regardless of label length --}}
                    @foreach($option->values as $value)
                    <button type="button" @click="pick(@js($option->id), @js($value->id))" x-show="exists(@js($option->id), @js($value->id))" class="w-20 flex flex-col items-center gap-1.5">
                        <span class="w-8 h-8 shrink-0 rounded-full border-2 border-gray-700 transition-shadow"
                            :style="'background:' + @js($value->hex) + ';' + (chosen[@js($option->id)] === @js($value->id) ? 'box-shadow: 0 0 0 2px #0a0a0a, 0 0 0 4px #f97316;' : '')"></span>
                        <span class="text-xs font-semibold text-center leading-tight" :class="chosen[@js($option->id)] === @js($value->id) ? 'text-white' : 'text-gray-400'">{{ $value->label }}</span>
                        <span x-show="soldOut(@js($option->id), @js($value->id))" style="display: none;" class="text-[10px] font-bold uppercase text-red-400 -mt-1">Sold out</span>
                    </button>
                    @endforeach
                </div>
                @endforeach

                @if($product->specs)
                <ul class="space-y-2.5 mb-7">
                    @foreach($product->specs as $key => $value)
                    <li class="flex items-start gap-2.5 text-sm text-gray-400">
                        <svg class="w-4 h-4 text-green-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                        </svg>
                        <span><span class="text-white font-semibold">{{ $key }}:</span> {{ $value }}</span>
                    </li>
                    @endforeach
                </ul>
                @endif

                <div class="bg-[#161616] border-l-[3px] border-orange-500 rounded-r-lg px-5 py-4 mb-7">
                    <p class="text-gray-400 text-sm"><span class="text-white font-semibold">In stock now.</span> Add to your cart, then pay in full via bank transfer at checkout. We ship via LBC Express once your payment is confirmed.</p>
                </div>

                {{-- Options shown as buttons --}}
                @foreach($buttonOptions as $option)
                <p class="{{ $heading }} {{ $loop->first ? '' : 'mt-6' }}">{{ $option->name }}</p>
                <div class="grid grid-cols-4 sm:grid-cols-6 gap-2">
                    @foreach($option->values as $value)
                    <button type="button" @click="pick(@js($option->id), @js($value->id))" x-show="exists(@js($option->id), @js($value->id))" :disabled="soldOut(@js($option->id), @js($value->id))"
                        :class="chosen[@js($option->id)] === @js($value->id) ? 'bg-orange-500/10 border-orange-500 text-white' : 'bg-[#1f2937] border-gray-700 text-gray-400 hover:border-gray-500'"
                        class="py-3 px-1 rounded-lg border text-sm font-bold transition-colors disabled:opacity-30 disabled:line-through disabled:pointer-events-none">
                        {{ $value->label }}
                    </button>
                    @endforeach
                </div>
                @endforeach

                <p x-show="lowStock()" x-text="lowStock()" class="text-amber-400 text-xs mt-3" style="display: none;"></p>
                <p x-show="error" x-text="error" class="text-orange-500 text-sm mt-3" style="display: none;"></p>

                <div class="flex flex-wrap items-center gap-3 mt-5">
                    <div class="inline-flex items-center border border-gray-700 rounded-lg overflow-hidden">
                        <button type="button" @click="qty = Math.max(1, qty - 1)" :disabled="qty <= 1"
                            class="w-10 h-11 bg-[#1f2937] text-white hover:bg-[#161616] disabled:opacity-40" aria-label="Decrease quantity">&minus;</button>
                        <span class="w-10 text-center text-white font-bold tabular-nums" x-text="qty">1</span>
                        <button type="button" @click="qty = Math.min(maxQty(), qty + 1)" :disabled="qty >= maxQty()"
                            class="w-10 h-11 bg-[#1f2937] text-white hover:bg-[#161616] disabled:opacity-40" aria-label="Increase quantity">+</button>
                    </div>
                    <button type="button" @click="add()" :disabled="allSoldOut()"
                        class="py-3 px-6 inline-flex items-center gap-x-2 text-sm font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors disabled:opacity-40 disabled:pointer-events-none">
                        <span x-text="allSoldOut() ? 'Sold Out' : 'Add to Cart'">Add to Cart</span>
                    </button>
                    <span x-show="justAdded" x-transition.opacity style="display: none;" class="text-green-400 text-sm font-semibold">&check; Added</span>
                </div>
            </div>
        </div>
    </div>
</section>
@empty
<section class="bg-[#0a0a0a] border-t border-white/10 py-24">
    <div class="mx-auto px-6 md:px-8 text-center" style="max-width:1280px;">
        <h2 class="text-2xl font-bold text-white mb-2">New merch is on the way</h2>
        <p class="text-gray-400">Check back soon.</p>
    </div>
</section>
@endforelse

@include('shop._cart_drawer')
@endsection

@push('scripts')
@include('shop._cart_store')
<script>
    function shopProduct(config) {
        return {
            ...config,
            // optionId => the value the buyer picked, or null
            chosen: Object.fromEntries(config.options.map(o => [o.id, null])),
            view: 'front',
            qty: 1,
            error: '',
            justAdded: false,

            init() {
                this.settle(0);
            },

            // From this option on: drop picks that no longer fit, open on the first
            // option's first value with stock, and pick for the buyer wherever there
            // is only one choice. They pick the rest.
            settle(start) {
                this.options.forEach((option, i) => {
                    if (i < start) return;
                    const offered = option.values.filter(v => this.exists(option.id, v.id));
                    const current = this.chosen[option.id];
                    const gone = !offered.some(v => v.id === current) || (offered.length > 1 && this.soldOut(option.id, current));
                    if (current && gone) this.chosen[option.id] = null;

                    if (!this.chosen[option.id] && (i === 0 || offered.length === 1)) {
                        const value = offered.find(v => !this.soldOut(option.id, v.id)) || offered[0];
                        if (value) this.chosen[option.id] = value.id;
                    }
                });
            },

            stock(variant) {
                return this.$store.cart.catalog[variant.id]?.stock ?? 0;
            },

            // Variants made of every one of these values
            matching(valueIds) {
                return this.variants.filter(v => valueIds.every(id => v.values.includes(id)));
            },

            picks() {
                return this.options.map(o => this.chosen[o.id]).filter(Boolean);
            },

            missing() {
                return this.options.filter(o => !this.chosen[o.id]);
            },

            // Options narrow each other in order: what a value can be combined with
            // depends on what's picked in the options before it
            offers(optionId, valueId) {
                const before = [];
                for (const option of this.options) {
                    if (option.id === optionId) break;
                    if (this.chosen[option.id]) before.push(this.chosen[option.id]);
                }
                return this.matching([...before, valueId]);
            },

            // False for combinations that aren't sold at all, which hides the button
            exists(optionId, valueId) {
                return this.offers(optionId, valueId).length > 0;
            },

            soldOut(optionId, valueId) {
                return !this.offers(optionId, valueId).some(v => this.stock(v) > 0);
            },

            allSoldOut() {
                return !this.matching(this.picks()).some(v => this.stock(v) > 0);
            },

            // The variant id once every option is picked
            selected() {
                if (this.missing().length) return null;
                return this.matching(this.picks())[0]?.id ?? null;
            },

            // Photo for the current picks: the exact combination's own photo, else a
            // picked value's photos, else the closest thing we have
            media() {
                const id = this.selected();
                const exact = id && this.variants.find(v => v.id === id);
                if (exact?.image) return { front: exact.image, back: null };

                const values = this.options.flatMap(o => o.values);
                const picked = values.find(v => v.front && this.picks().includes(v.id));
                if (picked) return picked;

                const near = this.matching(this.picks()).find(v => v.image) || this.variants.find(v => v.image);
                if (near) return { front: near.image, back: null };
                if (this.photo.front) return this.photo;

                return values.find(v => v.front) || { front: null, back: null };
            },

            image() {
                const media = this.media();
                return this.view === 'back' && media.back ? media.back : media.front;
            },

            maxQty() {
                const id = this.selected();
                return id ? Math.max(1, this.$store.cart.available(id)) : this.$store.cart.maxQty;
            },

            lowStock() {
                const id = this.selected();
                const stock = id ? this.$store.cart.catalog[id]?.stock : 0;
                if (!(stock > 0 && stock <= 5)) return '';
                return 'Only ' + stock + ' left' + (this.options.length ? ' in this option.' : '.');
            },

            pick(optionId, valueId) {
                this.chosen[optionId] = valueId;

                this.settle(this.options.findIndex(o => o.id === optionId) + 1);

                if (!this.media().back) this.view = 'front';
                this.qty = Math.min(this.qty, this.maxQty());
                this.error = '';
            },

            add() {
                const missing = this.missing().map(o => (/^[aeiou]/i.test(o.name) ? 'an ' : 'a ') + o.name.toLowerCase());
                if (missing.length) {
                    this.error = 'Select ' + missing.join(' and ') + ' before adding to cart.';
                    return;
                }
                const id = this.selected();
                if (!id || !(this.$store.cart.catalog[id]?.stock > 0)) {
                    this.error = 'This option is sold out.';
                    return;
                }
                if (this.$store.cart.available(id) === 0) {
                    this.error = 'You already have all the remaining stock of this option in your cart.';
                    return;
                }
                const added = this.$store.cart.add(id, this.qty);
                this.error = added < this.qty ? 'Only ' + added + ' more could be added, that is all we have left.' : '';
                this.qty = 1;
                this.justAdded = true;
                setTimeout(() => this.justAdded = false, 2000);
            },
        };
    }

    // Layered ridgelines behind the hero
    (function () {
        var canvas = document.getElementById('shop-topo');
        if (!canvas) return;
        function draw() {
            var rect = canvas.parentElement.getBoundingClientRect();
            var dpr = window.devicePixelRatio || 1;
            canvas.width = rect.width * dpr;
            canvas.height = rect.height * dpr;
            var ctx = canvas.getContext('2d');
            ctx.scale(dpr, dpr);
            ctx.clearRect(0, 0, rect.width, rect.height);
            for (var i = 0; i < 4; i++) {
                var baseY = rect.height * (0.4 + i * 0.14), amp = 30 + i * 14, freq = 0.0016 + i * 0.0009, phase = i * 3.1;
                ctx.beginPath();
                ctx.moveTo(0, rect.height);
                for (var x = 0; x <= rect.width; x += 8) {
                    ctx.lineTo(x, baseY - Math.abs(Math.sin(x * freq + phase)) * amp - Math.abs(Math.sin(x * freq * 2.7 + phase)) * (amp * 0.4));
                }
                ctx.lineTo(rect.width, rect.height);
                ctx.closePath();
                ctx.fillStyle = 'rgba(30,22,16,' + (0.5 - (i / 4) * 0.08) + ')';
                ctx.fill();
            }
        }
        draw();
        window.addEventListener('resize', draw);
    })();
</script>
@endpush
