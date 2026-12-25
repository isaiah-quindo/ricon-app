{{-- Loading screen, then the hero and page sections fade in. Used by the home page and the TGC 100 2026 page. --}}
{{-- Loading screen --}}
<div data-loader class="fixed inset-0 z-[100] bg-[#0a0a0a] flex flex-col items-center justify-center select-none">
    <img src="/ricon-logo.svg" alt="Ricon" class="w-28 mb-8 opacity-80" />
    <p data-loader-percent class="text-white text-5xl md:text-6xl font-black tabular-nums">0%</p>
    <div class="w-56 h-[2px] bg-white/10 mt-6 overflow-hidden rounded-full">
        <div data-loader-bar class="h-full w-0 bg-orange-500"></div>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (!window.gsap) return;

        const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const loaderEl = document.querySelector('[data-loader]');

        if (prefersReducedMotion) {
            if (loaderEl) loaderEl.style.display = 'none';
            return;
        }

        const { gsap } = window;
        gsap.config({ nullTargetWarn: false }); // a hero can leave out the logo or badges

        document.body.style.overflow = 'hidden';

        const percentEl = document.querySelector('[data-loader-percent]');
        const barEl = document.querySelector('[data-loader-bar]');
        const counter = { val: 0 };

        // Loading screen (0-100%) that opens up to reveal the hero
        const master = gsap.timeline({ defaults: { ease: 'power3.out' }, delay: 0.1 });

        master
            .set('[data-hero-overlay]', { opacity: 0 })
            .set('[data-hero-logo], [data-hero-sub], [data-hero-badges], [data-hero-cta]', { opacity: 0, y: 24 })
            .set('[data-hero-line]', { yPercent: 110 })
            .to(counter, {
                val: 100,
                duration: 2,
                ease: 'power2.inOut',
                onUpdate: () => {
                    const v = Math.round(counter.val);
                    if (percentEl) percentEl.textContent = v + '%';
                    if (barEl) barEl.style.width = v + '%';
                },
            })
            .to(loaderEl, {
                yPercent: -100,
                duration: 1,
                ease: 'power4.inOut',
                onComplete: () => {
                    document.body.style.overflow = '';
                    if (loaderEl) loaderEl.style.display = 'none';
                },
            }, '+=0.2')
            .to('[data-hero-overlay]', { opacity: 1, duration: 1.6, ease: 'power1.out' }, '<')
            .to('[data-hero-logo]', { opacity: 1, y: 0, duration: 1 }, '<+0.2')
            .to('[data-hero-line]', { yPercent: 0, duration: 1.1, stagger: 0.18 }, '-=0.6')
            .to('[data-hero-sub]', { opacity: 1, y: 0, duration: 0.9 }, '-=0.5')
            .to('[data-hero-badges]', { opacity: 1, y: 0, duration: 0.9 }, '-=0.6')
            .to('[data-hero-cta]', { opacity: 1, y: 0, duration: 0.8 }, '-=0.55');

        // Generic reveal on scroll
        gsap.utils.toArray('[data-reveal]').forEach((el) => {
            gsap.from(el, {
                y: 30,
                opacity: 0,
                duration: 0.8,
                ease: 'power3.out',
                scrollTrigger: {
                    trigger: el,
                    start: 'top 85%',
                    toggleActions: 'play none none none',
                },
            });
        });

        // Race category cards: staggered reveal
        gsap.utils.toArray('[data-race-card]').forEach((card, i) => {
            gsap.from(card, {
                y: 40,
                opacity: 0,
                duration: 0.9,
                ease: 'power3.out',
                delay: i * 0.08,
                scrollTrigger: {
                    trigger: card,
                    start: 'top 88%',
                    toggleActions: 'play none none none',
                },
            });
        });
    });
</script>
@endpush
