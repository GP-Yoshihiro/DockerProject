// ガチャ一覧: 上のタブでガチャを切り替える
// JavaScript が無いときはタブはただのページ内リンクで、ガチャは全部縦に並ぶ
(() => {
    const tabs = [...document.querySelectorAll('.gacha-tab')];
    const panels = tabs.map((t) => document.getElementById(t.getAttribute('aria-controls')));
    if (!tabs.length || panels.some((p) => !p)) return;

    document.documentElement.classList.add('gacha-tabbed');
    const KEY = 'gachaBanner';

    const select = (index, focus = false) => {
        tabs.forEach((tab, i) => {
            const on = i === index;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.tabIndex = on ? 0 : -1;
            panels[i].hidden = !on;
            panels[i].classList.toggle('kv-enter', on);
        });
        if (focus) tabs[index].focus();
        try { localStorage.setItem(KEY, tabs[index].dataset.banner); } catch (e) { /* 保存できなくても動く */ }
    };

    // 最初に開くガチャ: URL の #banner-N → 前回見ていたガチャ → 先頭
    let start = tabs.findIndex((t) => t.getAttribute('href') === location.hash);
    // #banner-N で来たときもページの一番上（タブが見える位置）から見せる
    if (start >= 0) {
        if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
        window.addEventListener('load', () => setTimeout(() => window.scrollTo(0, 0), 0), { once: true });
    }
    if (start < 0) {
        let saved = null;
        try { saved = localStorage.getItem(KEY); } catch (e) { /* なし */ }
        start = Math.max(0, tabs.findIndex((t) => t.dataset.banner === saved));
    }
    select(start);

    tabs.forEach((tab, i) => {
        tab.addEventListener('click', (e) => {
            e.preventDefault();
            select(i);
            history.replaceState(null, '', tab.getAttribute('href'));
        });
        // 左右キーでタブを移る
        tab.addEventListener('keydown', (e) => {
            const d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
            if (!d) return;
            e.preventDefault();
            select((i + d + tabs.length) % tabs.length, true);
        });
    });
})();
