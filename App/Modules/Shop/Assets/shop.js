/* Shop Module - variants, filters, comparison, recently viewed products, slider and countdown. Every page works without it. */
(function () {
    'use strict';

    var COMPARE = 'vtx-shop-compare';
    var RECENT  = 'vtx-shop-recent';
    var SHOWN   = 4;

    function read(key) {
        try {
            var list = JSON.parse(localStorage.getItem(key) || '[]');
            return Array.isArray(list) ? list.filter(function (slug) { return /^[a-z0-9][a-z0-9-]*$/.test(slug); }) : [];
        } catch (e) {
            return [];
        }
    }

    function write(key, list) {
        try { localStorage.setItem(key, JSON.stringify(list)); } catch (e) { /* storage is off or full */ }
    }

    /* -- Comparison ------------------------------------------------ */
    var bar = document.querySelector('[data-shop-bar]');

    function showCompare() {
        var slugs = read(COMPARE);
        document.querySelectorAll('[data-shop-compare]').forEach(function (button) {
            button.hidden = false;
            button.setAttribute('aria-pressed', String(slugs.indexOf(button.dataset.shopCompare) !== -1));
        });
        if (bar) {
            var text = bar.querySelector('[data-shop-bar-text]');
            bar.hidden = slugs.length === 0;
            text.textContent = text.dataset.text.replace(':count', slugs.length);
            bar.querySelector('[data-shop-bar-link]').href = bar.dataset.url + '?items=' + slugs.join(',');
        }
    }

    document.addEventListener('click', function (e) {
        var button = e.target.closest('[data-shop-compare]');
        if (button && bar) {
            var slugs = read(COMPARE);
            var at    = slugs.indexOf(button.dataset.shopCompare);
            if (at !== -1) {
                slugs.splice(at, 1);
            } else if (slugs.length >= Number(bar.dataset.max)) {
                bar.querySelector('[data-shop-bar-text]').textContent = bar.dataset.full;
                return;
            } else {
                slugs.push(button.dataset.shopCompare);
            }
            write(COMPARE, slugs);
            showCompare();
        }
        if (e.target.closest('[data-shop-bar-clear]')) {
            write(COMPARE, []);
            showCompare();
        }
        var remove = e.target.closest('[data-shop-compare-remove]');
        if (remove) {
            write(COMPARE, read(COMPARE).filter(function (slug) { return slug !== remove.dataset.shopCompareRemove; }));
        }
    });

    /* -- Filters --------------------------------------------------- */
    var form = document.querySelector('[data-shop-filter]');
    if (form) {
        var filters = form.querySelector('[data-shop-filters]');
        var wide    = window.matchMedia('(min-width: 900px)');
        var fold    = function () { if (filters && filters.dataset.shopFilters !== 'top') { filters.open = wide.matches; } };
        fold();
        wide.addEventListener('change', fold);
        form.addEventListener('change', function (e) {
            if (e.target.matches('[data-shop-sort]') || (wide.matches && e.target.matches('[type=checkbox]'))) {
                form.requestSubmit();
            }
        });
        form.addEventListener('submit', function () { // keeps what was not chosen out of the address
            form.querySelectorAll('input, select').forEach(function (field) {
                var first = field.matches('select') && field.selectedIndex === 0;
                field.disabled = first || field.value === '';
            });
        });
        window.addEventListener('pageshow', function () {
            form.querySelectorAll('input, select').forEach(function (field) { field.disabled = false; });
        });
    }

    /* -- Product page ---------------------------------------------- */
    var page = document.querySelector('[data-shop-product]');
    if (page) {
        var count = function (channel) {
            var address = page.dataset.visit + '?listing=' + encodeURIComponent(page.dataset.listing) + '&channel=' + encodeURIComponent(channel);
            fetch(address, { credentials: 'same-origin', cache: 'no-store', keepalive: true }).catch(function () { /* only a count */ });
        };
        count('');
        page.addEventListener('click', function (e) {
            var link = e.target.closest('[data-channel]');
            if (link) { count(link.dataset.channel); }
        });

        var picture = page.querySelector('[data-shop-picture]');
        var thumbs  = Array.from(page.querySelectorAll('[data-shop-thumb]'));
        var showPicture = function (at) {
            if (!thumbs[at]) { return; }
            var image = picture.querySelector('img');
            picture.href = thumbs[at].href;
            image.src    = thumbs[at].dataset.medium;
            image.alt    = thumbs[at].querySelector('img').alt;
            thumbs.forEach(function (thumb, i) {
                if (i === at) { thumb.setAttribute('aria-current', 'true'); } else { thumb.removeAttribute('aria-current'); }
            });
        };
        thumbs.forEach(function (thumb, i) {
            thumb.addEventListener('click', function (e) {
                e.preventDefault();
                showPicture(i);
            });
        });

        var data    = page.querySelector('[data-shop-variants]');
        var options = page.querySelector('[data-shop-options]');
        if (data && options) {
            var variants = JSON.parse(data.textContent);
            var groups   = Array.from(options.querySelectorAll('fieldset'));
            var values   = function () {
                return groups.map(function (group) { return group.querySelector('input:checked').value; });
            };
            var fits = function (variant, wanted) {
                return wanted.every(function (value, i) { return value === null || variant.values[i] === value; });
            };
            /* What is not offered together with the other choices is marked, but can be chosen */
            var mark = function (wanted) {
                groups.forEach(function (group, i) {
                    group.querySelectorAll('input').forEach(function (input) {
                        var other = wanted.slice();
                        other[i]  = input.value;
                        input.parentNode.classList.toggle('shop-option-other', !variants.some(function (variant) { return fits(variant, other); }));
                    });
                });
            };
            var show = function (variant) {
                groups.forEach(function (group, i) {
                    group.querySelectorAll('input').forEach(function (input) { input.checked = input.value === variant.values[i]; });
                });
                mark(variant.values);
                page.querySelectorAll('[data-shop-text]').forEach(function (element) {
                    var text = variant[element.dataset.shopText];
                    element.textContent = text;
                    (element.closest('tr') || element).hidden = text === '';
                });
                page.querySelector('[data-shop-none]').hidden = variant.price !== '';
                showPicture(variant.picture);

                var ask = page.querySelector('[data-shop-ask]');
                if (ask) { ask.href = variant.ask; }

                var template = page.querySelector('[data-shop-link]');
                page.querySelector('[data-shop-where]').hidden = variant.links.length === 0;
                page.querySelector('[data-shop-links]').replaceChildren.apply(page.querySelector('[data-shop-links]'), variant.links.map(function (link) {
                    var a = template.content.firstElementChild.cloneNode(true);
                    a.href = link.url;
                    a.dataset.channel = link.channel;
                    a.classList.add('shop-channel-' + link.slug);
                    a.querySelector('span').textContent  = link.name;
                    a.querySelector('small').textContent = link.price;
                    return a;
                }));
                var address = new URL(window.location.href);
                address.searchParams.set('variant', variant.code);
                history.replaceState(null, '', address);
            };
            options.hidden = false;
            mark(values());
            options.addEventListener('change', function (e) {
                var wanted = values();
                var at     = groups.indexOf(e.target.closest('fieldset'));
                var only   = wanted.map(function (value, i) { return i === at ? value : null; });
                show(variants.find(function (variant) { return fits(variant, wanted); }) || variants.find(function (variant) { return fits(variant, only); }));
            });
        }
    }

    /* -- Recently viewed ------------------------------------------- */
    var recent  = document.querySelector('[data-shop-recent][hidden]');
    var earlier = read(RECENT).filter(function (slug) { return !page || slug !== page.dataset.slug; });
    if (recent && earlier.length > 0) {
        fetch(recent.dataset.shopRecent + '?items=' + earlier.slice(0, SHOWN).join(','), { credentials: 'same-origin' })
            .then(function (response) { return response.ok ? response.text() : ''; })
            .then(function (html) {
                var cards = new DOMParser().parseFromString(html, 'text/html').querySelectorAll('.shop-card');
                if (cards.length === 0) { return; }
                recent.querySelector('.shop-grid').append.apply(recent.querySelector('.shop-grid'), Array.from(cards));
                recent.hidden = false;
                showCompare();
            })
            .catch(function () { /* the page is complete without them */ });
    }
    if (page) { write(RECENT, [page.dataset.slug].concat(earlier).slice(0, 12)); }

    /* -- Slider: without this, the slides can be scrolled ----------- */
    document.querySelectorAll('[data-shop-slider]').forEach(function (slider) {
        var track   = slider.querySelector('[data-shop-slides]');
        var buttons = slider.querySelector('[data-shop-slider-buttons]');
        if (!buttons) { return; }
        var count = track.children.length;
        var shown = function () { return Math.round(track.scrollLeft / Math.max(1, track.clientWidth)); };
        var label = slider.querySelector('[data-shop-slide-now]');
        buttons.hidden = false;
        track.addEventListener('scroll', function () {
            var text = (shown() + 1) + ' / ' + count;
            if (label.textContent !== text) { label.textContent = text; }
        }, { passive: true });
        buttons.addEventListener('click', function (e) {
            var button = e.target.closest('[data-shop-slide]');
            if (!button) { return; }
            var next = (shown() + Number(button.dataset.shopSlide) + count) % count;
            track.scrollTo({ left: next * track.clientWidth, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        });
    });

    /* -- Countdown -------------------------------------------------- */
    document.querySelectorAll('[data-shop-countdown]').forEach(function (section) {
        var until = new Date(section.dataset.shopCountdown).getTime();
        var units = { days: 86400, hours: 3600, minutes: 60, seconds: 1 };
        var timer = setInterval(tick, 1000);
        function tick() {
            var left = Math.floor((until - Date.now()) / 1000);
            if (left <= 0) {
                clearInterval(timer);
                section.hidden = true;
                return;
            }
            Object.keys(units).forEach(function (unit) {
                section.querySelector('[data-unit=' + unit + ']').textContent = Math.floor(left / units[unit]);
                left %= units[unit];
            });
        }
        section.querySelector('[data-shop-countdown-time]').hidden = false;
        tick();
    });

    showCompare();
}());
