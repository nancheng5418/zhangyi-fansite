/* ===========================================================
   译家人 · 动效脚本
   1) 滚动入场（IntersectionObserver，逐条错峰）
   2) 顶部栏滚动收缩
   3) 入口卡鼠标光斑跟随
   4) 回到顶部按钮
   5) 站内链接切页淡出
   6) 图片加载淡入
   全部带降级：不支持时页面照常显示，不遮挡内容
   =========================================================== */
(function () {
    'use strict';

    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // 只有确认脚本能跑，才启用「先隐藏再入场」；否则页面保持原样，绝不出现白屏
    document.documentElement.classList.add('js-anim');
    window.addEventListener('error', function () {
        document.documentElement.classList.remove('js-anim');
    });

    /* ---------- 1. 滚动入场 ---------- */
    var REVEAL_SEL = [
        '.hero-copy',
        '.hero-figure',
        '.hero-stats .stat',
        '.entry',
        '.sec-head',
        '.work-card',
        '.honor-big',
        '.tl-item',
        '.info-cell',
        '.profile-photo',
        '.profile-copy',
        '.cm-main > .card',
        '.cm-side > .card',
        '.card',
        '.post',
        '.account-card',
        '.auth-panel',
        '.auth-side',
        '.sec-line'
    ].join(',');

    var nodes = Array.prototype.slice.call(document.querySelectorAll(REVEAL_SEL));

    // 同一容器内按顺序错峰，避免整片一起跳动
    nodes.forEach(function (el, i) {
        el.classList.add('reveal');
        el.style.transitionDelay = ((i % 6) * 70) + 'ms';
    });

    function show(el) {
        el.classList.add('is-in');
        el.style.willChange = '';
    }

    if (!reduce && 'IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) {
                    show(en.target);
                    io.unobserve(en.target);
                }
            });
        }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });

        nodes.forEach(function (el) { io.observe(el); });

        // 兜底：2 秒后如果还有没进场的（布局异常、被遮挡），直接显示
        setTimeout(function () {
            nodes.forEach(function (el) {
                if (!el.classList.contains('is-in')) { show(el); }
            });
        }, 2000);
    } else {
        nodes.forEach(show);
    }

    /* ---------- 2. 顶部栏 ---------- */
    var bar = document.querySelector('.topbar');
    var lastState = false;
    function onScroll() {
        if (!bar) { return; }
        var now = window.pageYOffset > 40;
        if (now !== lastState) {
            lastState = now;
            bar.classList.toggle('is-scrolled', now);
        }
    }
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    /* ---------- 3. 入口卡光斑跟随 ---------- */
    if (!reduce) {
        document.querySelectorAll('.entry').forEach(function (card) {
            card.addEventListener('pointermove', function (e) {
                var r = card.getBoundingClientRect();
                card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
                card.style.setProperty('--my', (e.clientY - r.top) + 'px');
            });
        });
    }

    /* ---------- 4. 回到顶部 ---------- */
    var top = document.createElement('button');
    top.className = 'zy-top';
    top.type = 'button';
    top.setAttribute('aria-label', '回到顶部');
    top.innerHTML = '↑';
    document.body.appendChild(top);

    top.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
    });

    var topShown = false;
    window.addEventListener('scroll', function () {
        var now = window.pageYOffset > 520;
        if (now !== topShown) {
            topShown = now;
            top.classList.toggle('show', now);
        }
    }, { passive: true });

    /* ---------- 5. 站内链接切页淡出 ---------- */
    if (!reduce && 'fetch' in window) {
        document.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('a') : null;
            if (!a) { return; }
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) { return; }
            if (a.target === '_blank' || a.hasAttribute('download')) { return; }
            var href = a.getAttribute('href') || '';
            if (!href || href.charAt(0) === '#' || /^(javascript:|mailto:|tel:)/i.test(href)) { return; }

            var url;
            try { url = new URL(a.href, location.href); } catch (err) { return; }
            if (url.host !== location.host) { return; }
            if (/\/admin\//.test(url.pathname)) { return; }
            if (/logout\.php$/.test(url.pathname)) { return; }
            if (url.pathname === location.pathname && url.hash) { return; }
            if (url.href === location.href) { return; }

            e.preventDefault();
            document.body.classList.add('is-leaving');
            setTimeout(function () { location.href = url.href; }, 200);
        });
    }

    /* ---------- 6. 图片淡入 ---------- */
    document.querySelectorAll('img').forEach(function (img) {
        if (img.complete) { img.style.opacity = 1; return; }
        img.style.opacity = 0;
        img.addEventListener('load', function () { img.style.opacity = 1; });
        img.addEventListener('error', function () { img.style.opacity = 1; });
    });
})();