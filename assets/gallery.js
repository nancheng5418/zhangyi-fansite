/* 图集：分类筛选 + 大图浏览 + 原图下载 */
(function () {
    'use strict';

    var grid   = document.getElementById('galGrid');
    var filter = document.getElementById('galFilter');
    var empty  = document.getElementById('galEmpty');
    var lb     = document.getElementById('lb');
    if (!grid || !lb) { return; }

    var groups  = Array.prototype.slice.call(grid.querySelectorAll('.gal-group'));
    var img     = lb.querySelector('.lb-img');
    var elTitle = lb.querySelector('.lb-title');
    var elMeta  = lb.querySelector('.lb-meta');
    var elCount = lb.querySelector('.lb-count');
    var elDl    = lb.querySelector('.lb-dl');
    var list    = [];
    var at      = 0;

    function visibleCards() {
        var out = [];
        groups.forEach(function (g) {
            if (!g.hidden) {
                out = out.concat(Array.prototype.slice.call(g.querySelectorAll('.gal-card')));
            }
        });
        return out;
    }

    function paint(index) {
        if (!list.length) { return; }
        at = (index + list.length) % list.length;
        var card  = list[at];
        var token = at;
        img.src = card.dataset.src;
        img.alt = card.dataset.title;
        elTitle.textContent = card.dataset.title;
        elMeta.textContent  = card.dataset.meta;
        elCount.textContent = card.dataset.count + ' · ' + (at + 1) + '/' + list.length;
        elDl.href = card.dataset.dl;

        // 先秒开压缩图，再在后台换成原图（省流量模式跳过）
        var orig = card.dataset.orig;
        var conn = navigator.connection || {};
        var slow = conn.saveData || /(^|-)2g$|(^|-)3g$/.test(conn.effectiveType || '');
        if (orig && !slow) {
            var full = new Image();
            full.onload = function () {
                if (token === at && !lb.hidden) { img.src = orig; }
            };
            full.src = orig;
        }

        // 预取前后两张的压缩图，翻页更顺
        [at + 1, at - 1].forEach(function (i) {
            var c = list[(i + list.length) % list.length];
            if (!c || c.dataset.pre) { return; }
            c.dataset.pre = '1';
            var im = new Image();
            im.src = c.dataset.src;
        });
    }

    function open(card) {
        list = visibleCards();
        var index = list.indexOf(card);
        paint(index < 0 ? 0 : index);
        lb.hidden = false;
        document.documentElement.classList.add('lb-on');
        var close = lb.querySelector('.lb-close');
        if (close) { close.focus({ preventScroll: true }); }
    }

    function close() {
        lb.hidden = true;
        document.documentElement.classList.remove('lb-on');
        img.removeAttribute('src');
    }

    grid.addEventListener('click', function (ev) {
        var dl = ev.target.closest('.gal-dl');
        if (dl) { return; }
        var btn = ev.target.closest('.gal-open');
        if (!btn) { return; }
        var card = btn.closest('.gal-card');
        if (card) { open(card); }
    });

    if (filter) {
        filter.addEventListener('click', function (ev) {
            var chip = ev.target.closest('.chip');
            if (!chip) { return; }
            var key = chip.dataset.filter;
            Array.prototype.forEach.call(filter.querySelectorAll('.chip'), function (c) {
                c.classList.toggle('is-on', c === chip);
            });
            var shown = 0;
            groups.forEach(function (g) {
                var on = (key === 'all' || g.dataset.group === key);
                g.hidden = !on;
                if (on) { shown++; }
            });
            if (empty) { empty.hidden = shown !== 0; }
            list = [];
        });
    }

    lb.addEventListener('click', function (ev) {
        if (ev.target.closest('.lb-prev')) { paint(at - 1); return; }
        if (ev.target.closest('.lb-next')) { paint(at + 1); return; }
        if (ev.target.closest('.lb-close')) { close(); return; }
        if (ev.target.closest('.lb-dl') || ev.target.closest('.lb-bar')) { return; }
        if (ev.target.classList.contains('lb-stage')) { close(); }
    });

    document.addEventListener('keydown', function (ev) {
        if (lb.hidden) { return; }
        if (ev.key === 'Escape') { close(); }
        if (ev.key === 'ArrowLeft') { paint(at - 1); }
        if (ev.key === 'ArrowRight') { paint(at + 1); }
    });
}());
